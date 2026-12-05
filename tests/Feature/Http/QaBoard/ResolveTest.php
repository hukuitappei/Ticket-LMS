<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class ResolveTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_resolve_thread(): void
    {
        Carbon::setTestNow('2026-11-29 10:00:00');
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();

        $response = $this->actingAs($student)->post(route('qa-board.resolve', $thread));

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を解決済にマークしました。');
        $fresh = $thread->fresh();
        $this->assertSame(QaThreadStatus::Resolved, $fresh->status);
        $this->assertSame('2026-11-29 10:00:00', $fresh->resolved_at->format('Y-m-d H:i:s'));
    }

    public function test_author_can_unresolve_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->resolved()->create();

        $response = $this->actingAs($student)->post(route('qa-board.unresolve', $thread));

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を未解決に戻しました。');
        $fresh = $thread->fresh();
        $this->assertSame(QaThreadStatus::Open, $fresh->status);
        $this->assertNull($fresh->resolved_at);
    }

    public function test_cannot_resolve_twice_or_unresolve_open_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $resolved = QaThread::factory()->byUser($student)->resolved()->create();
        $open = QaThread::factory()->byUser($student)->create();

        $this->actingAs($student)->post(route('qa-board.resolve', $resolved))->assertForbidden();
        $this->actingAs($student)->post(route('qa-board.unresolve', $open))->assertForbidden();
    }

    public function test_other_student_and_coach_cannot_resolve(): void
    {
        $thread = QaThread::factory()->create();
        $other = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->create();
        $this->assignCoach($thread->certification, $coach);

        $this->actingAs($other)->post(route('qa-board.resolve', $thread))->assertForbidden();
        $this->actingAs($coach)->post(route('qa-board.resolve', $thread))->assertForbidden();

        $this->assertSame(QaThreadStatus::Open, $thread->fresh()->status);
    }
}
