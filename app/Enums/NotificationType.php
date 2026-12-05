<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 通知の種別。値は通知の data.notification_type に入り、通知一覧の Blade がアイコンの出し分けに使う
 * (resources/views/notifications/_partials/notification-row.blade.php)。
 */
enum NotificationType: string
{
    case ChatMessageReceived = 'chat_message_received';
    case QaReplyReceived = 'qa_reply_received';
    case MeetingReserved = 'meeting_reserved';
    case MeetingCanceled = 'meeting_canceled';
    case MeetingReminder = 'meeting_reminder';
    case AdminAnnouncement = 'admin_announcement';

    public function label(): string
    {
        return match ($this) {
            self::ChatMessageReceived => 'chat の新着メッセージ',
            self::QaReplyReceived => '質問への回答',
            self::MeetingReserved => '面談の予約',
            self::MeetingCanceled => '面談のキャンセル',
            self::MeetingReminder => '面談のリマインダー',
            self::AdminAnnouncement => '運営からのお知らせ',
        };
    }
}
