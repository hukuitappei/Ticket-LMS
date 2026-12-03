<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;

/**
 * アプリ内通知の認可ルール。
 *
 * - view(通知詳細ページ): 通知の宛先本人だけ。他人宛の通知は開けない(403)
 * - update(既読化): 通知の宛先本人だけ。他人宛の通知は既読化できない(403)
 */
class NotificationPolicy
{
    public function view(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    public function update(User $user, DatabaseNotification $notification): bool
    {
        return $this->isOwner($user, $notification);
    }

    private function isOwner(User $user, DatabaseNotification $notification): bool
    {
        return $notification->notifiable_type === $user->getMorphClass()
            && $notification->notifiable_id === $user->id;
    }
}
