<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\UseCases\Notification\IndexAction;
use App\UseCases\Notification\MarkAllAsReadAction;
use App\UseCases\Notification\MarkAsReadAction;
use App\UseCases\Notification\ShowAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\View\View;

/**
 * 通知一覧と既読化(受講生・コーチ。ログインしていれば誰でも開けるが、扱えるのは自分宛の通知だけ)。
 */
class NotificationController extends Controller
{
    public function index(Request $request, IndexAction $action): View
    {
        return view('notifications.index', $action($request->user(), $request->query('tab')));
    }

    /**
     * 通知詳細ページ(遷移先の業務画面を持たない、運営からのお知らせ等の全文を読む)。開いたら既読にする。
     */
    public function show(DatabaseNotification $notification, ShowAction $action): View
    {
        $this->authorize('view', $notification);

        return view('notifications.show', [
            'notification' => $action($notification),
        ]);
    }

    /**
     * 行クリック: 既読にして、関連する業務画面へ移動する。
     */
    public function markAsRead(DatabaseNotification $notification, MarkAsReadAction $action): RedirectResponse
    {
        $this->authorize('update', $notification);

        $url = $action($notification);

        return $url !== null
            ? redirect()->to($url)
            : redirect()->route('notifications.index');
    }

    public function markAllAsRead(Request $request, MarkAllAsReadAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('notifications.index')
            ->with('success', 'すべての通知を既読にしました。');
    }
}
