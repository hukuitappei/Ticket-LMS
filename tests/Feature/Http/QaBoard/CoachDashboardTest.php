<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 質問掲示板のルートができたことで、コーチダッシュボードの「未回答 質問」が集計・表示されることを確認する。
 */
class CoachDashboardTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_coach_dashboard_shows_unanswered_threads_of_assigned_certifications(): void
    {
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);

        $unanswered = QaThread::factory()->forCertification($certification)->create(['title' => '未回答のスレッド']);
        $answered = QaThread::factory()->forCertification($certification)->create(['title' => '回答済みのスレッド']);
        QaReply::factory()->forThread($answered)->create();
        QaThread::factory()->create(['title' => '担当外のスレッド']);

        $this->actingAs($coach)->get(route('dashboard.index'))
            ->assertOk()
            ->assertSee('未回答 質問')
            ->assertSee('未回答のスレッド')
            ->assertSee(route('qa-board.show', $unanswered))
            ->assertDontSee('回答済みのスレッド')
            ->assertDontSee('担当外のスレッド');
    }

    public function test_sidebar_shows_qa_board_link_for_each_role(): void
    {
        $this->actingAs(User::factory()->student()->inProgress()->create())->get(route('dashboard.index'))
            ->assertSee('質問掲示板');
        $this->actingAs(User::factory()->coach()->create())->get(route('dashboard.index'))
            ->assertSee('質問対応');
        $this->actingAs(User::factory()->admin()->create())->get(route('dashboard.index'))
            ->assertSee('質問掲示板モデレーション');
    }
}
