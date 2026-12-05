<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class IndexTest extends TestCase
{
    use QaBoardTestHelpers;
    use RefreshDatabase;

    public function test_student_sees_threads_of_all_published_certifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $published = Certification::factory()->published()->create();
        $draft = Certification::factory()->draft()->create();
        $archived = Certification::factory()->archived()->create();

        QaThread::factory()->forCertification($published)->create(['title' => '公開中の質問']);
        QaThread::factory()->forCertification($draft)->create(['title' => '下書きの質問']);
        QaThread::factory()->forCertification($archived)->create(['title' => 'アーカイブの質問']);

        $response = $this->actingAs($student)->get(route('qa-board.index'));

        $response->assertOk();
        $response->assertViewIs('qa-thread.index');
        $response->assertSee('公開中の質問');
        $response->assertDontSee('下書きの質問');
        $response->assertDontSee('アーカイブの質問');
        $response->assertSee('質問を投稿');
    }

    public function test_coach_sees_only_assigned_published_certifications(): void
    {
        $coach = User::factory()->coach()->create();
        $assigned = Certification::factory()->published()->create();
        $other = Certification::factory()->published()->create();
        $assignedDraft = Certification::factory()->draft()->create();
        $this->assignCoach($assigned, $coach);
        $this->assignCoach($assignedDraft, $coach);

        QaThread::factory()->forCertification($assigned)->create(['title' => '担当資格の質問']);
        QaThread::factory()->forCertification($other)->create(['title' => '担当外の質問']);
        QaThread::factory()->forCertification($assignedDraft)->create(['title' => '担当だが下書きの質問']);

        $response = $this->actingAs($coach)->get(route('qa-board.index'));

        $response->assertOk();
        $response->assertSee('担当資格の質問');
        $response->assertDontSee('担当外の質問');
        $response->assertDontSee('担当だが下書きの質問');
        // コーチは投稿できない
        $response->assertDontSee(route('qa-board.create'));
        $response->assertViewHas('certifications', fn ($certs) => $certs->pluck('id')->all() === [$assigned->id]);
    }

    public function test_threads_are_ordered_newest_first_and_paginated_by_20(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();

        for ($i = 1; $i <= 21; $i++) {
            QaThread::factory()->forCertification($certification)->create([
                'title' => sprintf('質問%02d', $i),
                'created_at' => now()->subDays(30 - $i),
            ]);
        }

        $response = $this->actingAs($student)->get(route('qa-board.index'));
        $response->assertViewHas('threads', function ($threads) {
            return $threads->total() === 21
                && $threads->count() === 20
                && $threads->first()->title === '質問21'
                && $threads->last()->title === '質問02';
        });

        $this->actingAs($student)->get(route('qa-board.index', ['page' => 2]))
            ->assertViewHas('threads', fn ($threads) => $threads->first()->title === '質問01');
    }

    public function test_filter_by_status(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        QaThread::factory()->forCertification($certification)->create(['title' => '未解決の質問']);
        QaThread::factory()->forCertification($certification)->resolved()->create(['title' => '解決済の質問']);

        $this->actingAs($student)->get(route('qa-board.index', ['status' => 'unresolved']))
            ->assertSee('未解決の質問')
            ->assertDontSee('解決済の質問');

        $this->actingAs($student)->get(route('qa-board.index', ['status' => 'resolved']))
            ->assertSee('解決済の質問')
            ->assertDontSee('未解決の質問');
    }

    public function test_filter_by_certification(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $a = Certification::factory()->published()->create();
        $b = Certification::factory()->published()->create();
        QaThread::factory()->forCertification($a)->create(['title' => '資格Aの質問']);
        QaThread::factory()->forCertification($b)->create(['title' => '資格Bの質問']);

        $this->actingAs($student)->get(route('qa-board.index', ['certification_id' => $a->id]))
            ->assertSee('資格Aの質問')
            ->assertDontSee('資格Bの質問');
    }

    public function test_filter_by_keyword_matches_title_or_body(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        QaThread::factory()->forCertification($certification)->create(['title' => '二分探索木について', 'body' => '本文']);
        QaThread::factory()->forCertification($certification)->create(['title' => '別の質問', 'body' => '二分探索木の計算量']);
        QaThread::factory()->forCertification($certification)->create(['title' => '関係ない質問', 'body' => 'ネットワーク']);

        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '二分探索木']))
            ->assertViewHas('threads', fn ($threads) => $threads->total() === 2)
            ->assertDontSee('関係ない質問');
    }

    public function test_filter_by_keyword_also_matches_reply_body(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        $hit = QaThread::factory()->forCertification($certification)->create(['title' => '回答にだけ出てくる', 'body' => '本文']);
        QaReply::factory()->forThread($hit)->create(['body' => '具体的な数字を入れて手で計算してみましょう。']);
        $miss = QaThread::factory()->forCertification($certification)->create(['title' => '関係ない質問', 'body' => '本文']);
        QaReply::factory()->forThread($miss)->create(['body' => '別の回答']);

        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '手で計算']))
            ->assertViewHas('threads', fn ($threads) => $threads->total() === 1)
            ->assertSee('回答にだけ出てくる')
            ->assertDontSee('関係ない質問');
    }

    public function test_keyword_wildcards_are_treated_as_plain_text(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        QaThread::factory()->forCertification($certification)->create(['title' => '100%理解したい', 'body' => 'x']);
        QaThread::factory()->forCertification($certification)->create(['title' => '普通の質問', 'body' => 'y']);

        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => '%']))
            ->assertViewHas('threads', fn ($threads) => $threads->total() === 1);
    }

    public function test_invalid_filters_are_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('qa-board.index', ['status' => 'unknown']))
            ->assertSessionHasErrors('status');
        $this->actingAs($student)->get(route('qa-board.index', ['keyword' => str_repeat('あ', 101)]))
            ->assertSessionHasErrors('keyword');
    }

    public function test_reply_count_badges_are_shown(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        QaThread::factory()->forCertification($certification)->create(['title' => '回答なし']);
        $answered = QaThread::factory()->forCertification($certification)->create(['title' => '回答あり']);
        QaReply::factory()->count(2)->forThread($answered)->create();

        $this->actingAs($student)->get(route('qa-board.index'))
            ->assertSee('未回答')
            ->assertSee('対応中')
            ->assertViewHas('threads', fn ($threads) => $threads->firstWhere('id', $answered->id)->replies_count === 2);
    }

    public function test_query_count_does_not_grow_with_thread_count(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $certification = Certification::factory()->published()->create();
        QaReply::factory()->forThread(QaThread::factory()->forCertification($certification)->create())->create();

        // 1 回目のリクエストだけで走る処理の影響を除くため、先に 1 回開いておく
        $this->actingAs($student)->get(route('qa-board.index'))->assertOk();
        $few = $this->countQueries(fn () => $this->actingAs($student)->get(route('qa-board.index'))->assertOk());

        QaThread::factory()->count(10)->forCertification($certification)->create()
            ->each(fn (QaThread $thread) => QaReply::factory()->forThread($thread)->create());

        $many = $this->countQueries(fn () => $this->actingAs($student)->get(route('qa-board.index'))->assertOk());

        // N+1 ならスレッド 10 件分(投稿者・資格・回答数で 10〜30 本)増える。既存の件数テストと同じく少しだけ余裕を持たせる
        $this->assertLessThanOrEqual(
            $few + 2,
            $many,
            "質問掲示板一覧で N+1 が起きている (基準 {$few} → 増加後 {$many})。投稿者・資格の Eager Loading と回答数の withCount を確認",
        );
    }

    public function test_graduated_student_and_admin_cannot_access(): void
    {
        $this->actingAs(User::factory()->student()->graduated()->create())
            ->get(route('qa-board.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('qa-board.index'))->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('qa-board.index'))->assertRedirect(route('login'));
    }

    private function countQueries(callable $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $callback();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }
}
