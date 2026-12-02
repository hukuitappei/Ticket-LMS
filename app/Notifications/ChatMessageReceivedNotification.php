<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationType;
use App\Models\ChatMessage;
use Illuminate\Support\Str;

/**
 * chat に新しいメッセージが届いたことを、送信者以外のルームメンバーに知らせる。
 */
final class ChatMessageReceivedNotification extends BusinessNotification
{
    public function __construct(public readonly ChatMessage $chatMessage)
    {
        $this->chatMessage->loadMissing(['sender', 'chatRoom.enrollment.certification']);
    }

    public function notificationType(): NotificationType
    {
        return NotificationType::ChatMessageReceived;
    }

    public function title(): string
    {
        return $this->chatMessage->chatRoom->enrollment->certification->name.' の chat に新着メッセージがあります';
    }

    public function message(): string
    {
        return $this->chatMessage->sender->name.': '.Str::limit($this->chatMessage->body, 80);
    }

    public function url(): string
    {
        return route('chat.show', $this->chatMessage->chat_room_id, false);
    }
}
