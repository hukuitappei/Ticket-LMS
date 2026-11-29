<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ModerationTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_threads_of_all_certifications_including_unpublished(): void
    {
        $admin = User::factory()->admin()->create();
        QaThread::factory()->forCertification(Certification::factory()->published()->create())->create(['title' => '公開中の質問']);
        QaThread::factory()->forCertification(Certification::factory()->draft()->create())->create(['title' => '下書きの質問']);
        QaThread::factory()->forCertification(Certification::factory()->archived()->create())->create(['title' => 'アーカイブの質問']);

        $response = $this->actingAs($admin)->get(route('admin.qa-board.index'));

        $response->assertOk();
        $response->assertSee('質問掲示板モデレーション');
        $response->assertSee('公開中の質問');
        $response->assertSee('下書きの質問');
        $response->assertSee('アーカイブの質問');
        $response->assertSee('3 件');
        // 管理者は投稿できない
        $response->assertDontSee(route('qa-board.create'));
    }

    public function test_admin_can_filter(): void
    {
        $admin = User::factory()->admin()->create();
        $draft = Certification::factory()->draft()->create();
        QaThread::factory()->forCertification($draft)->create(['title' => '下書きの質問']);
        QaThread::factory()->create(['title' => '他の質問']);

        $this->actingAs($admin)->get(route('admin.qa-board.index', ['certification_id' => $draft->id]))
            ->assertSee('下書きの質問')
            ->assertDontSee('他の質問');
    }

    public function test_admin_can_view_thread_but_has_no_edit_resolve_or_reply(): void
    {
        $admin = User::factory()->admin()->create();
        $thread = QaThread::factory()->forCertification(Certification::factory()->archived()->create())->create();
        $reply = QaReply::factory()->forThread($thread)->create();

        $response = $this->actingAs($admin)->get(route('admin.qa-board.show', $thread));

        $response->assertOk();
        $response->assertSee(route('admin.qa-board.destroy', $thread));
        $response->assertSee(route('admin.qa-board.replies.destroy', [$thread, $reply]));
        $response->assertDontSee(route('qa-board.edit', $thread));
        $response->assertDontSee(route('qa-board.replies.edit', [$thread, $reply]));
        $response->assertDontSee('解決済にする');
        $response->assertSee('管理者は閲覧 + モデレーション削除のみ可能で、回答投稿はできません。');
    }

    public function test_admin_can_delete_thread_with_replies(): void
    {
        $admin = User::factory()->admin()->create();
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->forThread($thread)->create();

        $this->actingAs($admin)->delete(route('admin.qa-board.destroy', $thread))
            ->assertRedirect(route('admin.qa-board.index'))
            ->assertSessionHas('success', '質問を削除しました。');

        $this->assertModelMissing($thread);
        $this->assertModelMissing($reply);
    }

    public function test_admin_can_delete_any_reply(): void
    {
        $admin = User::factory()->admin()->create();
        $reply = QaReply::factory()->create();

        $this->actingAs($admin)->delete(route('admin.qa-board.replies.destroy', [$reply->thread, $reply]))
            ->assertRedirect(route('admin.qa-board.show', $reply->thread))
            ->assertSessionHas('success', '回答を削除しました。');

        $this->assertModelMissing($reply);
    }

    public function test_admin_cannot_edit_or_resolve_via_public_routes(): void
    {
        $admin = User::factory()->admin()->create();
        $thread = QaThread::factory()->create(['title' => '元のタイトル']);

        $this->actingAs($admin)->patch(route('qa-board.update', $thread), ['title' => 'x', 'body' => 'x'])
            ->assertForbidden();
        $this->actingAs($admin)->post(route('qa-board.resolve', $thread))->assertForbidden();

        $this->assertSame('元のタイトル', $thread->fresh()->title);
    }

    public function test_student_and_coach_cannot_use_moderation(): void
    {
        $thread = QaThread::factory()->create();
        $reply = QaReply::factory()->forThread($thread)->create();

        foreach ([User::factory()->student()->inProgress()->create(), User::factory()->coach()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.qa-board.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.qa-board.show', $thread))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.qa-board.destroy', $thread))->assertForbidden();
            $this->actingAs($user)->delete(route('admin.qa-board.replies.destroy', [$thread, $reply]))->assertForbidden();
        }

        $this->assertModelExists($thread);
        $this->assertModelExists($reply);
    }
}
