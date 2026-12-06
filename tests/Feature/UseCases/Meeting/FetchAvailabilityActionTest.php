<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Certification;
use App\Models\CoachAvailability;
use App\Models\Enrollment;
use App\Models\User;
use App\UseCases\Meeting\FetchAvailabilityAction;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * FetchAvailabilityAction(予約可能な枠の取得)の検証。受講登録の資格の担当コーチの枠を 60 分単位で返す。
 */
class FetchAvailabilityActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_hourly_slots_of_assigned_coach(): void
    {
        $admin = User::factory()->admin()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $certification->coaches()->attach($coach->id, [
            'id' => (string) Str::ulid(),
            'assigned_by_user_id' => $admin->id,
            'assigned_at' => now(),
            'unassigned_at' => null,
        ]);
        CoachAvailability::factory()->forCoach($coach)->onDay(1)->timeRange('10:00:00', '12:00:00')->create();
        $enrollment = Enrollment::factory()->for($certification)->learning()->create();
        $monday = now()->startOfDay()->next(Carbon::MONDAY);

        $slots = app(FetchAvailabilityAction::class)($enrollment, $monday);

        $this->assertSame(['10:00', '11:00'], $slots->map(fn (array $slot) => $slot['slot_start']->format('H:i'))->all());
        $this->assertSame([1, 1], $slots->pluck('available_coach_count')->all());
    }
}
