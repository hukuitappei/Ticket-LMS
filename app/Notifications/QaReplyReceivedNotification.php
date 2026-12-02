<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\QaReply;
use Illuminate\Support\Str;

/**
 * 質問スレッドに回答がついたことを、スレッドの投稿者に知らせる。
 */
final class QaReplyReceivedNotification extends BusinessNotification
{
    public function __construct(public readonly QaReply $reply)
    {
        $this->reply->loadMissing(['thread', 'user']);
    }

    public function notificationType(): NotificationType
    {
        return NotificationType::QaReplyReceived;
    }

    public function title(): string
    {
        return '質問「'.Str::limit($this->reply->thread->title, 40).'」に回答がつきました';
    }

    public function message(): string
    {
        return $this->reply->user->name.': '.Str::limit($this->reply->body, 80);
    }

    /**
     * スレッド詳細の該当回答の位置まで移動する(回答投稿後のリダイレクトと同じアンカー)。
     */
    public function url(): string
    {
        return route('qa-board.show', $this->reply->qa_thread_id, false).'#reply-'.$this->reply->id;
    }
}
