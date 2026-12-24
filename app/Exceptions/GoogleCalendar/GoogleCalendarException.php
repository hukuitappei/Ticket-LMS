<?php

declare(strict_types=1);

namespace App\Exceptions\GoogleCalendar;

use RuntimeException;

/**
 * Google カレンダーとの通信に失敗したときの例外（通信エラー・トークンの取り直し失敗・API のエラー応答など）。
 *
 * 面談機能の根幹（空き枠の表示・予約・キャンセル）を止めないため、GoogleCalendarService が受け止めて
 * ログに残し、連携していないときと同じ動きに切り替える。HTTP のエラーにはしない。
 */
final class GoogleCalendarException extends RuntimeException {}
