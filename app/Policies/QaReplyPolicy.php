<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\QaReply;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * 質問スレッドへの回答の認可ルール。
 *
 * - create: 受講生・コーチ(スレッドが見えること)。管理者は回答できない
 * - update: 投稿者本人だけ(スレッドが見えなくなったら操作もできない)
 * - delete: 管理者はいつでも(モデレーション)。それ以外は update と同じ
 * スレッドが見えない理由(公開停止の資格 = 404 / 担当外 = 403)は QaThreadPolicy::view の判定をそのまま返す。
 */
class QaReplyPolicy
{
    public function __construct(private readonly QaThreadPolicy $threadPolicy) {}

    public function create(User $user, QaThread $thread): Response
    {
        if (! in_array($user->role, [UserRole::Student, UserRole::Coach], true)) {
            return Response::deny();
        }

        return $this->threadPolicy->view($user, $thread);
    }

    public function update(User $user, QaReply $reply): Response
    {
        $thread = $reply->thread;

        if ($thread === null) {
            return Response::deny();
        }

        $view = $this->threadPolicy->view($user, $thread);

        if ($view->denied()) {
            return $view;
        }

        return $reply->user_id === $user->id ? Response::allow() : Response::deny();
    }

    public function delete(User $user, QaReply $reply): Response
    {
        if ($user->role === UserRole::Admin) {
            return Response::allow();
        }

        return $this->update($user, $reply);
    }
}
