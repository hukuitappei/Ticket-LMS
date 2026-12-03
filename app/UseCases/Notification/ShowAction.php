<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知詳細ページ(運営からのお知らせ等の全文)を開いたときの処理。
 *
 * メールのリンクから直接開いた場合も読んだことになるよう、未読なら既読にする
 * (既読の通知は最初の既読日時を残す。MarkAsReadAction と同じ扱い)。
 */
final class ShowAction
{
    public function __invoke(DatabaseNotification $notification): DatabaseNotification
    {
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        return $notification;
    }
}
