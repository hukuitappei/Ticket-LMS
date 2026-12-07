<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Invitation;
use App\Services\InvitationTokenService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * 招待メール。
 *
 * 送信はキューで行う(T-A-05)。招待の発行・再送のトランザクションが commit された後にキューへ積み
 * (ShouldQueueAfterCommit)、worker が送る。一時的な失敗は 10 秒 → 60 秒の間隔で最大 3 回まで試し、
 * それでも失敗したら failed_jobs に記録する(業務通知 BusinessNotification と同じ方針)。
 */
class InvitationMail extends Mailable implements ShouldQueueAfterCommit
{
    use Queueable, SerializesModels;

    /**
     * 最大試行回数(初回 + リトライ 2 回)。
     *
     * @var int
     */
    public $tries = 3;

    public function __construct(public Invitation $invitation) {}

    /**
     * リトライまでの待機秒数(1 回目の失敗後 10 秒、2 回目の失敗後 60 秒)。
     *
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 60];
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            to: [$this->invitation->email],
            subject: 'Certify LMS への招待',
        );
    }

    public function content(): Content
    {
        $url = app(InvitationTokenService::class)->generateUrl($this->invitation);

        return new Content(
            markdown: 'emails.invitation',
            with: [
                'invitation' => $this->invitation,
                'invitedBy' => $this->invitation->invitedBy,
                'roleLabel' => $this->invitation->role->label(),
                'expiresAt' => $this->invitation->expires_at,
                'url' => $url,
            ],
        );
    }
}
