<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShowTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_can_view_other_students_thread_with_replies_in_order(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create(['title' => '他の人の質問', 'body' => "1 行目\n2 行目"]);
        QaReply::factory()->forThread($thread)->create(['body' => '2 番目の回答', 'created_at' => now()->subHour()]);
        QaReply::factory()->forThread($thread)->create(['body' => '1 番目の回答', 'created_at' => now()->subHours(2)]);

        $response = $this->actingAs($student)->get(route('qa-board.show', $thread));

        $response->assertOk();
        $response->assertViewIs('qa-thread.show');
        $response->assertSee('他の人の質問');
        $response->assertSee('1 行目<br />', false);
        $response->assertSeeInOrder(['1 番目の回答', '2 番目の回答']);
        // 他人のスレッドには編集・削除・解決ボタンが出ない
        $response->assertDontSee(route('qa-board.edit', $thread));
        $response->assertDontSee('解決済にする');
        // 回答フォームは出る
        $response->assertSee(route('qa-board.replies.store', $thread));
    }

    public function test_author_sees_edit_delete_and_resolve_buttons(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();

        $this->actingAs($student)->get(route('qa-board.show', $thread))
            ->assertSee(route('qa-board.edit', $thread))
            ->assertSee('解決済にする')
            ->assertSee('この質問を削除しますか？');
    }

    public function test_body_is_escaped(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create(['body' => '<script>alert(1)</script>']);

        $this->actingAs($student)->get(route('qa-board.show', $thread))
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;', false);
    }

    public function test_thread_of_unpublished_certification_returns_404_for_student_and_coach(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->create();
        $archived = Certification::factory()->archived()->create();
        $draft = Certification::factory()->draft()->create();
        $this->assignCoach($archived, $coach);
        $this->assignCoach($draft, $coach);

        foreach ([$archived, $draft] as $certification) {
            $thread = QaThread::factory()->forCertification($certification)->create();

            // 資格ごと存在しない扱い(担当コーチでも同じ)
            $this->actingAs($student)->get(route('qa-board.show', $thread))->assertNotFound();
            $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertNotFound();
        }
    }

    public function test_coach_can_view_only_assigned_certification_threads(): void
    {
        $coach = User::factory()->coach()->create();
        $assigned = Certification::factory()->published()->create();
        $this->assignCoach($assigned, $coach);
        $mine = QaThread::factory()->forCertification($assigned)->create();
        $other = QaThread::factory()->create();

        $this->actingAs($coach)->get(route('qa-board.show', $mine))
            ->assertOk()
            ->assertSee(route('qa-board.replies.store', $mine));
        $this->actingAs($coach)->get(route('qa-board.show', $other))->assertForbidden();
    }

    public function test_unassigned_coach_loses_access(): void
    {
        $coach = User::factory()->coach()->create();
        $certification = Certification::factory()->published()->create();
        $this->assignCoach($certification, $coach);
        $thread = QaThread::factory()->forCertification($certification)->create();

        CertificationCoachAssignment::query()
            ->where('certification_id', $certification->id)
            ->where('user_id', $coach->id)
            ->update(['unassigned_at' => now()]);

        $this->actingAs($coach)->get(route('qa-board.show', $thread))->assertForbidden();
    }

    public function test_unknown_thread_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('qa-board.show', ['thread' => '01ARZ3NDEKTSV4RRFFQ69G5FAV']))->assertNotFound();
    }
}
