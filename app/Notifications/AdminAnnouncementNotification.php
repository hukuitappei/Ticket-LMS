<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\Announcement;
use App\Models\User;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Str;

/**
 * 管理者お知らせ(S-B-08)を受講生に届ける。
 *
 * - 遷移先の業務画面を持たないので、url は通知詳細ページ(/notifications/{この通知の ID})にする。
 *   通知の ID は Laravel が送信時に受信者ごとに採番して $this->id に入れるので、toArray / toMail の時点で使える。
 * - 一覧には本文の冒頭(message)、通知詳細ページとメールには本文の全文(body)を出す。
 */
final class AdminAnnouncementNotification extends BusinessNotification
{
    public function __construct(public readonly Announcement $announcement) {}

    public function notificationType(): NotificationType
    {
        return NotificationType::AdminAnnouncement;
    }

    public function title(): string
    {
        return $this->announcement->title;
    }

    public function message(): string
    {
        return Str::limit(preg_replace('/\s+/u', ' ', $this->announcement->body) ?? '', 80);
    }

    public function url(): string
    {
        return route('notifications.show', $this->id, false);
    }

    /**
     * @return array{notification_type: string, title: string, message: string, url: string, body: string, announcement_id: string}
     */
    public function toArray(User $notifiable): array
    {
        return [
            ...parent::toArray($notifiable),
            'body' => $this->announcement->body,
            'announcement_id' => $this->announcement->id,
        ];
    }

    /**
     * 本文は改行ごとに 1 行ずつ入れて、全文をメールでも読めるようにする。
     */
    public function toMail(User $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('【Certify LMS】'.$this->title())
            ->greeting($notifiable->name.' さん')
            ->line('運営からのお知らせです。');

        foreach (preg_split('/\R/u', $this->announcement->body) ?: [] as $line) {
            $mail->line($line);
        }

        return $mail
            ->action('お知らせを確認する', url($this->url()))
            ->line('このメールは Certify LMS からの自動送信です。')
            ->salutation('Certify LMS 運営チーム');
    }
}
