<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\GoogleCalendar;

use App\Enums\MeetingStatus;
use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\GoogleCalendarCredential;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarClientContract;
use App\UseCases\Meeting\CancelAction;
use App\UseCases\Meeting\FetchAvailabilityAction;
use App\UseCases\Meeting\StoreAction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Mockery\MockInterface;
use Tests\TestCase;

/**
 * 面談機能（空き枠・予約・キャンセル）と Google カレンダー連携のつながりの検証。
 * Google との通信は GoogleCalendarClientContract を差し替えて、実際には行わない。
 *
 * - 空き枠: 連携済コーチの Google の予定と重なる枠を外す。未連携コーチは Google に問い合わせない。失敗したら外さない
 * - 予約: Google の予定があるコーチには割り当てない。成立したら予定を登録して ID を保存する。登録に失敗しても予約は成立
 * - キャンセル: 登録済の予定を削除する。削除に失敗してもキャンセルは成立。連携を解除したコーチには問い合わせない
 */
class MeetingGoogleCalendarSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $student;

    private Certification $certification;

    private Enrollment $enrollment;

    private Carbon $monday;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();

        $this->admin = User::factory()->admin()->create();
        $this->student = User::factory()->student()->inProgress()->create(['name' => '受講生花子', 'max_meetings' => 3]);
        $this->certification = Certification::factory()->published()->create();
        $this->enrollment = Enrollment::factory()->for($this->student, 'user')->for($this->certification)->learning()->create();
        $this->monday = now()->startOfDay()->next(Carbon::MONDAY); // 次の月曜 0:00
    }

    /**
     * 資格の担当にして、月曜 9:00〜12:00 を面談可能にしたコーチを作る。
     */
    private function makeCoach(bool $connected): User
    {
        $coach = User::factory()->coach()->inProgress()->create(['meeting_url' => 'https://meet.example.com/room']);
        $this->certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $this->admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('09:00:00', '12:00:00')->create();

        if ($connected) {
            GoogleCalendarCredential::factory()->forCoach($coach)->create();
        }

        return $coach;
    }

    /**
     * @return list<string> 空き枠の開始時刻（H:i）
     */
    private function slotTimes(): array
    {
        return app(FetchAvailabilityAction::class)($this->enrollment, $this->monday)
            ->map(fn (array $slot) => $slot['slot_start']->format('H:i'))
            ->all();
    }

    public function test_availability_excludes_slots_overlapping_google_busy_periods(): void
    {
        $this->makeCoach(connected: true);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            // 10:30〜11:15 に私用の予定 → 10:00 枠と 11:00 枠が重なる
            $mock->shouldReceive('busyPeriods')->once()->andReturn([
                ['start' => $this->monday->copy()->setTime(10, 30), 'end' => $this->monday->copy()->setTime(11, 15)],
            ]);
        });

        $this->assertSame(['09:00'], $this->slotTimes());
    }

    public function test_busy_period_touching_slot_edges_does_not_exclude_slot(): void
    {
        $this->makeCoach(connected: true);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            // 8:00〜9:00 と 12:00〜13:00 は、9:00〜12:00 の枠とは重ならない
            $mock->shouldReceive('busyPeriods')->andReturn([
                ['start' => $this->monday->copy()->setTime(8, 0), 'end' => $this->monday->copy()->setTime(9, 0)],
                ['start' => $this->monday->copy()->setTime(12, 0), 'end' => $this->monday->copy()->setTime(13, 0)],
            ]);
        });

        $this->assertSame(['09:00', '10:00', '11:00'], $this->slotTimes());
    }

    public function test_availability_of_unconnected_coach_does_not_call_google(): void
    {
        $this->makeCoach(connected: false);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('busyPeriods');
        });

        $this->assertSame(['09:00', '10:00', '11:00'], $this->slotTimes());
    }

    public function test_availability_falls_back_when_google_fails(): void
    {
        $this->makeCoach(connected: true);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('busyPeriods')->andThrow(new GoogleCalendarException('timeout'));
        });

        $this->assertSame(['09:00', '10:00', '11:00'], $this->slotTimes());
    }

    public function test_availability_counts_only_coaches_free_on_google(): void
    {
        $this->makeCoach(connected: true);
        $this->makeCoach(connected: false);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('busyPeriods')->once()->andReturn([
                ['start' => $this->monday->copy()->setTime(10, 0), 'end' => $this->monday->copy()->setTime(11, 0)],
            ]);
        });

        $slots = app(FetchAvailabilityAction::class)($this->enrollment, $this->monday)
            ->mapWithKeys(fn (array $slot) => [$slot['slot_start']->format('H:i') => $slot['available_coach_count']])
            ->all();

        $this->assertSame(['09:00' => 2, '10:00' => 1, '11:00' => 2], $slots);
    }

    public function test_store_assigns_coach_without_google_event_and_registers_event(): void
    {
        $busyCoach = $this->makeCoach(connected: true);
        $freeCoach = $this->makeCoach(connected: true);
        $scheduledAt = $this->monday->copy()->setTime(10, 0);

        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) use ($busyCoach, $freeCoach, $scheduledAt) {
            $mock->shouldReceive('busyPeriods')->andReturnUsing(
                fn (GoogleCalendarCredential $credential) => $credential->user_id === $busyCoach->id
                    ? [['start' => $scheduledAt->copy(), 'end' => $scheduledAt->copy()->addHour()]]
                    : [],
            );
            $mock->shouldReceive('createEvent')->once()
                ->withArgs(fn (GoogleCalendarCredential $credential, array $event) => $credential->user_id === $freeCoach->id
                    && $event['summary'] === '【Certify LMS】受講生花子 さんとの面談'
                    && str_contains($event['description'], '学習計画を相談したい')
                    && $event['location'] === 'https://meet.example.com/room'
                    && $event['start']->equalTo($scheduledAt)
                    && $event['end']->equalTo($scheduledAt->copy()->addHour()))
                ->andReturn('google-event-1');
        });

        $meeting = app(StoreAction::class)($this->enrollment, $scheduledAt, '学習計画を相談したい');

        $this->assertSame($freeCoach->id, $meeting->coach_id);
        $this->assertSame('google-event-1', $meeting->fresh()->google_event_id);
    }

    public function test_store_rejects_slot_when_only_coach_is_busy_on_google(): void
    {
        $this->makeCoach(connected: true);
        $scheduledAt = $this->monday->copy()->setTime(10, 0);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) use ($scheduledAt) {
            $mock->shouldReceive('busyPeriods')->andReturn([
                ['start' => $scheduledAt->copy(), 'end' => $scheduledAt->copy()->addHour()],
            ]);
            $mock->shouldNotReceive('createEvent');
        });

        $this->expectException(MeetingOutOfAvailabilityException::class);

        app(StoreAction::class)($this->enrollment, $scheduledAt, '相談');
    }

    public function test_store_succeeds_even_when_event_registration_fails(): void
    {
        $this->makeCoach(connected: true);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('busyPeriods')->andReturn([]);
            $mock->shouldReceive('createEvent')->andThrow(new GoogleCalendarException('500'));
        });

        $meeting = app(StoreAction::class)($this->enrollment, $this->monday->copy()->setTime(10, 0), '相談');

        $this->assertSame(MeetingStatus::Reserved, $meeting->fresh()->status);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_store_with_unconnected_coach_does_not_call_google(): void
    {
        $this->makeCoach(connected: false);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('busyPeriods');
            $mock->shouldNotReceive('createEvent');
        });

        $meeting = app(StoreAction::class)($this->enrollment, $this->monday->copy()->setTime(10, 0), '相談');

        $this->assertSame(MeetingStatus::Reserved, $meeting->status);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_cancel_deletes_registered_event(): void
    {
        $coach = $this->makeCoach(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($this->student)
            ->create(['scheduled_at' => now()->addDays(3)->startOfHour(), 'google_event_id' => 'google-event-1']);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) use ($coach) {
            $mock->shouldReceive('deleteEvent')->once()
                ->withArgs(fn (GoogleCalendarCredential $credential, string $eventId) => $credential->user_id === $coach->id && $eventId === 'google-event-1');
        });

        $result = app(CancelAction::class)($meeting, $this->student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
        $this->assertNull($meeting->fresh()->google_event_id);
    }

    public function test_cancel_succeeds_even_when_event_deletion_fails(): void
    {
        $coach = $this->makeCoach(connected: true);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($this->student)
            ->create(['scheduled_at' => now()->addDays(3)->startOfHour(), 'google_event_id' => 'google-event-1']);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldReceive('deleteEvent')->andThrow(new GoogleCalendarException('500'));
        });

        $result = app(CancelAction::class)($meeting, $coach);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
        $this->assertSame('google-event-1', $meeting->fresh()->google_event_id);
    }

    public function test_cancel_after_disconnecting_does_not_call_google(): void
    {
        $coach = $this->makeCoach(connected: false);
        $meeting = Meeting::factory()->reserved()->forCoach($coach)->forStudent($this->student)
            ->create(['scheduled_at' => now()->addDays(3)->startOfHour(), 'google_event_id' => 'google-event-1']);
        $this->mock(GoogleCalendarClientContract::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('deleteEvent');
        });

        $result = app(CancelAction::class)($meeting, $this->student);

        $this->assertSame(MeetingStatus::Canceled, $result->status);
    }
}
