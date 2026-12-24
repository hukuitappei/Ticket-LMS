<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Certificate;

use App\Enums\UserStatus;
use App\Models\Certificate;
use App\Models\Certification;
use App\Models\CertificationCoachAssignment;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 修了証 PDF ダウンロード(GET /certificates/{certificate}/download)の HTTP 統合テスト。
 * 受講生本人 / 担当コーチ / admin は DL 可、他人・担当外は 403、PDF 実体が無ければ 404。
 */
class DownloadTest extends TestCase
{
    use RefreshDatabase;

    private User $student;

    private Certification $certification;

    private Certificate $certificate;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private');

        $this->student = User::factory()->student()->inProgress()->create();
        $this->certification = Certification::factory()->published()->create(['name' => '基本情報技術者試験']);
        $enrollment = Enrollment::factory()->for($this->student)->for($this->certification)->passed()->create();
        $this->certificate = Certificate::factory()->forEnrollment($enrollment)->create();

        Storage::disk('private')->put($this->certificate->pdf_path, '%PDF-1.4 dummy');
    }

    public function test_owner_student_can_download_as_attachment(): void
    {
        $response = $this->actingAs($this->student)
            ->get(route('certificates.download', $this->certificate));

        $response->assertOk();
        $response->assertDownload();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString(
            "certificate-{$this->certificate->id}.pdf",
            $response->headers->get('Content-Disposition'),
        );
        $this->assertSame('%PDF-1.4 dummy', $response->streamedContent());
    }

    public function test_graduated_owner_student_can_download(): void
    {
        $this->student->update(['status' => UserStatus::Graduated->value]);

        $this->actingAs($this->student->fresh())
            ->get(route('certificates.download', $this->certificate))
            ->assertOk()
            ->assertDownload();
    }

    public function test_other_student_cannot_download(): void
    {
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($other)
            ->get(route('certificates.download', $this->certificate))
            ->assertForbidden();
    }

    public function test_assigned_coach_can_download(): void
    {
        $coach = User::factory()->coach()->create();
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $this->certification->id,
            'user_id' => $coach->id,
        ]);

        $this->actingAs($coach)
            ->get(route('certificates.download', $this->certificate))
            ->assertOk()
            ->assertDownload();
    }

    public function test_unassigned_coach_cannot_download(): void
    {
        $coach = User::factory()->coach()->create();
        // 別資格の担当
        CertificationCoachAssignment::factory()->create(['user_id' => $coach->id]);

        $this->actingAs($coach)
            ->get(route('certificates.download', $this->certificate))
            ->assertForbidden();
    }

    public function test_coach_whose_assignment_ended_cannot_download(): void
    {
        $coach = User::factory()->coach()->create();
        CertificationCoachAssignment::factory()->create([
            'certification_id' => $this->certification->id,
            'user_id' => $coach->id,
            'unassigned_at' => now()->subDay(),
        ]);

        $this->actingAs($coach)
            ->get(route('certificates.download', $this->certificate))
            ->assertForbidden();
    }

    public function test_admin_can_download_any_certificate(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->get(route('certificates.download', $this->certificate))
            ->assertOk()
            ->assertDownload();
    }

    public function test_returns_404_when_pdf_file_is_missing(): void
    {
        Storage::disk('private')->delete($this->certificate->pdf_path);

        $this->actingAs($this->student)
            ->get(route('certificates.download', $this->certificate))
            ->assertNotFound();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('certificates.download', $this->certificate))
            ->assertRedirect(route('login'));
    }
}
