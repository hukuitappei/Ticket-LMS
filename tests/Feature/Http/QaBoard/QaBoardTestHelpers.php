<?php

declare(strict_types=1);

namespace Tests\Feature\Http\QaBoard;

use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\User;

/**
 * 質問掲示板テストの共通処理(担当コーチの割当)。
 */
trait QaBoardTestHelpers
{
    private function assignCoach(Certification $certification, User $coach): void
    {
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $coach->id,
        ]);
    }
}
