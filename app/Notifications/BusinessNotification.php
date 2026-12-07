<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 業務イベント(chat / Q&A 回答 / 面談の予約・キャンセル)の通知に共通の土台。
 *
 * - チャネルはアプリ内通知(database)とメール(mail)の 2 つ。
 * - data には一覧の Blade が読む notification_type / title / message と、行クリック後の遷移先 url(相対パス)を入れる。
 *   相対パスにしておくと、APP_URL が変わっても既存の通知の遷移先が壊れない。メールでは url() で絶対 URL にする。
 * - 送信先の絞り込み(受講中の受講生・コーチだけ)は NotificationDispatchService が担う。
 * - 送信はキューで行う(T-A-05)。発火元のリクエストはキューに積むだけで応答し、worker が受信者 × チャネルごとに送る。
 *   キューへの投入はトランザクションの commit 後(ShouldQueueAfterCommit)。ロールバックされたら投入されない。
 * - 一時的な失敗(メールサーバーの瞬断など)は、10 秒 → 60 秒と間隔を広げて最大 3 回まで試す。
 *   3 回とも失敗したら failed_jobs に記録され、`queue:retry` で再投入できる。
 */
abstract class BusinessNotification extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    /**
     * 最大試行回数(初回 + リトライ 2 回)。
     *
     * @var int
     */
    public $tries = 3;

    /**
     * リトライまでの待機秒数(1 回目の失敗後 10 秒、2 回目の失敗後 60 秒)。
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    abstract public function notificationType(): NotificationType;

    abstract public function title(): string;

    abstract public function message(): string;

    /**
     * 行クリックで移動する業務画面の相対パス(例: /qa-board/01H...)。
     */
    abstract public function url(): string;

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        return ['database', 'mail'];
    }

    /**
     * @return array{notification_type: string, title: string, message: string, url: string}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'notification_type' => $this->notificationType()->value,
            'title' => $this->title(),
            'message' => $this->message(),
            'url' => $this->url(),
        ];
    }

    public function toMail(User $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('【Certify LMS】'.$this->title())
            ->greeting($notifiable->name.' さん')
            ->line($this->message())
            ->action('内容を確認する', url($this->url()))
            ->line('このメールは Certify LMS からの自動送信です。')
            ->salutation('Certify LMS 運営チーム');
    }
}
