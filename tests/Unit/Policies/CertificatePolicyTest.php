<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Certificate;
use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use App\Policies\CertificatePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CertificatePolicy::download の判定を検証する Unit テスト。
 * admin 全件 / student 本人のみ(卒業後も可) / coach 担当資格のみ。
 */
class CertificatePolicyTest extends TestCase
{
    use RefreshDatabase;

    public function test_download_role_branching(): void
    {
        $admin = User::factory()->admin()->create();
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $assignedCoach = User::factory()->coach()->create();
        $otherCoach = User::factory()->coach()->create();

        $certification = Certification::factory()->published()->create();
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $certification->id,
            'user_id' => $assignedCoach->id,
        ]);
        CertificationCoachAssignment::factory()->create(['user_id' => $otherCoach->id]);

        $enrollment = Enrollment::factory()->for($owner)->for($certification)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();
        $policy = new CertificatePolicy;

        $this->assertTrue($policy->download($admin, $certificate));
        $this->assertTrue($policy->download($owner, $certificate));
        $this->assertFalse($policy->download($other, $certificate), '他人の修了証は DL 不可');
        $this->assertTrue($policy->download($assignedCoach, $certificate));
        $this->assertFalse($policy->download($otherCoach, $certificate), '担当外資格の修了証は DL 不可');
    }

    public function test_graduated_owner_can_download(): void
    {
        $owner = User::factory()->student()->graduated()->create();
        $enrollment = Enrollment::factory()->for($owner)->passed()->create();
        $certificate = Certificate::factory()->forEnrollment($enrollment)->create();

        $this->assertTrue((new CertificatePolicy)->download($owner, $certificate));
    }
}
