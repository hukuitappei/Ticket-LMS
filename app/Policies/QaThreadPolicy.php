<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * 質問スレッドの認可ルール。
 *
 * - viewAny: 受講生・コーチ・管理者(どのスレッドが見えるかは QaThread::visibleTo で絞る)
 * - view: 管理者は全件。受講生は公開中の資格、コーチは公開中かつ担当資格のスレッドだけ
 *   - 資格が公開中でないスレッドは、受講生・コーチには 404(資格ごと存在しない扱い)
 *   - 担当外のコーチは 403(資格の存在は隠さない)
 * - create: 受講生だけ
 * - update / resolve / unresolve: 投稿者本人だけ(スレッドが見えなくなったら操作もできない)
 * - delete: 管理者と投稿者本人。投稿者は回答が付いていると削除できないが、それは DestroyAction が 409 で断る
 *   (削除ボタンは出し、押したときに理由をエラー表示するため、Policy では回答の有無を見ない)
 */
class QaThreadPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Coach, UserRole::Student], true);
    }

    public function view(User $user, QaThread $thread): Response
    {
        if ($user->role === UserRole::Admin) {
            return Response::allow();
        }

        $certification = $thread->certification;

        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return Response::denyAsNotFound();
        }

        $allowed = match ($user->role) {
            UserRole::Student => true,
            // 担当コーチかどうか(EnrollmentNotePolicy の assignedCoach と同じ書き方)
            UserRole::Coach => $certification->coaches()->where('users.id', $user->id)->exists(),
            default => false,
        };

        return $allowed ? Response::allow() : Response::deny();
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function update(User $user, QaThread $thread): Response
    {
        $view = $this->view($user, $thread);

        if ($view->denied()) {
            return $view;
        }

        return $this->isAuthor($user, $thread) ? Response::allow() : Response::deny();
    }

    public function delete(User $user, QaThread $thread): Response
    {
        // 管理者のモデレーション削除は、回答の有無に関係なくできる
        if ($user->role === UserRole::Admin) {
            return Response::allow();
        }

        return $this->update($user, $thread);
    }

    public function resolve(User $user, QaThread $thread): Response
    {
        return $this->whenAuthor($user, $thread, $thread->status === QaThreadStatus::Open);
    }

    public function unresolve(User $user, QaThread $thread): Response
    {
        return $this->whenAuthor($user, $thread, $thread->status === QaThreadStatus::Resolved);
    }

    /**
     * 投稿者本人で、かつ状態の条件を満たすときだけ許可する(見えないスレッドは update と同じく 404)。
     */
    private function whenAuthor(User $user, QaThread $thread, bool $condition): Response
    {
        $update = $this->update($user, $thread);

        if ($update->denied()) {
            return $update;
        }

        return $condition ? Response::allow() : Response::deny();
    }

    private function isAuthor(User $user, QaThread $thread): bool
    {
        return $thread->user_id === $user->id;
    }
}
