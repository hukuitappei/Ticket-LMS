<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Services\Contracts\GoogleCalendarClientContract;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Str;

/**
 * コーチが Google カレンダー連携を始めるユースケース。
 *
 * 推測できない state を作ってセッションに保存し、Google の同意画面の URL を返す。
 * 戻ってきたとき（CallbackAction）に state を照合して、本人が始めた連携だけを受け付ける。
 * 連携後の戻り先（redirect_path）は、同じサイト内のパスだけを受け付ける（外部サイトへの転送を防ぐ）。
 */
final class RedirectAction
{
    public const SESSION_KEY = 'google_calendar_oauth';

    public const DEFAULT_REDIRECT_PATH = '/settings/availability';

    public function __construct(
        private readonly GoogleCalendarClientContract $client,
    ) {}

    public function __invoke(Session $session, ?string $redirectPath): string
    {
        $state = Str::random(40);

        $session->put(self::SESSION_KEY, [
            'state' => $state,
            'redirect_path' => $this->safePath($redirectPath),
        ]);

        return $this->client->authorizationUrl($state);
    }

    /**
     * 「/」で始まるサイト内のパスだけを使う。それ以外（//evil.example・https://…・\ を含むもの）は既定の戻り先にする。
     */
    private function safePath(?string $path): string
    {
        if ($path === null || ! preg_match('#^/(?![/\\\\])[^\\\\]*$#', $path) || strlen($path) > 255) {
            return self::DEFAULT_REDIRECT_PATH;
        }

        return $path;
    }
}
