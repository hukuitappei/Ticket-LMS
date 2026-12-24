<?php

declare(strict_types=1);

namespace App\Services\Contracts;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Models\GoogleCalendarCredential;
use Carbon\Carbon;

/**
 * Google カレンダー API とのやり取りの契約。
 *
 * 正規実装は GoogleApiCalendarClient（google/apiclient）。テストではこの契約を差し替えて、
 * Google へ実際に通信せずに確かめる。失敗はすべて GoogleCalendarException で返す。
 * 対象のカレンダーはプライマリカレンダー固定（連携カレンダーの選択はスコープ外）。
 */
interface GoogleCalendarClientContract
{
    /**
     * 同意画面（Google の認可画面）の URL を返す。state は戻ってきたときの照合に使う。
     */
    public function authorizationUrl(string $state): string;

    /**
     * 認可コードをトークンに交換し、プライマリカレンダーの ID と一緒に返す。
     *
     * @return array{access_token: string, refresh_token: string, expires_at: Carbon, calendar_id: string}
     *
     * @throws GoogleCalendarException
     */
    public function exchangeCode(string $code): array;

    /**
     * 指定期間に予定が入っている時間帯（busy）を返す。
     *
     * @return list<array{start: Carbon, end: Carbon}>
     *
     * @throws GoogleCalendarException
     */
    public function busyPeriods(GoogleCalendarCredential $credential, Carbon $from, Carbon $to): array;

    /**
     * 予定を作成し、予定 ID を返す。
     *
     * @param array{summary: string, description: string, location: string|null, start: Carbon, end: Carbon} $event
     *
     * @throws GoogleCalendarException
     */
    public function createEvent(GoogleCalendarCredential $credential, array $event): string;

    /**
     * 予定を削除する。すでに削除されている予定は成功として扱う。
     *
     * @throws GoogleCalendarException
     */
    public function deleteEvent(GoogleCalendarCredential $credential, string $eventId): void;

    /**
     * Google 側で LMS への許可を取り消す。
     *
     * @throws GoogleCalendarException
     */
    public function revoke(GoogleCalendarCredential $credential): void;
}
