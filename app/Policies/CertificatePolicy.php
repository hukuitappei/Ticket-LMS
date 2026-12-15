<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Certificate;
use App\Models\User;

/**
 * Certificate(修了証)リソースに対する認可ポリシー。
 *
 * - download: 受講生本人 / 当該資格の担当コーチ / admin(全件)
 *
 * 受講生の status(受講中 / 修了)や受講登録の status は見ない。修了証は永続資産のため、
 * 卒業後もダウンロードできる(ルートにも active-learning を付けない)。
 * coach の判定は EnrollmentPolicy と同じく certification.coaches リレーションで行う。
 */
class CertificatePolicy
{
    public function download(User $user, Certificate $certificate): bool
    {
        return match ($user->role) {
            UserRole::Admin => true,
            UserRole::Student => $certificate->user_id === $user->id,
            UserRole::Coach => $this->isAssignedCoach($certificate, $user),
        };
    }

    private function isAssignedCoach(Certificate $certificate, User $coach): bool
    {
        $certificate->loadMissing('certification.coaches');

        return $certificate->certification?->coaches->contains('id', $coach->id) ?? false;
    }
}
