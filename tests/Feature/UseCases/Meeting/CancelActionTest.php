<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\MeetingStatus;
use App\Exceptions\Mentoring\MeetingAlreadyStartedException;
use App\Exceptions\Mentoring\MeetingStatusTransitionException;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingCanceledNotification;
use App\UseCases\Meeting\CancelAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * CancelAction(面談キャンセル)の検証。
 *
 * - 開始前の予約済み面談をキャンセルし、面談回数を 1 回返却して、キャンセルしていない側に通知する
 * - 予約済みでない面談はキャンセルできない
 * - 開始時刻を過ぎた面談はキャンセルできない
 */
class CancelActionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coach;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->student = User::factory()->student()->inProgress()->create(['max_meetings' => 3]);
        $this->coach = User::factory()->coach()->inProgress()->create();
    }

    public function test_cancels_reserved_meeting_refunds_quota_and_notifies_other_party(): void
    {
        $meeting = Meeting::factory()->reserved()->forCoach($this->coach)->forStudent($this->student)->create([
            'scheduled_at' => now()->addDays(3)->startOfHour(),
        ]);

        $result = app(CancelAction::class)($meeting, $this->student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
        $this->assertSame($this->student->id, $result->canceled_by_user_id);
        $this->assertNotNull($result->canceled_at);
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'user_id' => $this->student->id,
            'related_meeting_id' => $meeting->id,
            'type' => MeetingQuotaTransactionType::Refunded->value,
            'amount' => 1,
        ]);

        // キャンセルした受講生本人には送らず、コーチにだけ送る
        Notification::assertSentTo($this->coach, MeetingCanceledNotification::class);
        Notification::assertNotSentTo($this->student, MeetingCanceledNotification::class);
    }

    public function test_rejects_meeting_that_is_not_reserved(): void
    {
        $meeting = Meeting::factory()->completed()->forCoach($this->coach)->forStudent($this->student)->create();

        $this->expectException(MeetingStatusTransitionException::class);

        try {
            app(CancelAction::class)($meeting, $this->student);
        } finally {
            $this->assertSame(MeetingStatus::Completed, $meeting->fresh()->status);
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'related_meeting_id' => $meeting->id,
                'type' => MeetingQuotaTransactionType::Refunded->value,
            ]);
            Notification::assertNothingSent();
        }
    }

    public function test_rejects_meeting_that_has_already_started(): void
    {
        $meeting = Meeting::factory()->reserved()->forCoach($this->coach)->forStudent($this->student)->create([
            'scheduled_at' => now()->subMinutes(10),
        ]);

        $this->expectException(MeetingAlreadyStartedException::class);

        try {
            app(CancelAction::class)($meeting, $this->coach);
        } finally {
            $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
            Notification::assertNothingSent();
        }
    }
}
