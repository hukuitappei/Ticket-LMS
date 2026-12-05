<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Models\MeetingReminder;
use App\Models\User;
use App\Notifications\MeetingReminderNotification;
use App\UseCases\Meeting\SendMeetingReminderAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * SendMeetingReminderAction の検証(コマンドが抽出した後に状態が変わったときの再確認)。
 *
 * - 抽出後にキャンセルされた面談には送らない
 * - 別のプロセスが先に送っていたら(送信記録があれば)送らない
 * - 送ったら true を返し、送信記録を 1 件作る
 */
class SendMeetingReminderActionTest extends TestCase
{
    use RefreshDatabase;

    private function createMeeting(): Meeting
    {
        return Meeting::factory()->reserved()
            ->forCoach(User::factory()->coach()->inProgress()->create())
            ->create(['student_id' => User::factory()->student()->inProgress()->create()->id]);
    }

    public function test_sends_and_records_reminder(): void
    {
        Notification::fake();
        $meeting = $this->createMeeting();

        $result = app(SendMeetingReminderAction::class)($meeting, MeetingReminderWindow::Eve);

        $this->assertTrue($result);
        Notification::assertSentTo([$meeting->student, $meeting->coach], MeetingReminderNotification::class);
        $reminder = MeetingReminder::query()->sole();
        $this->assertSame($meeting->id, $reminder->meeting_id);
        $this->assertSame(MeetingReminderWindow::Eve, $reminder->reminder_window);
        $this->assertNotNull($reminder->sent_at);
    }

    public function test_meeting_canceled_after_extraction_is_skipped(): void
    {
        Notification::fake();
        $meeting = $this->createMeeting();
        // コマンドが抽出した後、送る前にキャンセルされた
        Meeting::query()->whereKey($meeting->id)->update(['status' => MeetingStatus::Canceled->value, 'canceled_at' => now()]);

        $result = app(SendMeetingReminderAction::class)($meeting, MeetingReminderWindow::OneHourBefore);

        $this->assertFalse($result);
        Notification::assertNothingSent();
        $this->assertSame(0, MeetingReminder::query()->count());
    }

    public function test_reminder_already_sent_by_another_process_is_skipped(): void
    {
        Notification::fake();
        $meeting = $this->createMeeting();
        $meeting->reminders()->create(['reminder_window' => MeetingReminderWindow::OneHourBefore, 'sent_at' => now()]);

        $result = app(SendMeetingReminderAction::class)($meeting, MeetingReminderWindow::OneHourBefore);

        $this->assertFalse($result);
        Notification::assertNothingSent();
        $this->assertSame(1, MeetingReminder::query()->count());
    }
}
