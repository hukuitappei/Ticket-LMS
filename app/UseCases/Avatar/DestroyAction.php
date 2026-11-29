<?php

declare(strict_types=1);

namespace App\UseCases\Avatar;

use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * アイコン画像を削除し、未設定(氏名のイニシャル表示)に戻す。
 *
 * 画像ファイルの削除は、このアプリの public disk に保存したもの(URL が disk の URL で始まるもの)だけに限る。
 * 外部の URL が入っている場合は、URL をクリアするだけでファイルには触らない。
 */
final class DestroyAction
{
    public function __invoke(User $user): User
    {
        $oldUrl = $user->avatar_url;

        $user->update(['avatar_url' => null]);

        $this->deleteFile($oldUrl);

        return $user;
    }

    /**
     * public disk に保存したアイコン画像のファイルを削除する。差し替え(StoreAction)でも使う。
     */
    public function deleteFile(?string $url): void
    {
        if ($url === null) {
            return;
        }

        $disk = Storage::disk('public');
        // url('') は disk の URL の先頭部分(例: http://localhost:8000/storage/)
        $prefix = $disk->url('');

        if (str_starts_with($url, $prefix)) {
            $disk->delete(substr($url, strlen($prefix)));
        }
    }
}
