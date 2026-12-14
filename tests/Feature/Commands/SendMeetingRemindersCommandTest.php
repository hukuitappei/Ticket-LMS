<?php

declare(strict_types=1);

namespace Tests\Feature\Commands;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\MeetingReminder;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use Carbon\Carbon;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Facades\Event as EventFacade;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Tests\TestCase;

/**
 * `notifications:send-meeting-reminders`(面談リマインダー)の検証。
 *
 * - --window=eve: 翌日に始まる予約済み面談の受講生・コーチに送る
 * - --window=one_hour_before: 今から 55〜65 分後に始まる予約済み面談の受講生・コーチに送る
 * - キャンセル済み・完了済みの面談、受講中でない・論理削除された当事者には送らない
 * - 二重起動・再実行しても同じ面談・同じタイミングには 1 回だけ(前日と 1 時間前は別々に 1 回ずつ)
 * - 通知の中身(アプリ内通知 + メール、相手の名前、面談詳細への遷移先)
 * - 送信に失敗したら送信記録を残さない(次回の定期実行で送り直す)
 * - --window の値の検証、スケジュールへの登録
 */
class SendMeetingRemindersCommandTest extends TestCase
{
    use RefreshDatabase;

    private Certification $certification;

    protected function setUp(): void
    {
        parent::setUp();

        $this->certification = Certification::factory()->published()->create(['name' => '基本情報技術者試験']);
    }

    /**
     * 受講中の受講生・コーチとの予約済み面談を作る(1 件ごとに別の受講生・コーチ)。
     */
    private function createMeeting(string $scheduledAt, ?User $student = null, ?User $coach = null): Meeting
    {
        $student ??= User::factory()->student()->inProgress()->create();
        $coach ??= User::factory()->coach()->inProgress()->create();
        $enrollment = Enrollment::factory()->learning()->for($student, 'user')->for($this->certification)->create();

        return Meeting::factory()->reserved()->forCoach($coach)->forEnrollment($enrollment)->create([
            'scheduled_at' => Carbon::parse($scheduledAt),
        ]);
    }

    private function runReminders(string $window): PendingCommand
    {
        return $this->artisan('notifications:send-meeting-reminders', ['--window' => $window]);
    }

    // ---------------------------------------------------------------- 前日

    public function test_eve_sends_to_student_and_coach_of_meetings_starting_tomorrow(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00'));
        $firstOfDay = $this->createMeeting('2026-12-11 00:00:00');
        $lastOfDay = $this->createMeeting('2026-12-11 23:00:00');
        $today = $this->createMeeting('2026-12-10 20:00:00');
        $dayAfterTomorrow = $this->createMeeting('2026-12-12 00:00:00');

        $this->runReminders('eve')
            ->expectsOutput('前日のリマインダーを 2 件の面談に送信しました。')
            ->assertExitCode(0);

        foreach ([$firstOfDay, $lastOfDay] as $meeting) {
            Notification::assertSentTo(
                [$meeting->student, $meeting->coach],
                MeetingReminderNotification::class,
                fn (MeetingReminderNotification $n) => $n->meeting->is($meeting) && $n->window === MeetingReminderWindow::Eve,
            );
        }
        Notification::assertNotSentTo(
            [$today->student, $today->coach, $dayAfterTomorrow->student, $dayAfterTomorrow->coach],
            MeetingReminderNotification::class,
        );
        Notification::assertCount(4);
    }

    // ---------------------------------------------------------------- 1 時間前

    public function test_one_hour_before_sends_to_meetings_starting_in_55_to_65_minutes(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        // 範囲の両端(55 分後・65 分後)は含む
        $in55Minutes = $this->createMeeting('2026-12-10 13:55:00');
        $in65Minutes = $this->createMeeting('2026-12-10 14:05:00');
        // 55 分より前(開始まで 55 分を切ってから予約された面談を含む)・65 分より後は対象外
        $in54Minutes = $this->createMeeting('2026-12-10 13:54:00');
        $in66Minutes = $this->createMeeting('2026-12-10 14:06:00');
        $alreadyStarted = $this->createMeeting('2026-12-10 12:00:00');
        $tomorrow = $this->createMeeting('2026-12-11 13:00:00');

        $this->runReminders('one_hour_before')
            ->expectsOutput('1 時間前のリマインダーを 2 件の面談に送信しました。')
            ->assertExitCode(0);

        foreach ([$in55Minutes, $in65Minutes] as $meeting) {
            Notification::assertSentTo(
                [$meeting->student, $meeting->coach],
                MeetingReminderNotification::class,
                fn (MeetingReminderNotification $n) => $n->meeting->is($meeting) && $n->window === MeetingReminderWindow::OneHourBefore,
            );
        }
        Notification::assertNotSentTo(
            [
                $in54Minutes->student, $in54Minutes->coach,
                $in66Minutes->student, $in66Minutes->coach,
                $alreadyStarted->student, $alreadyStarted->coach,
                $tomorrow->student, $tomorrow->coach,
            ],
            MeetingReminderNotification::class,
        );
        Notification::assertCount(4);
    }

    // ---------------------------------------------------------------- 対象外

    public function test_canceled_and_completed_meetings_are_skipped(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $canceled = $this->createMeeting('2026-12-10 14:00:00');
        $canceled->update(['status' => MeetingStatus::Canceled, 'canceled_at' => now()]);
        $completed = $this->createMeeting('2026-12-10 14:05:00');
        $completed->update(['status' => MeetingStatus::Completed, 'completed_at' => now()]);

        $this->runReminders('one_hour_before')
            ->expectsOutput('1 時間前のリマインダーを 0 件の面談に送信しました。')
            ->assertExitCode(0);

        Notification::assertNothingSent();
        $this->assertSame(0, MeetingReminder::query()->count());
    }

    public function test_participants_who_are_not_in_progress_do_not_receive(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $graduatedStudent = User::factory()->student()->graduated()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting1 = $this->createMeeting('2026-12-10 14:00:00', $graduatedStudent, $coach);
        $student = User::factory()->student()->inProgress()->create();
        $withdrawnCoach = User::factory()->coach()->withdrawn()->create();
        $meeting2 = $this->createMeeting('2026-12-10 14:05:00', $student, $withdrawnCoach);

        $this->runReminders('one_hour_before')->assertExitCode(0);

        Notification::assertSentTo([$coach, $student], MeetingReminderNotification::class);
        Notification::assertNotSentTo([$graduatedStudent, $withdrawnCoach], MeetingReminderNotification::class);
        Notification::assertCount(2);
        // 片方にしか届かなくても送信記録は残す(再実行で相手側に送り直さない)
        $this->assertTrue($meeting1->reminders()->exists());
        $this->assertTrue($meeting2->reminders()->exists());
    }

    public function test_soft_deleted_coach_does_not_receive_but_student_sees_coach_name(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチ太郎']);
        $this->createMeeting('2026-12-10 14:00:00', $student, $coach);
        $coach->delete();

        $this->runReminders('one_hour_before')->assertExitCode(0);

        $this->assertSame(0, $coach->notifications()->count());
        $this->assertStringContainsString('コーチ太郎 さんとの面談があります', $student->notifications()->sole()->data['message']);
    }

    // ---------------------------------------------------------------- 重複配信の防止

    public function test_running_twice_does_not_send_the_same_reminder_again(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $meeting = $this->createMeeting('2026-12-10 14:00:00');

        $this->runReminders('one_hour_before')->assertExitCode(0);
        $this->runReminders('one_hour_before')
            ->expectsOutput('1 時間前のリマインダーを 0 件の面談に送信しました。')
            ->assertExitCode(0);
        // 5 分後の定期実行でも、まだ 55〜65 分後の範囲にあるが送らない
        $this->travelTo(Carbon::parse('2026-12-10 13:05:00'));
        $this->runReminders('one_hour_before')->assertExitCode(0);

        Notification::assertSentToTimes($meeting->student, MeetingReminderNotification::class, 1);
        Notification::assertSentToTimes($meeting->coach, MeetingReminderNotification::class, 1);
        $this->assertSame(1, MeetingReminder::query()->count());
    }

    public function test_eve_and_one_hour_before_are_sent_once_each(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00'));
        $meeting = $this->createMeeting('2026-12-11 14:00:00');

        $this->runReminders('eve')->assertExitCode(0);
        $this->travelTo(Carbon::parse('2026-12-11 13:00:00'));
        $this->runReminders('one_hour_before')->assertExitCode(0);

        Notification::assertSentToTimes($meeting->student, MeetingReminderNotification::class, 2);
        Notification::assertSentTo($meeting->student, MeetingReminderNotification::class, fn ($n) => $n->window === MeetingReminderWindow::Eve);
        Notification::assertSentTo($meeting->student, MeetingReminderNotification::class, fn ($n) => $n->window === MeetingReminderWindow::OneHourBefore);
        $this->assertEqualsCanonicalizing(
            ['eve', 'one_hour_before'],
            $meeting->reminders()->pluck('reminder_window')->map->value->all(),
        );
    }

    // ---------------------------------------------------------------- 通知の中身

    public function test_notification_is_stored_with_counterpart_name_and_link_to_meeting(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生花子']);
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチ太郎']);
        $meeting = $this->createMeeting('2026-12-10 14:00:00', $student, $coach);

        $this->runReminders('one_hour_before')->assertExitCode(0);

        $toStudent = $student->notifications()->sole();
        $this->assertSame(MeetingReminderNotification::class, $toStudent->type);
        $this->assertSame('meeting_reminder', $toStudent->data['notification_type']);
        $this->assertSame('まもなく面談が始まります', $toStudent->data['title']);
        $this->assertSame('2026/12/10 14:00 から コーチ太郎 さんとの面談があります(基本情報技術者試験)。', $toStudent->data['message']);
        $this->assertSame(route('meetings.show', $meeting, false), $toStudent->data['url']);
        $this->assertNull($toStudent->read_at);

        $toCoach = $coach->notifications()->sole();
        $this->assertSame('2026/12/10 14:00 から 受講生花子 さんとの面談があります(基本情報技術者試験)。', $toCoach->data['message']);
    }

    public function test_eve_notification_title_and_mail(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 18:00:00'));
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生花子']);
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチ太郎']);
        $meeting = $this->createMeeting('2026-12-11 14:00:00', $student, $coach);

        $notification = new MeetingReminderNotification($meeting, MeetingReminderWindow::Eve, $coach);
        $mail = $notification->toMail($student);

        $this->assertSame(['database', 'mail'], $notification->via($student));
        $this->assertSame('明日は面談の予定があります', $notification->title());
        $this->assertSame('【Certify LMS】明日は面談の予定があります', $mail->subject);
        $this->assertSame('受講生花子 さん', $mail->greeting);
        $this->assertContains('2026/12/11 14:00 から コーチ太郎 さんとの面談があります(基本情報技術者試験)。', $mail->introLines);
        $this->assertSame(url(route('meetings.show', $meeting, false)), $mail->actionUrl);
    }

    // ---------------------------------------------------------------- 送信の失敗

    public function test_failed_sending_leaves_no_record_so_next_run_retries(): void
    {
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $this->createMeeting('2026-12-10 14:00:00');
        $this->createMeeting('2026-12-10 14:05:00');
        // 通知を送る直前に失敗させる(メールサーバーに繋がらない等の代わり)
        EventFacade::listen(NotificationSending::class, function (): void {
            throw new RuntimeException('SMTP に接続できません');
        });

        $this->runReminders('one_hour_before')
            ->expectsOutput('1 時間前のリマインダーを 0 件の面談に送信しました。')
            ->assertExitCode(1);

        $this->assertSame(0, MeetingReminder::query()->count());
    }

    // ---------------------------------------------------------------- 入力・スケジュール

    public function test_invalid_window_is_rejected(): void
    {
        Notification::fake();
        $this->travelTo(Carbon::parse('2026-12-10 13:00:00'));
        $this->createMeeting('2026-12-10 14:00:00');

        $this->runReminders('tomorrow')
            ->expectsOutput('--window には eve(前日)か one_hour_before(1 時間前)を指定してください。')
            ->assertExitCode(2);
        $this->artisan('notifications:send-meeting-reminders')->assertExitCode(2);

        Notification::assertNothingSent();
        $this->assertSame(0, MeetingReminder::query()->count());
    }

    public function test_both_windows_are_scheduled(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->filter(fn (Event $event) => str_contains((string) $event->command, 'notifications:send-meeting-reminders'))
            ->mapWithKeys(fn (Event $event) => [
                str_contains((string) $event->command, '--window=eve') ? 'eve' : 'one_hour_before' => $event->expression,
            ]);

        $this->assertSame(['eve' => '0 18 * * *', 'one_hour_before' => '*/5 * * * *'], $events->sortKeys()->all());
    }
}
