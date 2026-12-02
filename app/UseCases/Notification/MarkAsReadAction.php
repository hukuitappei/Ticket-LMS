<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use Illuminate\Notifications\DatabaseNotification;

/**
 * 通知 1 件を既読にし、移動先(関連する業務画面)のパスを返す。
 *
 * - 既読の通知をもう一度クリックしても既読日時は更新しない(最初に読んだ日時を残す)
 * - 移動先は通知の data.url(アプリ内の相対パス)。無い・不正な値のときは null を返し、呼び出し側で一覧に戻す
 *   (`//example.com` のような外部へのリダイレクトにならないよう、「/ で始まり // で始まらない」ものだけ許可する)
 */
final class MarkAsReadAction
{
    public function __invoke(DatabaseNotification $notification): ?string
    {
        if ($notification->read_at === null) {
            $notification->markAsRead();
        }

        $url = $notification->data['url'] ?? null;

        if (! is_string($url) || ! str_starts_with($url, '/') || str_starts_with($url, '//')) {
            return null;
        }

        return $url;
    }
}
