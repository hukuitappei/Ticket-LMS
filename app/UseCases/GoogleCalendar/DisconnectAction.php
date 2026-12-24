<?php

declare(strict_types=1);

namespace App\UseCases\GoogleCalendar;

use App\Exceptions\GoogleCalendar\GoogleCalendarException;
use App\Models\User;
use App\Services\Contracts\GoogleCalendarClientContract;
use Illuminate\Support\Facades\Log;

/**
 * コーチが Google カレンダー連携を解除するユースケース。
 *
 * Google 側の許可を取り消してから、連携情報を削除する。取り消しに失敗しても（通信エラー・すでに取り消し済など）
 * LMS 側の連携は解除する（解除できないとコーチが困るため）。登録済の予定は Google 側に残す（面談設定タブの説明どおり）。
 * 未連携のコーチが解除しても何もしない。
 */
final class DisconnectAction
{
    public function __construct(
        private readonly GoogleCalendarClientContract $client,
    ) {}

    public function __invoke(User $coach): void
    {
        $credential = $coach->googleCredential;
        if ($credential === null) {
            return;
        }

        try {
            $this->client->revoke($credential);
        } catch (GoogleCalendarException $e) {
            Log::warning('Google 側の許可を取り消せませんでしたが、LMS 側の連携は解除します。', [
                'coach_id' => $coach->id,
                'error' => $e->getMessage(),
            ]);
        }

        $credential->delete();
    }
}
