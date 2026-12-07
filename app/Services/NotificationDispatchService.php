<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use App\Notifications\BusinessNotification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/**
 * 業務イベントの通知を、受信対象のユーザーにだけ送る Service。
 *
 * 受信対象: 受講中(in_progress)の受講生・コーチ。次のユーザーには送らない。
 * - 管理者(本 MVP では管理者向けの通知は扱わない)
 * - 招待中・卒業・退会(卒業者も通知一覧は見られるが、新しい通知は届かない)
 * - 論理削除されたユーザー
 * - イベントを起こした本人(自分の操作を自分に知らせない)
 *
 * 実際の送信はキューの worker が行う(BusinessNotification が ShouldQueueAfterCommit)。トランザクションの中で呼んでも、
 * キューへの投入は commit 後になる(ロールバックされたのに通知だけ届く、を防ぐ)。
 */
final class NotificationDispatchService
{
    /**
     * @param iterable<int, User|null> $recipients
     */
    public function send(iterable $recipients, BusinessNotification $notification, ?User $actor = null): void
    {
        $targets = $this->filterRecipients($recipients, $actor);

        if ($targets->isEmpty()) {
            return;
        }

        Notification::send($targets, $notification);
    }

    /**
     * @param iterable<int, User|null> $recipients
     *
     * @return Collection<int, User>
     */
    public function filterRecipients(iterable $recipients, ?User $actor = null): Collection
    {
        return collect($recipients)
            ->filter(fn (?User $user): bool => $user !== null && $this->canReceive($user))
            ->reject(fn (User $user): bool => $actor !== null && $user->id === $actor->id)
            ->unique('id')
            ->values();
    }

    public function canReceive(User $user): bool
    {
        return in_array($user->role, [UserRole::Student, UserRole::Coach], true)
            && $user->status === UserStatus::InProgress
            && ! $user->trashed();
    }
}
