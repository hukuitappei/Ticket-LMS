<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * 業務イベント(chat / Q&A 回答 / 面談の予約・キャンセル)の通知に共通の土台。
 *
 * - チャネルはアプリ内通知(database)とメール(mail)の 2 つ。
 * - data には一覧の Blade が読む notification_type / title / message と、行クリック後の遷移先 url(相対パス)を入れる。
 *   相対パスにしておくと、APP_URL が変わっても既存の通知の遷移先が壊れない。メールでは url() で絶対 URL にする。
 * - 送信先の絞り込み(受講中の受講生・コーチだけ)は NotificationDispatchService が担う。
 */
abstract class BusinessNotification extends Notification
{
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
