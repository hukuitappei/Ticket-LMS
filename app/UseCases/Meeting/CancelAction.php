<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Enums\MeetingStatus;
use App\Exceptions\Mentoring\MeetingAlreadyStartedException;
use App\Exceptions\Mentoring\MeetingStatusTransitionException;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingCanceledNotification;
use App\Services\GoogleCalendarService;
use App\Services\NotificationDispatchService;
use App\UseCases\MeetingQuota\RefundQuotaAction;
use Illuminate\Support\Facades\DB;

/**
 * 当事者(受講生 or コーチ)による面談キャンセルのユースケース。
 *
 * reserved かつ開始前のみキャンセルできる。行を lockForUpdate で取り直して状態を確かめ直し、
 * キャンセルと面談回数 1 回分の返却を 1 つのトランザクションで行う。
 * キャンセルが確定(コミット)した後に、キャンセルしていない側の当事者へ通知し、
 * コーチの Google カレンダーに登録済の予定を削除する(削除に失敗してもキャンセルは成立したまま)。
 */
final class CancelAction
{
    public function __construct(
        private readonly RefundQuotaAction $refundAction,
        private readonly NotificationDispatchService $notificationDispatcher,
        private readonly GoogleCalendarService $googleCalendarService,
    ) {}

    /**
     * @throws MeetingStatusTransitionException
     * @throws MeetingAlreadyStartedException
     */
    public function __invoke(Meeting $meeting, User $actor): Meeting
    {
        DB::transaction(function () use ($meeting, $actor) {
            $locked = Meeting::query()->whereKey($meeting->id)->lockForUpdate()->first();
            if ($locked === null || $locked->status !== MeetingStatus::Reserved) {
                throw MeetingStatusTransitionException::forCancel();
            }

            if ($locked->scheduled_at->lessThanOrEqualTo(now())) {
                throw new MeetingAlreadyStartedException;
            }

            $locked->update([
                'status' => MeetingStatus::Canceled->value,
                'canceled_by_user_id' => $actor->id,
                'canceled_at' => now(),
            ]);
            ($this->refundAction)($locked->student, $meeting->id);
        });

        // キャンセルが確定(コミット)した後に、キャンセルしていない側の当事者へ通知する
        $meeting->refresh();
        $this->notificationDispatcher->send(
            [$meeting->student, $meeting->coach],
            new MeetingCanceledNotification($meeting, $actor),
            $actor,
        );

        // コーチの Google カレンダーから予定を削除する(DB の外の処理なので、コミット後に行う)
        $this->googleCalendarService->removeMeeting($meeting);

        return $meeting;
    }
}
