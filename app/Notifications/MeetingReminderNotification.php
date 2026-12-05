<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\MeetingReminderWindow;
use App\Enums\NotificationType;
use App\Models\Meeting;
use App\Models\User;

/**
 * 予約済みの面談が近づいたことを、面談の当事者(受講生・コーチ)に知らせる(前日 / 開始 1 時間前)。
 *
 * 本文には面談の相手の名前を入れるので、受講生宛てとコーチ宛てで別々に作る($counterpart は相手)。
 */
final class MeetingReminderNotification extends BusinessNotification
{
    public function __construct(
        public readonly Meeting $meeting,
        public readonly MeetingReminderWindow $window,
        public readonly User $counterpart,
    ) {
        $this->meeting->loadMissing('enrollment.certification');
    }

    public function notificationType(): NotificationType
    {
        return NotificationType::MeetingReminder;
    }

    public function title(): string
    {
        return match ($this->window) {
            MeetingReminderWindow::Eve => '明日は面談の予定があります',
            MeetingReminderWindow::OneHourBefore => 'まもなく面談が始まります',
        };
    }

    public function message(): string
    {
        return sprintf(
            '%s から %s さんとの面談があります(%s)。',
            $this->meeting->scheduled_at->format('Y/m/d H:i'),
            $this->counterpart->name,
            $this->meeting->enrollment->certification->name,
        );
    }

    public function url(): string
    {
        return route('meetings.show', $this->meeting->id, false);
    }
}
