<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;

/**
 * 回答の編集。本文だけを更新する。
 */
final class UpdateAction
{
    /**
     * @param array{body: string} $validated QaReply/UpdateRequest で検証済
     */
    public function __invoke(QaReply $reply, array $validated): QaReply
    {
        $reply->update(['body' => $validated['body']]);

        return $reply;
    }
}
