<?php

declare(strict_types=1);

namespace App\UseCases\QaThread;

use App\Enums\QaThreadStatus;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドの投稿。ログイン中の受講生を投稿者とし、未解決で作成する。
 */
final class StoreAction
{
    /**
     * @param array{certification_id: string, title: string, body: string} $validated QaThread/StoreRequest で検証済
     */
    public function __invoke(User $author, array $validated): QaThread
    {
        return QaThread::create([
            'certification_id' => $validated['certification_id'],
            'user_id' => $author->id,
            'title' => $validated['title'],
            'body' => $validated['body'],
            'status' => QaThreadStatus::Open,
        ]);
    }
}
