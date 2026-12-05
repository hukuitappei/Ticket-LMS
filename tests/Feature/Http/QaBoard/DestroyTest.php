<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DestroyTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_can_delete_thread_without_replies(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();

        $response = $this->actingAs($student)->delete(route('qa-board.destroy', $thread));

        $response->assertRedirect(route('qa-board.index'));
        $response->assertSessionHas('success', '質問を削除しました。');
        $this->assertModelMissing($thread);
    }

    public function test_author_cannot_delete_thread_with_replies(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();
        QaReply::factory()->forThread($thread)->create();

        // 削除ボタンは出し、押したときに理由をエラー表示する
        $this->actingAs($student)->get(route('qa-board.show', $thread))
            ->assertSee('この質問を削除しますか？');

        $response = $this->actingAs($student)
            ->from(route('qa-board.show', $thread))
            ->delete(route('qa-board.destroy', $thread));

        $response->assertRedirect(route('qa-board.show', $thread));
        $response->assertSessionHas('error', '回答が付いているスレッドは削除できません。');
        $this->assertModelExists($thread);
    }

    public function test_deleting_thread_with_replies_returns_409_for_json(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();
        QaReply::factory()->forThread($thread)->create();

        $this->actingAs($student)->deleteJson(route('qa-board.destroy', $thread))->assertStatus(409);
        $this->assertModelExists($thread);
    }

    public function test_author_can_delete_after_all_replies_are_removed(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $thread = QaThread::factory()->byUser($student)->create();
        $reply = QaReply::factory()->forThread($thread)->create();
        $reply->delete();

        $this->actingAs($student)->delete(route('qa-board.destroy', $thread))
            ->assertRedirect(route('qa-board.index'));
        $this->assertModelMissing($thread);
    }

    public function test_other_student_cannot_delete(): void
    {
        $thread = QaThread::factory()->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)->delete(route('qa-board.destroy', $thread))->assertForbidden();
        $this->assertModelExists($thread);
    }
}
