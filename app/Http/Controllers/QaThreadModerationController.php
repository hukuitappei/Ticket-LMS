<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificationStatus;
use App\Http\Requests\QaThread\IndexRequest;
use App\Models\QaReply;
use App\Models\QaThread;
use App\UseCases\QaReply\DestroyAction as DestroyReplyAction;
use App\UseCases\QaThread\DestroyAction;
use App\UseCases\QaThread\IndexAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 質問掲示板のモデレーション(管理者)。公開停止中の資格も含む全スレッドの閲覧と、スレッド・回答の削除だけを行う。
 * 画面は受講生・コーチと同じ qa-thread/ の Blade を使い、Blade 側が admin.* ルートかどうかで表示を切り替える。
 */
class QaThreadModerationController extends Controller
{
    public function index(IndexRequest $request, IndexAction $action): View
    {
        $filters = $request->filters();

        return view('qa-thread.index', [
            ...$action($request->user(), $filters),
            'filters' => $filters,
            'publishedStatus' => CertificationStatus::Published,
        ]);
    }

    public function show(QaThread $thread): View
    {
        $this->authorize('view', $thread);

        return view('qa-thread.show', [
            'thread' => $thread->load(['user', 'certification', 'replies.user'])->loadCount('replies'),
        ]);
    }

    public function destroy(Request $request, QaThread $thread, DestroyAction $action): RedirectResponse
    {
        $this->authorize('delete', $thread);

        $action($thread, $request->user());

        return redirect()
            ->route('admin.qa-board.index')
            ->with('success', '質問を削除しました。');
    }

    public function destroyReply(QaThread $thread, QaReply $reply, DestroyReplyAction $action): RedirectResponse
    {
        $this->authorize('delete', $reply);

        $action($reply);

        return redirect()
            ->route('admin.qa-board.show', $thread)
            ->with('success', '回答を削除しました。');
    }
}
