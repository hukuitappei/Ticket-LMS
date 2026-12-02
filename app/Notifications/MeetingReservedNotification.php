<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Meeting;

/**
 * 受講生が面談を予約したことを、割り当てられたコーチに知らせる。
 */
final class MeetingReservedNotification extends BusinessNotification
{
    public function __construct(public readonly Meeting $meeting)
    {
        $this->meeting->loadMissing(['student', 'enrollment.certification']);
    }

    public function notificationType(): NotificationType
    {
        return NotificationType::MeetingReserved;
    }

    public function title(): string
    {
        return '面談の予約が入りました';
    }

    public function message(): string
    {
        return sprintf(
            '%s さんが %s に面談を予約しました(%s)。',
            $this->meeting->student->name,
            $this->meeting->scheduled_at->format('Y/m/d H:i'),
            $this->meeting->enrollment->certification->name,
        );
    }

    public function url(): string
    {
        return route('meetings.show', $this->meeting->id, false);
    }
}
