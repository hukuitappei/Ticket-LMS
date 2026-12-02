<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Enums\MeetingStatus;
use App\Events\ChatMessageSent;
use App\Models\Certification;
use App\Models\ChatMember;
use App\Models\ChatRoom;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\ChatMessageReceivedNotification;
use App\Notifications\MeetingCanceledNotification;
use App\Notifications\MeetingReservedNotification;
use App\Notifications\QaReplyReceivedNotification;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * 業務イベントで通知が当事者に届くことの検証(chat / Q&A 回答 / 面談予約 / 面談キャンセル)。
 *
 * - 届く相手: chat は送信者以外のルームメンバー、Q&A はスレッドの投稿者、
 *   面談予約は割り当てたコーチ、面談キャンセルはキャンセルしていない側
 * - イベントを起こした本人には届かない
 * - 受講中の受講生・コーチ以外(卒業・退会・管理者)には届かない
 * - チャネルはアプリ内通知(database)とメール(mail)の両方
 */
class DispatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Event::fake([ChatMessageSent::class]);
    }

    private function attachCoach(Certification $certification, User $coach): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * @param array<int, User> $coaches
     */
    private function createChatRoom(User $student, array $coaches): ChatRoom
    {
        $certification = Certification::factory()->published()->create();
        foreach ($coaches as $coach) {
            $this->attachCoach($certification, $coach);
        }

        $enrollment = Enrollment::factory()->for($student)->for($certification)->create();
        $room = ChatRoom::factory()->for($enrollment)->create();
        foreach ([$student, ...$coaches] as $member) {
            ChatMember::factory()->create(['chat_room_id' => $room->id, 'user_id' => $member->id]);
        }

        return $room;
    }

    // ---------------------------------------------------------------- chat

    public function test_student_chat_message_notifies_all_coaches_but_not_sender(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();
        $coach1 = User::factory()->coach()->inProgress()->create();
        $coach2 = User::factory()->coach()->inProgress()->create();
        $room = $this->createChatRoom($student, [$coach1, $coach2]);

        $this->actingAs($student)
            ->post(route('chat.storeMessage', $room), ['body' => '相談したいです。'])
            ->assertRedirect(route('chat.show', $room));

        Notification::assertSentTo([$coach1, $coach2], ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($student, ChatMessageReceivedNotification::class);
    }

    public function test_coach_chat_message_notifies_student_and_other_coaches(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();
        $coach1 = User::factory()->coach()->inProgress()->create();
        $coach2 = User::factory()->coach()->inProgress()->create();
        $room = $this->createChatRoom($student, [$coach1, $coach2]);

        $this->actingAs($coach1)
            ->post(route('chat.storeMessage', $room), ['body' => '例題から始めましょう。']);

        Notification::assertSentTo([$student, $coach2], ChatMessageReceivedNotification::class);
        Notification::assertNotSentTo($coach1, ChatMessageReceivedNotification::class);
    }

    public function test_chat_notification_is_stored_with_link_to_room(): void
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生花子']);
        $coach = User::factory()->coach()->inProgress()->create();
        $room = $this->createChatRoom($student, [$coach]);

        $this->actingAs($student)
            ->post(route('chat.storeMessage', $room), ['body' => '過去問の進め方を相談したいです。']);

        $notification = $coach->notifications()->sole();
        $this->assertSame(ChatMessageReceivedNotification::class, $notification->type);
        $this->assertSame('chat_message_received', $notification->data['notification_type']);
        $this->assertSame('受講生花子: 過去問の進め方を相談したいです。', $notification->data['message']);
        $this->assertSame(route('chat.show', $room, false), $notification->data['url']);
        $this->assertNull($notification->read_at);
    }

    // ---------------------------------------------------------------- Q&A

    public function test_reply_notifies_thread_author(): void
    {
        Notification::fake();
        $author = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $this->attachCoach($certification, $coach);
        $thread = QaThread::factory()->forCertification($certification)->byUser($author)->create();

        $this->actingAs($coach)
            ->post(route('qa-board.replies.store', $thread), ['body' => '前のセクションの公式を使っています。']);

        Notification::assertSentTo(
            $author,
            QaReplyReceivedNotification::class,
            function (QaReplyReceivedNotification $notification, array $channels) use ($author, $thread): bool {
                $data = $notification->toArray($author);

                return $channels === ['database', 'mail']
                    && $data['notification_type'] === 'qa_reply_received'
                    && str_starts_with($data['url'], route('qa-board.show', $thread, false).'#reply-');
            },
        );
        Notification::assertNotSentTo($coach, QaReplyReceivedNotification::class);
    }

    public function test_author_replying_to_own_thread_is_not_notified(): void
    {
        Notification::fake();
        $author = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $thread = QaThread::factory()->forCertification($certification)->byUser($author)->create();

        $this->actingAs($author)
            ->post(route('qa-board.replies.store', $thread), ['body' => '自己解決しました。']);

        Notification::assertNothingSent();
    }

    public function test_withdrawn_thread_author_is_not_notified(): void
    {
        Notification::fake();
        $author = User::factory()->student()->withdrawn()->create();
        $replier = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $thread = QaThread::factory()->forCertification($certification)->byUser($author)->create();

        $this->actingAs($replier)
            ->post(route('qa-board.replies.store', $thread), ['body' => '私も気になります。']);

        Notification::assertNothingSent();
    }

    // ---------------------------------------------------------------- 面談

    public function test_reservation_notifies_assigned_coach(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create(['max_meetings' => 3]);
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $this->attachCoach($certification, $coach);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();
        $enrollment = Enrollment::factory()->for($student, 'user')->for($certification)->learning()->create();
        $scheduledAt = now()->startOfDay()->next(Carbon::MONDAY)->setTime(10, 0);

        $this->actingAs($student)->post(route('meetings.store', $enrollment), [
            'scheduled_at' => $scheduledAt->format('Y-m-d\TH:i:s'),
            'topic' => '相談したい',
        ])->assertRedirect();

        $meeting = Meeting::query()->sole();
        Notification::assertSentTo(
            $coach,
            MeetingReservedNotification::class,
            fn (MeetingReservedNotification $notification) => $notification->meeting->is($meeting),
        );
        Notification::assertNotSentTo($student, MeetingReservedNotification::class);
    }

    public function test_cancel_by_student_notifies_coach(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($student)->post(route('meetings.cancel', $meeting))->assertRedirect();

        $this->assertSame(MeetingStatus::Canceled, $meeting->fresh()->status);
        Notification::assertSentTo(
            $coach,
            MeetingCanceledNotification::class,
            fn (MeetingCanceledNotification $notification) => $notification->canceledBy->is($student),
        );
        Notification::assertNotSentTo($student, MeetingCanceledNotification::class);
    }

    public function test_cancel_by_coach_notifies_student(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $this->actingAs($coach)->post(route('meetings.cancel', $meeting))->assertRedirect();

        Notification::assertSentTo($student, MeetingCanceledNotification::class);
        Notification::assertNotSentTo($coach, MeetingCanceledNotification::class);
    }

    public function test_failed_cancel_sends_nothing(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => now()->subHour(),
        ]);

        $this->actingAs($student)->post(route('meetings.cancel', $meeting));

        $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
        Notification::assertNothingSent();
    }

    // ---------------------------------------------------------------- メール

    public function test_mail_contains_title_message_and_absolute_link(): void
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生花子']);
        $coach = User::factory()->coach()->inProgress()->create(['name' => 'コーチ太郎']);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create([
            'scheduled_at' => Carbon::parse('2026-12-07 10:00:00'),
        ]);

        $mail = (new MeetingCanceledNotification($meeting, $coach))->toMail($student);

        $this->assertInstanceOf(MailMessage::class, $mail);
        $this->assertSame('【Certify LMS】面談がキャンセルされました', $mail->subject);
        $this->assertSame('受講生花子 さん', $mail->greeting);
        $this->assertContains('コーチ太郎 さんが 2026/12/07 10:00 の面談をキャンセルしました。', $mail->introLines);
        $this->assertSame(url(route('meetings.show', $meeting, false)), $mail->actionUrl);
    }
}
