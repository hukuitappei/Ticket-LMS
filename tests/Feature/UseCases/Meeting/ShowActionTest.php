<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Models\Meeting;
use App\UseCases\Meeting\ShowAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ShowAction(面談詳細)の検証。詳細画面で使う関連をまとめて読み込む。
 */
class ShowActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_loads_relations_for_detail_view(): void
    {
        $meeting = Meeting::factory()->reserved()->create();

        $result = app(ShowAction::class)(Meeting::query()->findOrFail($meeting->id));

        foreach (['enrollment', 'coach', 'student', 'canceledBy', 'meetingMemo'] as $relation) {
            $this->assertTrue($result->relationLoaded($relation), "{$relation} が読み込まれているはず");
        }
        $this->assertTrue($result->enrollment->relationLoaded('certification'));
    }
}
