<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドへの回答の認可ルール。
 *
 * - create: 受講生・コーチ(スレッドが見えること)。管理者は回答できない
 * - update: 投稿者本人だけ(スレッドが見えなくなったら操作もできない)
 * - delete: 管理者はいつでも(モデレーション)。それ以外は update と同じ
 */
class QaReplyPolicy
{
    public function __construct(private readonly QaThreadPolicy $threadPolicy) {}

    public function create(User $user, QaThread $thread): bool
    {
        if (! in_array($user->role, [UserRole::Student, UserRole::Coach], true)) {
            return false;
        }

        return $this->threadPolicy->view($user, $thread);
    }

    public function update(User $user, QaReply $reply): bool
    {
        $thread = $reply->thread;

        return $thread !== null
            && $reply->user_id === $user->id
            && $this->threadPolicy->view($user, $thread);
    }

    public function delete(User $user, QaReply $reply): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $this->update($user, $reply);
    }
}
