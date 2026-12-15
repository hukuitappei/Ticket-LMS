<?php

declare(strict_types=1);

namespace App\UseCases\Certificate;

use App\Exceptions\Certification\CertificatePdfNotFoundException;
use App\Models\Certificate;
use App\Services\CertificatePdfService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * 修了証 PDF をファイル添付形式(Content-Disposition: attachment)で返すユースケース。
 *
 * Controller の `$this->authorize('download', $certificate)` で認可済の前提。
 * private disk に PDF が無い場合は CertificatePdfNotFoundException(404)。
 * ダウンロード時のファイル名は「修了証_{資格名}.pdf」(ASCII のみのブラウザ向けの代替名は Laravel が付ける)。
 */
final class DownloadAction
{
    /**
     * @throws CertificatePdfNotFoundException
     */
    public function __invoke(Certificate $certificate): StreamedResponse
    {
        $disk = Storage::disk(CertificatePdfService::DISK);

        if (! $disk->exists($certificate->pdf_path)) {
            throw new CertificatePdfNotFoundException;
        }

        $certificate->loadMissing('certification');
        $certificationName = str_replace(['/', '\\'], '_', $certificate->certification?->name ?? '');

        return $disk->download(
            $certificate->pdf_path,
            "修了証_{$certificationName}.pdf",
            ['Content-Type' => 'application/pdf'],
        );
    }
}
