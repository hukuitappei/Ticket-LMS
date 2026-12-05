<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Console\Commands\Mentoring\SendMeetingRemindersCommand;
use App\Enums\MeetingReminderWindow;
use App\Enums\MeetingStatus;
use App\Models\Meeting;
use App\Notifications\MeetingReminderNotification;
use App\Services\NotificationDispatchService;
use Illuminate\Support\Facades\DB;

/**
 * 1 つの面談に、指定したタイミング(前日 / 1 時間前)のリマインダーを送るユースケース。
 *
 * - 宛先は面談の当事者(受講生・コーチ)。NotificationDispatchService の絞り込みを通すので、
 *   受講中でない(招待中・卒業・退会)・論理削除されたユーザーには送らない
 * - 二重送信の防止: 面談の行を lockForUpdate で取り直し、状態が予約済みで、そのタイミングの送信記録が
 *   まだ無いときだけ送る。コマンドが同時に 2 つ動いても、後から来た方はロック解除後に記録を見て送らない。
 *   meeting_reminders の UNIQUE(meeting_id, reminder_window) が最後の歯止め
 * - 送信記録の作成と通知の送信を 1 つのトランザクションで行う。送信の途中で失敗したら記録も
 *   ロールバックされ、次回の定期実行で送り直す(チケットのスコープ外「配信失敗時の自動リトライ」の代わり)
 *
 * @see SendMeetingRemindersCommand
 */
final class SendMeetingReminderAction
{
    public function __construct(private readonly NotificationDispatchService $dispatcher) {}

    /**
     * @return bool 今回リマインダーを送った(送信記録を作った)なら true。送信済み・予約済みでない面談は false
     */
    public function __invoke(Meeting $meeting, MeetingReminderWindow $window): bool
    {
        return DB::transaction(function () use ($meeting, $window): bool {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== MeetingStatus::Reserved) {
                return false;
            }

            if ($locked->reminders()->where('reminder_window', $window->value)->exists()) {
                return false;
            }

            $locked->reminders()->create([
                'reminder_window' => $window,
                'sent_at' => now(),
            ]);

            // 相手の名前を本文に出すため、論理削除されたユーザーも読み込む(送信先からは dispatcher が外す)
            $locked->load([
                'student' => fn ($query) => $query->withTrashed(),
                'coach' => fn ($query) => $query->withTrashed(),
                'enrollment.certification',
            ]);

            $this->dispatcher->send([$locked->student], new MeetingReminderNotification($locked, $window, $locked->coach));
            $this->dispatcher->send([$locked->coach], new MeetingReminderNotification($locked, $window, $locked->student));

            return true;
        });
    }
}
