<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Models\QaThread;

/**
 * 質問スレッドの編集。タイトルと本文だけを更新する(資格・解決状態は変えない)。
 */
final class UpdateAction
{
    /**
     * @param array{title: string, body: string} $validated QaThread/UpdateRequest で検証済
     */
    public function __invoke(QaThread $thread, array $validated): QaThread
    {
        $thread->update([
            'title' => $validated['title'],
            'body' => $validated['body'],
        ]);

        return $thread;
    }
}
