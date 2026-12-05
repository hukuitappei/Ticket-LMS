<?php

declare(strict_types=1);

namespace App\Enums;

use Carbon\CarbonInterface;

/**
 * 面談リマインダーの配信タイミング(`notifications:send-meeting-reminders --window=` の値)。
 *
 * - Eve: 前日。毎日 1 回起動し、翌日(0:00〜23:59:59)に始まる予約済み面談に送る
 * - OneHourBefore: 開始 1 時間前。15 分間隔で起動し、今から 1 時間以内に始まる予約済み面談に送る
 *
 * 同じ面談・同じタイミングには 1 回だけ送る(meeting_reminders の記録で判定)。
 */
enum MeetingReminderWindow: string
{
    case Eve = 'eve';
    case OneHourBefore = 'one_hour_before';

    public function label(): string
    {
        return match ($this) {
            self::Eve => '前日',
            self::OneHourBefore => '1 時間前',
        };
    }

    /**
     * 送信対象とする面談の開始時刻の範囲(両端を含む)。
     *
     * @return array{0: CarbonInterface, 1: CarbonInterface}
     */
    public function targetRange(CarbonInterface $now): array
    {
        return match ($this) {
            self::Eve => [$now->copy()->addDay()->startOfDay(), $now->copy()->addDay()->endOfDay()],
            self::OneHourBefore => [$now->copy(), $now->copy()->addHour()],
        };
    }
}
