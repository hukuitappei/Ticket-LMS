<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_author_can_open_edit_form(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create(['title' => '元のタイトル']);

        $this->actingAs($student)->get(route('qa-board.edit', $thread))
            ->assertOk()
            ->assertViewIs('qa-thread.edit')
            ->assertSee('元のタイトル');
    }

    public function test_author_can_update_title_and_body_but_not_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();
        $originalCertificationId = $thread->certification_id;
        $other = Certification::factory()->published()->create();

        $response = $this->actingAs($student)->patch(route('qa-board.update', $thread), [
            'title' => '新しいタイトル',
            'body' => '新しい本文',
            'certification_id' => $other->id,
        ]);

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('success', '質問を更新しました。');
        $fresh = $thread->fresh();
        $this->assertSame('新しいタイトル', $fresh->title);
        $this->assertSame('新しい本文', $fresh->body);
        $this->assertSame($originalCertificationId, $fresh->certification_id);
    }

    public function test_resolved_thread_can_be_edited_and_stays_resolved(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->resolved()->create();

        $this->actingAs($student)->patch(route('qa-board.update', $thread), [
            'title' => '解決後に直したタイトル',
            'body' => '本文',
        ])->assertSessionHasNoErrors();

        $this->assertTrue($thread->fresh()->isResolved());
    }

    public function test_validation(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create(['title' => '元のタイトル']);

        $this->actingAs($student)->patch(route('qa-board.update', $thread), [
            'title' => '',
            'body' => Str::repeat('あ', 5001),
        ])->assertSessionHasErrors(['title', 'body']);

        $this->assertSame('元のタイトル', $thread->fresh()->title);
    }

    public function test_other_student_and_coach_cannot_edit(): void
    {
        $thread = QaThread::factory()->create(['title' => '元のタイトル']);
        $otherStudent = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->create();
        $this->assignCoach($thread->certification, $coach);

        foreach ([$otherStudent, $coach] as $user) {
            $this->actingAs($user)->get(route('qa-board.edit', $thread))->assertForbidden();
            $this->actingAs($user)->patch(route('qa-board.update', $thread), [
                'title' => '書き換え',
                'body' => '書き換え',
            ])->assertForbidden();
        }

        $this->assertSame('元のタイトル', $thread->fresh()->title);
    }

    public function test_author_cannot_edit_after_certification_is_unpublished(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $thread = QaThread::factory()->forCertification($certification)->byUser($student)->create();

        $certification->update(['status' => 'archived']);

        $this->actingAs($student)->get(route('qa-board.edit', $thread))->assertNotFound();
        $this->actingAs($student)->patch(route('qa-board.update', $thread), [
            'certification_id' => $certification->id,
            'title' => '変更後',
            'body' => '変更後',
        ])->assertNotFound();
        $this->actingAs($student)->post(route('qa-board.resolve', $thread))->assertNotFound();
        $this->actingAs($student)->delete(route('qa-board.destroy', $thread))->assertNotFound();
        $this->assertModelExists($thread);
    }
}
