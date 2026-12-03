<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * 管理者お知らせの配信対象の種類(配信フォームのラジオ・一覧 / 詳細のバッジで使う)。
 *
 * - AllStudents: 受講中の受講生全員
 * - Certification: 指定資格に「学習中」で受講登録している受講中の受講生
 * - User: 指定した受講中の受講生 1 名
 */
enum AnnouncementTargetType: string
{
    case AllStudents = 'all_students';
    case Certification = 'certification';
    case User = 'user';

    public function label(): string
    {
        return match ($this) {
            self::AllStudents => '全受講生',
            self::Certification => '資格指定',
            self::User => 'ユーザー指定',
        };
    }
}
