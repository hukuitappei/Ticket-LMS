<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問スレッドの物理削除。配下の回答は外部キーの cascade で一緒に消える。
 * 削除できる条件(投稿者は回答なしのときだけ / 管理者はいつでも)は QaThreadPolicy::delete で判定済み。
 */
final class DestroyAction
{
    public function __invoke(QaThread $thread): void
    {
        $thread->delete();
    }
}
