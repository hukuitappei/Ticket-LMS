<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 回答の投稿。ログイン中のユーザー(受講生・コーチ)を投稿者として記録する。
 */
final class StoreAction
{
    /**
     * @param array{body: string} $validated QaReply/StoreRequest で検証済
     */
    public function __invoke(QaThread $thread, User $author, array $validated): QaReply
    {
        return $thread->replies()->create([
            'user_id' => $author->id,
            'body' => $validated['body'],
        ]);
    }
}
