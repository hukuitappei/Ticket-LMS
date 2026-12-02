<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;

/**
 * 自分宛の未読通知をまとめて既読にする。既読にした件数を返す。
 * 1 回の UPDATE で済ませる(未読が大量にあっても 1 件ずつ更新しない)。
 */
final class MarkAllAsReadAction
{
    public function __invoke(User $user): int
    {
        return $user->unreadNotifications()->reorder()->update(['read_at' => now()]);
    }
}
