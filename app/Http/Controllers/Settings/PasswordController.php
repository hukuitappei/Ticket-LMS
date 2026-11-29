<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Actions\Fortify\UpdateUserPassword;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * 設定画面のパスワード変更(`/settings/password`)。全ロール共通で、ログイン中の本人のパスワードを変更する。
 *
 * 入力チェック(現在のパスワードの確認 / 8 文字以上 / 確認用と一致)と保存は、
 * 既存の Fortify Action `UpdateUserPassword` に任せる(config/fortify.php のコメントどおり)。
 * 入力に不備があると updatePassword エラーバッグ付きで元の画面(パスワードタブ)へ戻る。
 */
class PasswordController extends Controller
{
    public function update(Request $request, UpdateUserPassword $updater): RedirectResponse
    {
        $updater->update(
            $request->user(),
            $request->only(['current_password', 'password', 'password_confirmation']),
        );

        return redirect()
            ->route('settings.profile.edit', ['tab' => 'password'])
            ->with('success', 'パスワードを変更しました。');
    }
}
