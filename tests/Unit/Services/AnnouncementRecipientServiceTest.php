<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Enums\AnnouncementTargetType;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\AnnouncementRecipientService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * AnnouncementRecipientService(お知らせの配信対象)の検証。
 */
class AnnouncementRecipientServiceTest extends TestCase
{
    use RefreshDatabase;

    private AnnouncementRecipientService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new AnnouncementRecipientService;
    }

    public function test_all_students_returns_in_progress_students_only(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        User::factory()->student()->graduated()->create();
        User::factory()->student()->withdrawn()->create();
        User::factory()->student()->invited()->create();
        User::factory()->student()->inProgress()->create()->delete();
        User::factory()->coach()->inProgress()->create();
        User::factory()->admin()->inProgress()->create();

        $ids = $this->service->resolve(AnnouncementTargetType::AllStudents)->pluck('id')->all();

        $this->assertSame([$student->id], $ids);
    }

    public function test_certification_returns_learning_students_of_the_certification(): void
    {
        $certification = Certification::factory()->published()->create();
        $learning = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($learning)->for($certification)->learning()->create();
        Enrollment::factory()->for(User::factory()->student()->inProgress()->create())->for($certification)->passed()->create();
        Enrollment::factory()->for(User::factory()->student()->inProgress()->create())->for($certification)->failed()->create();
        Enrollment::factory()->for(User::factory()->student()->inProgress()->create())->learning()->create();
        $deletedEnrollment = Enrollment::factory()->for(User::factory()->student()->inProgress()->create())->for($certification)->learning()->create();
        $deletedEnrollment->delete();

        $ids = $this->service->resolve(AnnouncementTargetType::Certification, $certification->id)->pluck('id')->all();

        $this->assertSame([$learning->id], $ids);
    }

    public function test_user_returns_the_student_only_when_in_progress(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();

        $this->assertSame(
            [$student->id],
            $this->service->resolve(AnnouncementTargetType::User, userId: $student->id)->pluck('id')->all(),
        );
        $this->assertTrue($this->service->resolve(AnnouncementTargetType::User, userId: $graduated->id)->isEmpty());
    }
}
