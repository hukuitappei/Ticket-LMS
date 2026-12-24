<?php

declare(strict_types=1);

namespace App\UseCases\Meeting;

use App\Enums\MeetingStatus;
use App\Exceptions\MeetingQuota\InsufficientMeetingQuotaException;
use App\Exceptions\Mentoring\MeetingNoAvailableCoachException;
use App\Exceptions\Mentoring\MeetingOutOfAvailabilityException;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\Meeting;
use App\Models\User;
use App\Notifications\MeetingReservedNotification;
use App\Services\CoachMeetingLoadService;
use App\Services\GoogleCalendarService;
use App\Services\MeetingAvailabilityService;
use App\Services\MeetingQuotaService;
use App\Services\NotificationDispatchService;
use App\UseCases\MeetingQuota\ConsumeQuotaAction;
use Carbon\Carbon;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * 受講生の面談予約ユースケース。
 *
 * 1 つのトランザクションで、残面談回数の確認 → 枠の確認 → 空きコーチの抽出 → 過去実績最少のコーチを自動割当 →
 * reserved で作成 → 面談回数の消費 を行う。同時刻に別の受講生が先に確定させた場合は
 * UNIQUE(coach_id, scheduled_at) 違反になるので、空きコーチなし(409)に変換する。
 * 予約が確定(コミット)した後に、割り当てたコーチへ通知し、連携済のコーチなら Google カレンダーへ予定を登録する
 * (登録に失敗しても予約は成立したまま)。
 */
final class StoreAction
{
    public function __construct(
        private readonly MeetingAvailabilityService $availabilityService,
        private readonly CoachMeetingLoadService $coachLoadService,
        private readonly MeetingQuotaService $quotaService,
        private readonly ConsumeQuotaAction $consumeAction,
        private readonly NotificationDispatchService $notificationDispatcher,
        private readonly GoogleCalendarService $googleCalendarService,
    ) {}

    /**
     * @throws InsufficientMeetingQuotaException
     * @throws MeetingOutOfAvailabilityException
     * @throws MeetingNoAvailableCoachException
     */
    public function __invoke(Enrollment $enrollment, Carbon $scheduledAt, string $topic): Meeting
    {
        $student = $enrollment->user;

        $meeting = DB::transaction(function () use ($enrollment, $student, $scheduledAt, $topic) {
            if ($this->quotaService->remaining($student) < 1) {
                throw new InsufficientMeetingQuotaException;
            }

            $this->availabilityService->validateSlot($enrollment->certification, $scheduledAt);

            $candidates = $this->findAvailableCoaches($enrollment->certification, $scheduledAt);
            if ($candidates->isEmpty()) {
                throw new MeetingNoAvailableCoachException;
            }

            $coach = $this->coachLoadService->leastLoadedCoach($candidates);

            try {
                $meeting = Meeting::create([
                    'enrollment_id' => $enrollment->id,
                    'coach_id' => $coach->id,
                    'student_id' => $student->id,
                    'scheduled_at' => $scheduledAt,
                    'status' => MeetingStatus::Reserved->value,
                    'topic' => $topic,
                    'meeting_url_snapshot' => $coach->meeting_url,
                ]);
            } catch (UniqueConstraintViolationException $e) {
                // 同時刻に他受講生が先行予約した race condition: UNIQUE(coach_id, scheduled_at) で弾かれた
                throw new MeetingNoAvailableCoachException($e);
            }

            $transaction = ($this->consumeAction)($student, $meeting->id);
            $meeting->update(['meeting_quota_transaction_id' => $transaction->id]);

            return $meeting->fresh();
        });

        // 予約が確定(コミット)した後に、割り当てたコーチへ通知する
        $this->notificationDispatcher->send([$meeting->coach], new MeetingReservedNotification($meeting), $student);

        // コーチの Google カレンダーへ予定を登録する(DB の外の処理なので、コミット後に行う)
        $this->googleCalendarService->registerMeeting($meeting);

        return $meeting;
    }

    /**
     * 担当コーチ集合のうち、(1) 当該時刻に有効な availability 枠があり、
     * (2) 当該時刻に reserved / completed の Meeting を持たず、
     * (3) Google カレンダー連携済なら、その 60 分に Google の予定がないコーチ集合を返す。
     *
     * @return Collection<int, User>
     */
    private function findAvailableCoaches(Certification $certification, Carbon $scheduledAt): Collection
    {
        $time = $scheduledAt->format('H:i:s');

        $coaches = $certification->coaches()
            ->with('googleCredential')
            ->whereHas('coachAvailabilities', function ($q) use ($scheduledAt, $time) {
                $q->where('day_of_week', $scheduledAt->dayOfWeek)
                    ->where('is_active', true)
                    ->where('start_time', '<=', $time)
                    ->where('end_time', '>', $time);
            })
            ->whereDoesntHave('meetingsAsCoach', function ($q) use ($scheduledAt) {
                $q->where('scheduled_at', $scheduledAt)
                    ->whereIn('status', [MeetingStatus::Reserved->value, MeetingStatus::Completed->value]);
            })
            ->get();

        $slotEnd = $scheduledAt->copy()->addHour();
        $busyByCoach = $this->googleCalendarService->busyPeriodsByCoach($coaches, $scheduledAt, $slotEnd);

        return $coaches
            ->reject(fn (User $coach) => isset($busyByCoach[$coach->id])
                && $this->googleCalendarService->overlaps($busyByCoach[$coach->id], $scheduledAt, $slotEnd))
            ->values();
    }
}
