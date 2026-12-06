<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Enums\MeetingQuotaTransactionType;
use App\Enums\MeetingStatus;
use App\Exceptions\MeetingQuota\InsufficientMeetingQuotaException;
use App\Exceptions\Mentoring\MeetingNoAvailableCoachException;
use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingReservedNotification;
use App\UseCases\Meeting\StoreAction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * StoreAction(面談予約)の検証。
 *
 * - 空きコーチを割り当てて reserved で作成し、面談回数を 1 回消費して、コーチに通知する
 * - 残面談回数が 0 なら予約しない
 * - コーチの面談可能時間の外なら予約しない
 * - 同じコーチ・同じ時刻の面談が既にあり UNIQUE 違反になったら、空きコーチなしにして面談回数も消費しない
 */
class StoreActionTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private User $coach;

    private Enrollment $enrollment;

    private Carbon $scheduledAt;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->student = User::factory()->student()->inProgress()->create(['max_meetings' => 3]);
        $admin = User::factory()->admin()->create();
        $this->coach = User::factory()->coach()->inProgress()->create([
            'meeting_url' => 'https://meet.example.com/coach-room',
        ]);
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($this->coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        // 月曜 9:00〜18:00 が面談可能
        CoachAvailability::factory()->forCoach($this->coach)->onDay(1)->timeRange('09:00:00', '18:00:00')->create();

        $this->enrollment = Enrollment::factory()->for($this->student, 'user')->for($certification)->learning()->create();
        $this->scheduledAt = now()->startOfDay()->next(Carbon::MONDAY)->setTime(10, 0); // 次の月曜 10:00
    }

    public function test_reserves_meeting_with_available_coach_consumes_quota_and_notifies_coach(): void
    {
        $meeting = app(StoreAction::class)($this->enrollment, $this->scheduledAt, '学習計画を相談したい');

        $this->assertSame(MeetingStatus::Reserved, $meeting->status);
        $this->assertSame($this->coach->id, $meeting->coach_id);
        $this->assertSame($this->student->id, $meeting->student_id);
        $this->assertTrue($meeting->scheduled_at->equalTo($this->scheduledAt));
        $this->assertSame('学習計画を相談したい', $meeting->topic);
        $this->assertSame('https://meet.example.com/coach-room', $meeting->meeting_url_snapshot);

        // 面談回数を 1 回消費し、その記録が面談に紐づく
        $this->assertDatabaseHas('meeting_quota_transactions', [
            'id' => $meeting->meeting_quota_transaction_id,
            'user_id' => $this->student->id,
            'related_meeting_id' => $meeting->id,
            'type' => MeetingQuotaTransactionType::Consumed->value,
            'amount' => -1,
        ]);

        Notification::assertSentTo($this->coach, MeetingReservedNotification::class);
        Notification::assertNotSentTo($this->student, MeetingReservedNotification::class);
    }

    public function test_rejects_when_no_meeting_quota_remains(): void
    {
        $this->student->update(['max_meetings' => 0]);

        $this->expectException(InsufficientMeetingQuotaException::class);

        try {
            app(StoreAction::class)($this->enrollment->fresh(), $this->scheduledAt, '相談したい');
        } finally {
            $this->assertSame(0, Meeting::query()->count());
            Notification::assertNothingSent();
        }
    }

    public function test_rejects_time_outside_coach_availability(): void
    {
        $tuesday = now()->startOfDay()->next(Carbon::TUESDAY)->setTime(10, 0); // 火曜は面談可能時間なし

        $this->expectException(MeetingOutOfAvailabilityException::class);

        try {
            app(StoreAction::class)($this->enrollment, $tuesday, '相談したい');
        } finally {
            $this->assertSame(0, Meeting::query()->count());
        }
    }

    public function test_unique_violation_becomes_no_available_coach_and_rolls_back(): void
    {
        // 同じコーチ・同じ時刻にキャンセル済みの面談がある(抽出はすり抜けるが UNIQUE で弾かれる)
        Meeting::factory()->canceled()->forCoach($this->coach)->create(['scheduled_at' => $this->scheduledAt]);

        $this->expectException(MeetingNoAvailableCoachException::class);

        try {
            app(StoreAction::class)($this->enrollment, $this->scheduledAt, '相談したい');
        } finally {
            $this->assertSame(0, Meeting::query()->where('status', MeetingStatus::Reserved->value)->count());
            $this->assertDatabaseMissing('meeting_quota_transactions', [
                'user_id' => $this->student->id,
                'type' => MeetingQuotaTransactionType::Consumed->value,
            ]);
            Notification::assertNothingSent();
        }
    }
}
