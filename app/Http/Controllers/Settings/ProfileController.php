<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateRequest;
use App\UseCases\Profile\UpdateAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * 設定画面(`/settings/profile`)。全ロール共通で、ログイン中の本人のプロフィールを表示・更新する。
 *
 * 更新対象は常に `$request->user()` なので、他のユーザーの情報は更新できない(URL にユーザー ID を持たない)。
 * タブ(プロフィール / パスワード)の切替は Blade 側が `?tab=` で行う。
 */
class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        return view('settings.profile', [
            'user' => $request->user(),
        ]);
    }

    public function update(UpdateRequest $request, UpdateAction $action): RedirectResponse
    {
        $action($request->user(), $request->validated());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'プロフィールを更新しました。');
    }
}
