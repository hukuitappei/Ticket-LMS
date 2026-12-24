<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Exceptions\GoogleCalendar\GoogleCalendarStateMismatchException;
use App\Models\GoogleCalendarCredential;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarClientContract;
use Illuminate\Contracts\Session\Session;

/**
 * Google の同意画面から戻ってきたときに、連携を保存するユースケース。
 *
 * 1. セッションの state と照合する（一致しなければ 403。本人が始めていない連携を拒否する）。state は一度きりで消す
 * 2. 認可コードをトークンに交換し、プライマリカレンダーの ID を取る
 * 3. コーチの連携情報を保存する（連携し直したときは上書き）
 * 戻り値は、連携を始めたときに指定された戻り先のパス。
 */
final class CallbackAction
{
    public function __construct(
        private readonly GoogleCalendarClientContract $client,
    ) {}

    /**
     * @throws GoogleCalendarStateMismatchException
     * @throws GoogleCalendarException
     */
    public function __invoke(User $coach, Session $session, ?string $state, ?string $code): string
    {
        $saved = $session->pull(RedirectAction::SESSION_KEY);

        if (! is_array($saved) || ! is_string($state) || ! hash_equals((string) $saved['state'], $state)) {
            throw new GoogleCalendarStateMismatchException;
        }

        if (! is_string($code) || $code === '') {
            throw new GoogleCalendarException('認可コードがありません。');
        }

        $token = $this->client->exchangeCode($code);

        GoogleCalendarCredential::updateOrCreate(
            ['user_id' => $coach->id],
            [
                'calendar_id' => $token['calendar_id'],
                'access_token' => $token['access_token'],
                'refresh_token' => $token['refresh_token'],
                'expires_at' => $token['expires_at'],
                'connected_at' => now(),
            ],
        );

        return $saved['redirect_path'];
    }

    /**
     * 同意画面でキャンセルされたときなど、連携せずに戻ってきた場合の戻り先を返す（state は消す）。
     */
    public function abandon(Session $session): string
    {
        $saved = $session->pull(RedirectAction::SESSION_KEY);

        return is_array($saved) ? $saved['redirect_path'] : RedirectAction::DEFAULT_REDIRECT_PATH;
    }
}
