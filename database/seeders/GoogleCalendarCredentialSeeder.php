<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\GoogleCalendarCredential;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Google カレンダー連携の初期データ。
 *
 * - コーチ花子（coach2@）: 連携済。トークンは本物ではないため、Google への問い合わせは失敗し、
 *   空き枠・予約・キャンセルは連携していないときと同じ動きに切り替わる（フォールバックの確認用）。
 *   面談設定タブでは「連携中」の表示と、連携の解除を確認できる。
 * - コーチ太郎（coach@）: 未連携。面談設定タブの「連携する」から、自分の Google アカウントで連携を確認する。
 *
 * 予約・キャンセルの初期データ（MentoringSeeder）より後に流す（初期データの作成で Google へ問い合わせないため）。
 */
class GoogleCalendarCredentialSeeder extends Seeder
{
    public function run(): void
    {
        $connectedCoach = User::where('email', 'coach2@certify-lms.test')->firstOrFail();

        GoogleCalendarCredential::factory()->forCoach($connectedCoach)->create([
            'calendar_id' => 'coach-hanako.demo@gmail.com',
            'access_token' => 'seed-dummy-access-token',
            'refresh_token' => 'seed-dummy-refresh-token',
            'expires_at' => now()->subDay(),
            'connected_at' => now()->subDays(7),
        ]);
    }
}
