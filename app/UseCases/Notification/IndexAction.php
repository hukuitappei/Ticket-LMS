<?php

declare(strict_types=1);

namespace App\UseCases\Notification;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;

/**
 * 自分宛の通知一覧。
 *
 * - タブ「全件」/「未読のみ」で切り替える(不明な値は全件として扱う)
 * - 新着順(受信日時の新しい順)で 20 件ずつ
 * - ヘッダの未読件数はタブに関係なく、自分宛の未読すべてを数える
 */
final class IndexAction
{
    public const TAB_ALL = 'all';

    public const TAB_UNREAD = 'unread';

    private const PER_PAGE = 20;

    /**
     * @return array{notifications: LengthAwarePaginator<int, DatabaseNotification>, unreadCount: int, tab: string}
     */
    public function __invoke(User $user, ?string $tab): array
    {
        $tab = $tab === self::TAB_UNREAD ? self::TAB_UNREAD : self::TAB_ALL;

        $query = $tab === self::TAB_UNREAD
            ? $user->unreadNotifications()
            : $user->notifications();

        $notifications = $query
            ->reorder()
            ->latest()
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        return [
            'notifications' => $notifications,
            'unreadCount' => $user->unreadNotifications()->count(),
            'tab' => $tab,
        ];
    }
}
