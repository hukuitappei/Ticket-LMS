<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificationStatus;
use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use App\Models\QaThread;
use App\Models\User;

/**
 * 質問スレッドの認可ルール。
 *
 * - viewAny: 受講生・コーチ・管理者(どのスレッドが見えるかは QaThread::visibleTo で絞る)
 * - view: 管理者は全件。受講生は公開中の資格、コーチは公開中かつ担当資格のスレッドだけ
 * - create: 受講生だけ
 * - update / resolve / unresolve: 投稿者本人だけ(スレッドが見えなくなったら操作もできない)
 * - delete: 管理者はいつでも。投稿者本人は回答が 1 件も無いときだけ
 */
class QaThreadPolicy
{
    public function viewAny(User $user): bool
    {
        return in_array($user->role, [UserRole::Admin, UserRole::Coach, UserRole::Student], true);
    }

    public function view(User $user, QaThread $thread): bool
    {
        if ($user->role === UserRole::Admin) {
            return true;
        }

        $certification = $thread->certification;

        if ($certification === null || $certification->status !== CertificationStatus::Published) {
            return false;
        }

        return match ($user->role) {
            UserRole::Student => true,
            // 担当コーチかどうか(EnrollmentNotePolicy の assignedCoach と同じ書き方)
            UserRole::Coach => $certification->coaches()->where('users.id', $user->id)->exists(),
            default => false,
        };
    }

    public function create(User $user): bool
    {
        return $user->role === UserRole::Student;
    }

    public function update(User $user, QaThread $thread): bool
    {
        return $this->isAuthor($user, $thread) && $this->view($user, $thread);
    }

    public function delete(User $user, QaThread $thread): bool
    {
        // 管理者のモデレーション削除は、回答の有無に関係なくできる
        if ($user->role === UserRole::Admin) {
            return true;
        }

        return $this->update($user, $thread) && ! $thread->replies()->exists();
    }

    public function resolve(User $user, QaThread $thread): bool
    {
        return $this->update($user, $thread) && $thread->status === QaThreadStatus::Open;
    }

    public function unresolve(User $user, QaThread $thread): bool
    {
        return $this->update($user, $thread) && $thread->status === QaThreadStatus::Resolved;
    }

    private function isAuthor(User $user, QaThread $thread): bool
    {
        return $thread->user_id === $user->id;
    }
}
