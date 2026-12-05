<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ReplyTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_can_reply(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $response = $this->actingAs($student)->post(route('qa-board.replies.store', $thread), [
            'body' => '回答します',
        ]);

        $reply = QaReply::query()->sole();
        $response->assertRedirect(route('qa-board.show', $thread).'#reply-'.$reply->id);
        $response->assertSessionHas('success', '回答を投稿しました。');
        $this->assertSame($student->id, $reply->user_id);
        $this->assertSame($thread->id, $reply->qa_thread_id);
    }

    public function test_assigned_coach_can_reply_but_unassigned_coach_cannot(): void
    {
        $thread = QaThread::factory()->create();
        $assigned = User::factory()->coach()->create();
        $unassigned = User::factory()->coach()->create();
        $this->assignCoach($thread->certification, $assigned);

        $this->actingAs($assigned)->post(route('qa-board.replies.store', $thread), ['body' => 'コーチの回答'])
            ->assertSessionHasNoErrors();
        $this->actingAs($unassigned)->post(route('qa-board.replies.store', $thread), ['body' => '担当外'])
            ->assertForbidden();

        $this->assertDatabaseCount('qa_replies', 1);
    }

    public function test_reply_to_thread_of_unpublished_certification_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->forCertification(Certification::factory()->archived()->create())->create();
        $reply = QaReply::factory()->forThread($thread)->byUser($student)->create(['body' => '元の回答']);

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '回答'])->assertNotFound();
        $this->actingAs($student)->get(route('qa-board.replies.edit', [$thread, $reply]))->assertNotFound();
        $this->actingAs($student)->delete(route('qa-board.replies.destroy', [$thread, $reply]))->assertNotFound();
        $this->assertModelExists($reply);
    }

    public function test_reply_can_be_added_to_resolved_thread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->resolved()->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => '補足です'])
            ->assertSessionHasNoErrors();
    }

    public function test_reply_validation(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => ''])
            ->assertSessionHasErrors('body');
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => Str::repeat('あ', 5001)])
            ->assertSessionHasErrors('body');
        $this->actingAs($student)->post(route('qa-board.replies.store', $thread), ['body' => Str::repeat('あ', 5000)])
            ->assertSessionHasNoErrors();
    }

    public function test_admin_cannot_reply(): void
    {
        $admin = User::factory()->admin()->create();
        $thread = QaThread::factory()->create();

        $this->actingAs($admin)->post(route('qa-board.replies.store', $thread), ['body' => '管理者の回答'])
            ->assertForbidden();
        $this->assertDatabaseCount('qa_replies', 0);
    }

    public function test_author_can_edit_and_update_reply(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $reply = QaReply::factory()->byUser($student)->create(['body' => '元の回答']);
        $thread = $reply->thread;

        $this->actingAs($student)->get(route('qa-board.replies.edit', [$thread, $reply]))
            ->assertOk()
            ->assertViewIs('qa-thread.reply-edit')
            ->assertSee('元の回答');

        $this->actingAs($student)->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '直した回答'])
            ->assertRedirect(route('qa-board.show', $thread).'#reply-'.$reply->id)
            ->assertSessionHas('success', '回答を更新しました。');

        $this->assertSame('直した回答', $reply->fresh()->body);
    }

    public function test_author_can_delete_reply(): void
    {
        $coach = User::factory()->coach()->create();
        $reply = QaReply::factory()->byUser($coach)->create();
        $this->assignCoach($reply->thread->certification, $coach);

        $this->actingAs($coach)->delete(route('qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertRedirect(route('qa-board.show', $reply->thread))
            ->assertSessionHas('success', '回答を削除しました。');

        $this->assertModelMissing($reply);
    }

    public function test_others_cannot_edit_or_delete_reply(): void
    {
        $reply = QaReply::factory()->create(['body' => '元の回答']);
        $thread = $reply->thread;
        $threadAuthor = $thread->user;
        $otherStudent = User::factory()->student()->inProgress()->create();

        foreach ([$threadAuthor, $otherStudent] as $user) {
            $this->actingAs($user)->get(route('qa-board.replies.edit', [$thread, $reply]))->assertForbidden();
            $this->actingAs($user)->patch(route('qa-board.replies.update', [$thread, $reply]), ['body' => '書き換え'])
                ->assertForbidden();
            $this->actingAs($user)->delete(route('qa-board.replies.destroy', [$thread, $reply]))->assertForbidden();
        }

        $this->assertSame('元の回答', $reply->fresh()->body);
    }

    public function test_reply_of_another_thread_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $reply = QaReply::factory()->byUser($student)->create();
        $otherThread = QaThread::factory()->create();

        $this->actingAs($student)->get(route('qa-board.replies.edit', [$otherThread, $reply]))->assertNotFound();
    }

    public function test_edit_and_delete_buttons_are_shown_only_on_own_reply(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->create();
        $mine = QaReply::factory()->forThread($thread)->byUser($student)->create();
        $others = QaReply::factory()->forThread($thread)->create();

        $this->actingAs($student)->get(route('qa-board.show', $thread))
            ->assertSee(route('qa-board.replies.edit', [$thread, $mine]))
            ->assertDontSee(route('qa-board.replies.edit', [$thread, $others]))
            ->assertSee('自分の回答');
    }
}
