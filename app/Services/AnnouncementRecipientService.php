<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * 管理者お知らせの配信対象(受信する受講生)を求める Service。配信(StoreAction)と初期データで共用する。
 *
 * どの種類でも、受講中(in_progress)の受講生だけが対象(招待中・卒業・退会・削除済み、コーチ・管理者は含めない)。
 * - 全受講生: 受講中の受講生全員
 * - 資格指定: 指定資格に「学習中」で受講登録している受講生(合格済み・学習中止は含めない)
 * - ユーザー指定: 指定した受講生 1 名
 */
final class AnnouncementRecipientService
{
    /**
     * @return Collection<int, User>
     */
    public function resolve(AnnouncementTargetType $targetType, ?string $certificationId = null, ?string $userId = null): Collection
    {
        $query = User::query()
            ->where('role', UserRole::Student->value)
            ->where('status', UserStatus::InProgress->value);

        return match ($targetType) {
            AnnouncementTargetType::AllStudents => $query->get(),
            AnnouncementTargetType::Certification => $query
                ->whereHas('enrollments', fn (Builder $q) => $q
                    ->where('certification_id', $certificationId)
                    ->where('status', EnrollmentStatus::Learning->value))
                ->get(),
            AnnouncementTargetType::User => $query->whereKey($userId)->get(),
        };
    }
}
