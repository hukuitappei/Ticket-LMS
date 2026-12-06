<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Models\Meeting;

/**
 * 面談詳細の表示に必要な関連(資格・コーチ・受講生・キャンセルした人・面談メモ)を読み込むユースケース。
 * 閲覧できるかどうかは呼び出し側(Controller の Policy)で判定する。
 */
final class ShowAction
{
    public function __invoke(Meeting $meeting): Meeting
    {
        return $meeting->loadMissing([
            'enrollment.certification',
            'coach',
            'student',
            'canceledBy',
            'meetingMemo',
        ]);
    }
}
