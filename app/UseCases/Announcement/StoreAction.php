<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use App\Services\NotificationDispatchService;
use Illuminate\Support\Facades\DB;

/**
 * 管理者お知らせを作成し、その場で対象の受講生に配信する(アプリ内通知 + メール)。
 *
 * 配信対象は AnnouncementRecipientService で求め、最後に NotificationDispatchService の絞り込み
 * (受講中・未削除・操作者本人以外)を通す。
 *
 * - 対象が 0 人のときも、配信件数 0 で配信記録を残す(誤操作の証跡として、配信日時も記録する)。通知は送らない
 * - 通知(アプリ内通知 + メール)はキューに積むだけで、送信は worker が行う。対象の人数が多くても、このリクエストは
 *   送信を待たずに応答する。キューへの投入は配信記録の commit 後なので、記録がロールバックされたら通知も積まれない
 * - 送信の一時的な失敗は worker がリトライし、上限を超えたら failed_jobs に記録する(BusinessNotification を参照)
 */
final class StoreAction
{
    public function __construct(
        private readonly AnnouncementRecipientService $recipientService,
        private readonly NotificationDispatchService $dispatcher,
    ) {}

    /**
     * @param array{title: string, body: string, target_type: string, target_certification_id?: string, target_user_id?: string} $validated Announcement/StoreRequest::rules() で検証済
     */
    public function __invoke(User $admin, array $validated): Announcement
    {
        $targetType = AnnouncementTargetType::from($validated['target_type']);
        $certificationId = $targetType === AnnouncementTargetType::Certification ? $validated['target_certification_id'] : null;
        $userId = $targetType === AnnouncementTargetType::User ? $validated['target_user_id'] : null;

        $recipients = $this->dispatcher->filterRecipients(
            $this->recipientService->resolve($targetType, $certificationId, $userId),
            $admin,
        );

        return DB::transaction(function () use ($admin, $validated, $targetType, $certificationId, $userId, $recipients) {
            $announcement = Announcement::query()->create([
                'title' => $validated['title'],
                'body' => $validated['body'],
                'target_type' => $targetType,
                'target_certification_id' => $certificationId,
                'target_user_id' => $userId,
                'created_by_user_id' => $admin->id,
                'dispatched_count' => $recipients->count(),
                'dispatched_at' => now(),
            ]);

            $this->dispatcher->send($recipients, new AdminAnnouncementNotification($announcement), $admin);

            return $announcement;
        });
    }
}
