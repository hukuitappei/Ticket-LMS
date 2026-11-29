<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Avatar\StoreRequest;
use App\UseCases\Avatar\DestroyAction;
use App\UseCases\Avatar\StoreAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 設定画面のアイコン画像(`/settings/avatar`)。全ロール共通で、ログイン中の本人のアイコンを差し替え・削除する。
 */
class AvatarController extends Controller
{
    public function store(StoreRequest $request, StoreAction $action): RedirectResponse
    {
        $action($request->user(), $request->file('avatar'));

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を変更しました。');
    }

    public function destroy(Request $request, DestroyAction $action): RedirectResponse
    {
        $action($request->user());

        return redirect()
            ->route('settings.profile.edit')
            ->with('success', 'アイコン画像を削除しました。');
    }
}
