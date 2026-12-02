<?php

declare(strict_types=1);

namespace App\UseCases\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use App\Notifications\QaReplyReceivedNotification;
use App\Services\NotificationDispatchService;

/**
 * 回答の投稿。ログイン中のユーザー(受講生・コーチ)を投稿者として記録する。
 * 投稿後、スレッドの投稿者に通知する(自分のスレッドに自分で回答したときは送らない)。
 */
final class StoreAction
{
    public function __construct(
        private readonly NotificationDispatchService $notificationDispatcher,
    ) {}

    /**
     * @param array{body: string} $validated QaReply/StoreRequest で検証済
     */
    public function __invoke(QaThread $thread, User $author, array $validated): QaReply
    {
        $reply = $thread->replies()->create([
            'user_id' => $author->id,
            'body' => $validated['body'],
        ]);

        $this->notificationDispatcher->send([$thread->user], new QaReplyReceivedNotification($reply), $author);

        return $reply;
    }
}
