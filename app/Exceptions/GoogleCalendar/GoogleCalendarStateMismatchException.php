<?php

declare(strict_types=1);

namespace App\Exceptions\GoogleCalendar;

use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Google から戻ってきたときの state が、連携を始めたときにセッションへ保存した値と一致しない場合の例外。
 *
 * 本人が始めていない連携（なりすまし・CSRF）を拒否する。HTTP 403。
 */
final class GoogleCalendarStateMismatchException extends AccessDeniedHttpException
{
    public function __construct()
    {
        parent::__construct('Googleカレンダー連携のリクエストを確認できませんでした。もう一度、設定画面から連携してください。');
    }
}
