<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 通知テストの共通処理(notifications テーブルへ直接 1 件入れる)。
 */
trait NotificationTestHelpers
{
    /**
     * @param array<string, mixed> $data
     */
    private function createNotification(
        User $user,
        array $data = [],
        ?Carbon $readAt = null,
        ?Carbon $createdAt = null,
    ): DatabaseNotification {
        $createdAt ??= now();

        return $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'App\\Notifications\\QaReplyReceivedNotification',
            'data' => array_merge([
                'notification_type' => 'qa_reply_received',
                'title' => '質問に回答がつきました',
                'message' => 'コーチ: 回答本文',
                'url' => '/qa-board/dummy',
            ], $data),
            'read_at' => $readAt,
            'created_at' => $createdAt,
            'updated_at' => $createdAt,
        ]);
    }
}
