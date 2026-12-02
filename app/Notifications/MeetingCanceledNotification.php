<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Meeting;
use App\Models\User;

/**
 * 面談がキャンセルされたことを、キャンセルしていない側の当事者に知らせる。
 */
final class MeetingCanceledNotification extends BusinessNotification
{
    public function __construct(
        public readonly Meeting $meeting,
        public readonly User $canceledBy,
    ) {}

    public function notificationType(): NotificationType
    {
        return NotificationType::MeetingCanceled;
    }

    public function title(): string
    {
        return '面談がキャンセルされました';
    }

    public function message(): string
    {
        return sprintf(
            '%s さんが %s の面談をキャンセルしました。',
            $this->canceledBy->name,
            $this->meeting->scheduled_at->format('Y/m/d H:i'),
        );
    }

    public function url(): string
    {
        return route('meetings.show', $this->meeting->id, false);
    }
}
