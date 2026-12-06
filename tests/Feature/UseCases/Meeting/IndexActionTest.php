<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Meeting;
use App\Models\User;
use App\UseCases\Meeting\IndexAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * IndexAction(受講生の面談一覧)の検証。
 *
 * - 本人の面談だけを返す
 * - upcoming は今後の予約済み、past はキャンセル済み・完了済み、all はすべて(どれも新しい順)
 */
class IndexActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_filters_own_meetings_by_upcoming_past_and_all(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->create();

        $soon = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create(['scheduled_at' => now()->addDays(2)->startOfHour()]);
        $later = Meeting::factory()->reserved()->forCoach($coach)->forStudent($student)->create(['scheduled_at' => now()->addDays(5)->startOfHour()]);
        $completed = Meeting::factory()->completed()->forCoach($coach)->forStudent($student)->create(['scheduled_at' => now()->subDays(7)->startOfHour()]);
        $canceled = Meeting::factory()->canceled()->forCoach($coach)->forStudent($student)->create(['scheduled_at' => now()->subDays(3)->startOfHour()]);
        Meeting::factory()->reserved()->forCoach($coach)->create(); // 他の受講生の面談

        $action = app(IndexAction::class);

        $this->assertSame([$later->id, $soon->id], $action($student, 'upcoming')->pluck('id')->all());
        $this->assertSame([$canceled->id, $completed->id], $action($student, 'past')->pluck('id')->all());
        $this->assertSame(
            [$later->id, $soon->id, $canceled->id, $completed->id],
            $action($student, 'all')->pluck('id')->all(),
        );
    }
}
