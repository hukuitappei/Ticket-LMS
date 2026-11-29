<?php

declare(strict_types=1);

namespace App\UseCases\Avatar;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * アイコン画像を差し替える。
 *
 * public disk の `avatars/{ulid}.{ext}` に保存し、users.avatar_url には画面の <img src> にそのまま使える URL を入れる
 * (全画面の <x-avatar :src="$user->avatar_url"> が URL として扱っているため)。
 * 新しい画像の保存と URL の更新が済んでから、古い画像ファイルを削除する(ファイルが溜まり続けないように)。
 */
final class StoreAction
{
    public function __construct(private readonly DestroyAction $destroyAction) {}

    public function __invoke(User $user, UploadedFile $file): User
    {
        $disk = Storage::disk('public');
        $oldUrl = $user->avatar_url;

        // extension() はファイルの中身から判定した拡張子(クライアントが付けたファイル名は信用しない)
        $path = $disk->putFileAs('avatars', $file, Str::ulid().'.'.$file->extension());

        $user->update(['avatar_url' => $disk->url($path)]);

        $this->destroyAction->deleteFile($oldUrl);

        return $user;
    }
}
