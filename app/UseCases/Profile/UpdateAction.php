<?php

declare(strict_types=1);

namespace App\UseCases\Profile;

use App\Models\User;

/**
 * 本人のプロフィール(氏名 / 自己紹介、コーチのみ固定面談 URL)を更新する。
 *
 * 受け取る $validated には UpdateRequest の rules にある項目しか入らないため、
 * メール・ロール・状態などは送られてきても更新されない。
 */
final class UpdateAction
{
    /**
     * @param array{name: string, bio?: string|null, meeting_url?: string|null} $validated
     */
    public function __invoke(User $user, array $validated): User
    {
        $user->update($validated);

        return $user;
    }
}
