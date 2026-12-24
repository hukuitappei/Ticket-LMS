<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarClientContract;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * 面談機能と Google カレンダー連携をつなぐ Service。
 *
 * 連携していないコーチには何もしない。Google との通信に失敗したときは例外を外に出さず、ログに残して
 * 「連携していないときと同じ動き」に切り替える（空き枠は LMS の予約だけで判定 / 予約・キャンセルはそのまま成立）。
 */
final class GoogleCalendarService
{
    public function __construct(
        private readonly GoogleCalendarClientContract $client,
    ) {}

    /**
     * 連携済のコーチごとに、指定期間に Google カレンダーで予定が入っている時間帯を返す。
     * 未連携のコーチと、取得に失敗したコーチは含めない（＝ Google の予定では空き枠を減らさない）。
     *
     * @param Collection<int, User> $coaches googleCredential を読み込み済のコーチ
     *
     * @return array<string, list<array{start: Carbon, end: Carbon}>> coach_id => busy の時間帯
     */
    public function busyPeriodsByCoach(Collection $coaches, Carbon $from, Carbon $to): array
    {
        $result = [];

        foreach ($coaches as $coach) {
            $credential = $coach->googleCredential;
            if ($credential === null) {
                continue;
            }

            try {
                $result[$coach->id] = $this->client->busyPeriods($credential, $from, $to);
            } catch (GoogleCalendarException $e) {
                Log::warning('Google カレンダーの空き時間を取得できなかったため、LMS の予約だけで空き枠を判定します。', [
                    'coach_id' => $coach->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    /**
     * [start, end) の枠が、busy の時間帯のどれかと重なっているか。
     *
     * @param list<array{start: Carbon, end: Carbon}> $periods
     */
    public function overlaps(array $periods, Carbon $start, Carbon $end): bool
    {
        foreach ($periods as $period) {
            if ($period['start']->lessThan($end) && $period['end']->greaterThan($start)) {
                return true;
            }
        }

        return false;
    }

    /**
     * 成立した面談を、担当コーチの Google カレンダーに予定として登録し、予定 ID を面談に保存する。
     * 未連携のコーチなら何もしない。登録に失敗しても予約は成立したまま（予定 ID は null のまま）。
     */
    public function registerMeeting(Meeting $meeting): void
    {
        $meeting->loadMissing(['coach.googleCredential', 'student']);
        $credential = $meeting->coach->googleCredential;
        if ($credential === null) {
            return;
        }

        $description = '相談内容: '.$meeting->topic;
        if ($meeting->meeting_url_snapshot !== null) {
            $description .= "\n面談 URL: ".$meeting->meeting_url_snapshot;
        }

        try {
            $eventId = $this->client->createEvent($credential, [
                'summary' => '【Certify LMS】'.$meeting->student->name.' さんとの面談',
                'description' => $description,
                'location' => $meeting->meeting_url_snapshot,
                'start' => $meeting->scheduled_at->copy(),
                'end' => $meeting->scheduled_at->copy()->addHour(),
            ]);
        } catch (GoogleCalendarException $e) {
            Log::warning('Google カレンダーに面談の予定を登録できませんでした（予約は成立しています）。', [
                'meeting_id' => $meeting->id,
                'coach_id' => $meeting->coach_id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $meeting->update(['google_event_id' => $eventId]);
    }

    /**
     * キャンセルされた面談の予定を、担当コーチの Google カレンダーから削除する。
     * 予定を登録していない面談・連携を解除したコーチなら何もしない。削除に失敗してもキャンセルは成立したまま。
     */
    public function removeMeeting(Meeting $meeting): void
    {
        if ($meeting->google_event_id === null) {
            return;
        }

        $meeting->loadMissing('coach.googleCredential');
        $credential = $meeting->coach->googleCredential;
        if ($credential === null) {
            return;
        }

        try {
            $this->client->deleteEvent($credential, $meeting->google_event_id);
        } catch (GoogleCalendarException $e) {
            Log::warning('Google カレンダーから面談の予定を削除できませんでした（キャンセルは成立しています）。', [
                'meeting_id' => $meeting->id,
                'coach_id' => $meeting->coach_id,
                'error' => $e->getMessage(),
            ]);

            return;
        }

        $meeting->update(['google_event_id' => null]);
    }
}
