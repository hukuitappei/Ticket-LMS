<?php

declare(strict_types=1);

namespace App\UseCases\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Exceptions\Announcement\AnnouncementNoRecipientsException;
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
 * - 対象が 0 人のときは配信記録を作らずに例外を投げる(作成画面へ戻す)
 * - 配信記録の作成と通知の送信を 1 つのトランザクションで行う。送信の途中で失敗したら配信記録と
 *   アプリ内通知はロールバックされ、管理者が再操作する(チケットのスコープ外「配信失敗のリトライ」)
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

        if ($recipients->isEmpty()) {
            throw new AnnouncementNoRecipientsException;
        }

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
