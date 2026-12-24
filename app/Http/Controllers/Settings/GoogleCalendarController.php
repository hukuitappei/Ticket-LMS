<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Http\Controllers\Controller;
use App\UseCases\GoogleCalendar\CallbackAction;
use App\UseCases\GoogleCalendar\DisconnectAction;
use App\UseCases\GoogleCalendar\RedirectAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * コーチの Google カレンダー連携（面談設定タブから使う）。
 *
 * `redirect` が Google の同意画面へ送り、`callback` が戻ってきたときに連携を保存し、`destroy` が連携を解除する。
 * `role:coach` middleware で他ロールは 403。常にログイン中の本人の連携だけを扱う（URL にユーザー ID を含めない）。
 */
class GoogleCalendarController extends Controller
{
    public function redirect(Request $request, RedirectAction $action): RedirectResponse
    {
        $url = $action($request->session(), $request->query('redirect_path'));

        return redirect()->away($url);
    }

    public function callback(Request $request, CallbackAction $action): RedirectResponse
    {
        // 同意画面で「キャンセル」した場合などは error が付いて戻ってくる
        if ($request->query('error') !== null) {
            return redirect($action->abandon($request->session()))
                ->with('info', 'Googleカレンダーとの連携を中止しました。');
        }

        try {
            $redirectPath = $action(
                $request->user(),
                $request->session(),
                $request->query('state'),
                $request->query('code'),
            );
        } catch (GoogleCalendarException $e) {
            Log::warning('Googleカレンダーとの連携に失敗しました。', [
                'coach_id' => $request->user()->id,
                'error' => $e->getMessage(),
            ]);

            return redirect()
                ->route('settings.availability.index')
                ->with('error', 'Googleカレンダーとの連携に失敗しました。時間をおいて再度お試しください。');
        }

        return redirect($redirectPath)->with('success', 'Googleカレンダーと連携しました。');
    }

    public function destroy(Request $request, DisconnectAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('settings.availability.index')
            ->with('success', 'Googleカレンダーとの連携を解除しました。');
    }
}
