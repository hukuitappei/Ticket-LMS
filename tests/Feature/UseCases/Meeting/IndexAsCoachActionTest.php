<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Meeting;
use App\Models\User;
use App\UseCases\Meeting\IndexAsCoachAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * IndexAsCoachAction(コーチの面談一覧)の検証。
 *
 * - 自分が担当する面談だけを返し、upcoming は次の面談が先頭(古い順)になる
 * - 受講生で絞り込める
 */
class IndexAsCoachActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_upcoming_lists_own_meetings_in_ascending_order(): void
    {
        $coach = User::factory()->coach()->create();
        $later = Meeting::factory()->reserved()->forCoach($coach)->create(['scheduled_at' => now()->addDays(5)->startOfHour()]);
        $soon = Meeting::factory()->reserved()->forCoach($coach)->create(['scheduled_at' => now()->addDays(2)->startOfHour()]);
        Meeting::factory()->reserved()->create(); // 別のコーチの面談

        $ids = app(IndexAsCoachAction::class)($coach, 'upcoming')->pluck('id')->all();

        $this->assertSame([$soon->id, $later->id], $ids);
    }

    public function test_filters_by_student(): void
    {
        $coach = User::factory()->coach()->create();
        $student = User::factory()->student()->inProgress()->create();
        $target = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create();
        Meeting::factory()->reserved()->forCoach($coach)->create(); // 別の受講生の面談

        $ids = app(IndexAsCoachAction::class)($coach, 'all', $student->id)->pluck('id')->all();

        $this->assertSame([$target->id], $ids);
    }
}
