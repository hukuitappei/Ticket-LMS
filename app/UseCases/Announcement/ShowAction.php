<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Models\Announcement;

/**
 * 管理者お知らせ 1 件の詳細(対象資格・対象受講生・配信者を読み込んで返す)。
 */
final class ShowAction
{
    public function __invoke(Announcement $announcement): Announcement
    {
        return $announcement->loadMissing(['targetCertification', 'targetUser', 'createdBy']);
    }
}
