<?php

declare(strict_types=1);

namespace App\Console\Commands\Mentoring;

use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\UseCases\Meeting\SendMeetingReminderAction;
use Illuminate\Console\Command;
use Throwable;

/**
 * 予約済みの面談に、前日 / 開始 1 時間前のリマインダー通知(アプリ内通知 + メール)を送る Schedule Command。
 *
 * - `--window=eve`: 翌日に始まる予約済み面談が対象(Kernel で毎日 18:00 に起動)
 * - `--window=one_hour_before`: 今から 55〜65 分後に始まる予約済み面談が対象(Kernel で 5 分間隔で起動)
 *
 * 送信済みの面談は抽出の時点で外し、SendMeetingReminderAction でもロックを取って再確認する(冪等)。
 * 1 件の送信に失敗しても残りの面談は続けて処理し、失敗があったら終了コードを FAILURE にする。
 */
class SendMeetingRemindersCommand extends Command
{
    protected $signature = 'notifications:send-meeting-reminders
        {--window= : 配信タイミング(eve = 前日 / one_hour_before = 1 時間前)}';

    protected $description = '予約済みの面談に、前日 / 開始 1 時間前のリマインダー通知を送る';

    public function handle(SendMeetingReminderAction $action): int
    {
        $window = MeetingReminderWindow::tryFrom((string) $this->option('window'));
        if ($window === null) {
            $this->error('--window には eve(前日)か one_hour_before(1 時間前)を指定してください。');

            return self::INVALID;
        }

        [$from, $to] = $window->targetRange(now());
        $sent = 0;
        $failed = 0;

        Meeting::query()
            ->where('status', MeetingStatus::Reserved->value)
            ->whereBetween('scheduled_at', [$from, $to])
            ->whereDoesntHave('reminders', fn ($query) => $query->where('reminder_window', $window->value))
            ->chunkById(100, function ($meetings) use ($action, $window, &$sent, &$failed): void {
                foreach ($meetings as $meeting) {
                    try {
                        if ($action($meeting, $window)) {
                            $sent++;
                        }
                    } catch (Throwable $e) {
                        report($e);
                        $this->error("面談 {$meeting->id} へのリマインダーの送信に失敗しました: {$e->getMessage()}");
                        $failed++;
                    }
                }
            });

        $this->info("{$window->label()}のリマインダーを {$sent} 件の面談に送信しました。");

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
