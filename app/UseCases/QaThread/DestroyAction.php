<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\UserRole;
use App\Exceptions\QaBoard\QaThreadHasRepliesException;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドの物理削除。配下の回答は外部キーの cascade で一緒に消える。
 *
 * - 操作できるか(管理者 / 投稿者本人)は QaThreadPolicy::delete で判定済み
 * - 投稿者は、回答が 1 件でも付いていると削除できない(409)。管理者のモデレーション削除は回答があってもできる
 */
final class DestroyAction
{
    public function __invoke(QaThread $thread, User $actor): void
    {
        if ($actor->role !== UserRole::Admin && $thread->replies()->exists()) {
            throw new QaThreadHasRepliesException;
        }

        $thread->delete();
    }
}
