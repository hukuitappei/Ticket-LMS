<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Models\GoogleCalendarCredential;
use App\Services\Contracts\GoogleCalendarClientContract;
use Carbon\Carbon;
use Google\Client;
use Google\Service\Calendar;
use Google\Service\Calendar\Event;
use Google\Service\Calendar\FreeBusyRequest;
use Google\Service\Calendar\FreeBusyRequestItem;
use Google\Service\Exception as GoogleServiceException;
use Throwable;

/**
 * google/apiclient で Google カレンダー API を呼ぶ GoogleCalendarClientContract の正規実装。
 *
 * - 認可は offline + prompt=consent で、毎回 refresh_token を受け取る（連携し直したときも継続して使えるように）
 * - 呼ぶ前に access_token の期限を確かめ、切れていれば refresh_token で取り直して連携情報を上書きする
 * - 失敗（通信エラー・API のエラー応答・トークンの取り直し失敗）はすべて GoogleCalendarException に包む
 */
final class GoogleApiCalendarClient implements GoogleCalendarClientContract
{
    /** 予定の作成・削除（calendar.events）と、空き時間の取得・プライマリカレンダーの ID の取得（calendar.readonly） */
    private const SCOPES = [
        Calendar::CALENDAR_EVENTS,
        Calendar::CALENDAR_READONLY,
    ];

    private const PRIMARY = 'primary';

    public function authorizationUrl(string $state): string
    {
        $client = $this->baseClient();
        $client->setState($state);

        return $client->createAuthUrl();
    }

    public function exchangeCode(string $code): array
    {
        $client = $this->baseClient();

        try {
            $token = $client->fetchAccessTokenWithAuthCode($code);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('認可コードをトークンに交換できませんでした。', 0, $e);
        }

        if (isset($token['error']) || empty($token['access_token']) || empty($token['refresh_token'])) {
            throw new GoogleCalendarException('認可コードをトークンに交換できませんでした: '.($token['error'] ?? 'refresh_token がありません'));
        }

        try {
            $calendarId = (new Calendar($client))->calendars->get(self::PRIMARY)->getId();
        } catch (Throwable $e) {
            throw new GoogleCalendarException('プライマリカレンダーを取得できませんでした。', 0, $e);
        }

        return [
            'access_token' => $token['access_token'],
            'refresh_token' => $token['refresh_token'],
            'expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            'calendar_id' => $calendarId,
        ];
    }

    public function busyPeriods(GoogleCalendarCredential $credential, Carbon $from, Carbon $to): array
    {
        $calendar = new Calendar($this->authorizedClient($credential));

        $request = new FreeBusyRequest;
        $request->setTimeMin($from->toRfc3339String());
        $request->setTimeMax($to->toRfc3339String());
        $request->setTimeZone(config('app.timezone'));
        $request->setItems([new FreeBusyRequestItem(['id' => self::PRIMARY])]);

        try {
            $response = $calendar->freebusy->query($request);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('空き時間を取得できませんでした。', 0, $e);
        }

        $primary = $response->getCalendars()[self::PRIMARY] ?? null;
        if ($primary === null || ! empty($primary->getErrors())) {
            throw new GoogleCalendarException('空き時間を取得できませんでした: カレンダーのエラー応答');
        }

        $periods = [];
        foreach ($primary->getBusy() as $busy) {
            $periods[] = [
                'start' => Carbon::parse($busy->getStart())->setTimezone(config('app.timezone')),
                'end' => Carbon::parse($busy->getEnd())->setTimezone(config('app.timezone')),
            ];
        }

        return $periods;
    }

    public function createEvent(GoogleCalendarCredential $credential, array $event): string
    {
        $calendar = new Calendar($this->authorizedClient($credential));

        $googleEvent = new Event([
            'summary' => $event['summary'],
            'description' => $event['description'],
            'location' => $event['location'],
            'start' => ['dateTime' => $event['start']->toRfc3339String(), 'timeZone' => config('app.timezone')],
            'end' => ['dateTime' => $event['end']->toRfc3339String(), 'timeZone' => config('app.timezone')],
        ]);

        try {
            return $calendar->events->insert(self::PRIMARY, $googleEvent)->getId();
        } catch (Throwable $e) {
            throw new GoogleCalendarException('予定を作成できませんでした。', 0, $e);
        }
    }

    public function deleteEvent(GoogleCalendarCredential $credential, string $eventId): void
    {
        $calendar = new Calendar($this->authorizedClient($credential));

        try {
            $calendar->events->delete(self::PRIMARY, $eventId);
        } catch (GoogleServiceException $e) {
            // コーチが Google 側で先に消していた予定（404 / 410）は、削除できた扱いにする
            if (in_array($e->getCode(), [404, 410], true)) {
                return;
            }
            throw new GoogleCalendarException('予定を削除できませんでした。', 0, $e);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('予定を削除できませんでした。', 0, $e);
        }
    }

    public function revoke(GoogleCalendarCredential $credential): void
    {
        try {
            $revoked = $this->baseClient()->revokeToken($credential->refresh_token);
        } catch (Throwable $e) {
            throw new GoogleCalendarException('Google 側の許可を取り消せませんでした。', 0, $e);
        }

        if ($revoked !== true) {
            throw new GoogleCalendarException('Google 側の許可を取り消せませんでした。');
        }
    }

    /**
     * client_id / client_secret / redirect_uri / scope を設定した Client を返す。
     */
    private function baseClient(): Client
    {
        $client = new Client;
        $client->setClientId((string) config('services.google.client_id'));
        $client->setClientSecret((string) config('services.google.client_secret'));
        $client->setRedirectUri((string) config('services.google.redirect_uri'));
        $client->setScopes(self::SCOPES);
        $client->setAccessType('offline');
        $client->setPrompt('consent');
        $client->setIncludeGrantedScopes(true);

        return $client;
    }

    /**
     * 連携情報のトークンを設定した Client を返す。期限が切れていれば取り直して連携情報を上書きする。
     *
     * @throws GoogleCalendarException
     */
    private function authorizedClient(GoogleCalendarCredential $credential): Client
    {
        $client = $this->baseClient();

        if ($credential->isAccessTokenExpired()) {
            try {
                $token = $client->fetchAccessTokenWithRefreshToken($credential->refresh_token);
            } catch (Throwable $e) {
                throw new GoogleCalendarException('アクセストークンを取り直せませんでした。', 0, $e);
            }

            if (isset($token['error']) || empty($token['access_token'])) {
                throw new GoogleCalendarException('アクセストークンを取り直せませんでした: '.($token['error'] ?? 'access_token がありません'));
            }

            $credential->update([
                'access_token' => $token['access_token'],
                // Google が新しい refresh_token を返したときだけ入れ替える
                'refresh_token' => $token['refresh_token'] ?? $credential->refresh_token,
                'expires_at' => now()->addSeconds((int) ($token['expires_in'] ?? 3600)),
            ]);
        }

        $client->setAccessToken([
            'access_token' => $credential->access_token,
            'refresh_token' => $credential->refresh_token,
            'expires_in' => max(0, (int) now()->diffInSeconds($credential->expires_at, false)),
            'created' => now()->timestamp,
        ]);

        return $client;
    }
}
