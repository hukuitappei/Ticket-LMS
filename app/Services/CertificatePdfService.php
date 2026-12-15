<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\Certification\CertificatePdfGenerationException;
use App\Models\Certificate;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * 修了証 PDF を生成し、private disk の `Certificate::$pdf_path` に保存する Service。
 *
 * テンプレートは提供済みの `certificates.pdf`(Blade)。日本語を表示するため mPDF 同梱の CJK フォント
 * (Sun-ExtA)を既定フォントにする。用紙はテンプレートの横長の枠に合わせて A4 横。
 *
 * 生成・保存のどちらかに失敗したら CertificatePdfGenerationException を投げる。呼び出し側
 * (ReceiveCertificateAction)のトランザクションがロールバックされ、修了証は発行されない状態に戻る。
 *
 * `final` 不採用: 生成失敗時のロールバックをテストで確認するため、Mockery で差し替えたい。
 */
class CertificatePdfService
{
    public const DISK = 'private';

    /**
     * @throws CertificatePdfGenerationException
     */
    public function generate(Certificate $certificate): void
    {
        $certificate->loadMissing(['user', 'certification']);

        try {
            $html = view('certificates.pdf', ['certificate' => $certificate])->render();

            $tempDir = storage_path('framework/cache/mpdf');
            File::ensureDirectoryExists($tempDir);

            $mpdf = new Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4-L',
                'default_font' => 'sun-exta',
                'tempDir' => $tempDir,
            ]);
            $mpdf->SetTitle('修了証');
            $mpdf->WriteHTML($html);
            $pdf = $mpdf->Output('', Destination::STRING_RETURN);
        } catch (\Throwable $e) {
            throw new CertificatePdfGenerationException($e);
        }

        // private disk は throw=false のため、保存失敗は戻り値で判定する
        if (! Storage::disk(self::DISK)->put($certificate->pdf_path, $pdf)) {
            throw new CertificatePdfGenerationException;
        }
    }

    /**
     * 生成済みの PDF を削除する(DB のロールバック時に残骸を消す用途)。
     */
    public function delete(Certificate $certificate): void
    {
        Storage::disk(self::DISK)->delete($certificate->pdf_path);
    }
}
