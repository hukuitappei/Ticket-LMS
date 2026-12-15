<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\Certificate;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Services\CertificatePdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * 修了証 PDF の生成・保存と、テンプレートに載せる項目を検証する。
 */
class CertificatePdfServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_generates_pdf_at_pdf_path_on_private_disk(): void
    {
        Storage::fake('private');
        $certificate = $this->makeCertificate();

        app(CertificatePdfService::class)->generate($certificate);

        Storage::disk('private')->assertExists($certificate->pdf_path);
        $this->assertStringStartsWith('%PDF-', Storage::disk('private')->get($certificate->pdf_path));
        Storage::disk('public')->assertMissing($certificate->pdf_path);
    }

    public function test_delete_removes_generated_pdf(): void
    {
        Storage::fake('private');
        $certificate = $this->makeCertificate();
        $service = app(CertificatePdfService::class);
        $service->generate($certificate);

        $service->delete($certificate);

        Storage::disk('private')->assertMissing($certificate->pdf_path);
    }

    public function test_template_shows_only_name_certification_and_issued_date(): void
    {
        $certificate = $this->makeCertificate();
        $certificate->update(['issued_at' => '2026-12-10 10:00:00']);

        $html = view('certificates.pdf', ['certificate' => $certificate->fresh()])->render();

        $this->assertStringContainsString('山田 花子', $html);
        $this->assertStringContainsString('基本情報技術者試験', $html);
        $this->assertStringContainsString('2026 年 12 月 10 日', $html);
        // 証書に必要な項目のみ。資格の分類・説明などの付加情報は載せない
        $this->assertStringNotContainsString($certificate->certification->category->name, $html);
        $this->assertStringNotContainsString($certificate->certification->description, $html);
    }

    private function makeCertificate(): Certificate
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '山田 花子']);
        $certification = Certification::factory()->published()->create(['name' => '基本情報技術者試験']);
        $enrollment = Enrollment::factory()->for($student)->for($certification)->passed()->create();

        return Certificate::factory()->forEnrollment($enrollment)->create();
    }
}
