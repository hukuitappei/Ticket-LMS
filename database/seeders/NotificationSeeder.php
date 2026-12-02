<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\ChatMessage;
use App\Models\Meeting;
use App\Models\QaReply;
use App\Models\User;
use App\Notifications\BusinessNotification;
use App\Notifications\ChatMessageReceivedNotification;
use App\Notifications\MeetingCanceledNotification;
use App\Notifications\MeetingReservedNotification;
use App\Notifications\QaReplyReceivedNotification;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 通知基盤(S-B-04)のデモデータシーダー。
 *
 * - 固定の受講生(student@)に 25 件、固定のコーチ(coach@)に 15 件入れる。1 ページ 20 件なので受講生側でページ送りを確認できる。
 * - 種別を混ぜる(受講生: chat / Q&A 回答 / 面談キャンセル、コーチ: chat / 面談予約 / 面談キャンセル)。
 *   中身は既存の chat メッセージ・回答・面談から作るので、行をクリックすると実在の画面に移動する。
 * - 新しいほうの数件と、3 件に 1 件を未読にして、既読・未読を混在させる。
 * - メールは送らない(本物の Notification クラスで data だけ組み立てて、notifications テーブルに直接入れる)。
 *
 * 依存: UserSeeder / MentoringSeeder / ChatSeeder / QaBoardSeeder の後に走る前提。
 */
final class NotificationSeeder extends Seeder
{
    private const STUDENT_COUNT = 25;

    private const COACH_COUNT = 15;

    public function run(): void
    {
        $student = User::query()->where('email', 'student@certify-lms.test')->first();
        $coach = User::query()->where('email', 'coach@certify-lms.test')->first();

        if ($student === null || $coach === null) {
            $this->command?->warn('NotificationSeeder: 固定の受講生・コーチが存在しません。スキップします。');

            return;
        }

        $this->seedFor($student, $this->studentSources($student), self::STUDENT_COUNT);
        $this->seedFor($coach, $this->coachSources($coach), self::COACH_COUNT);
    }

    /**
     * 受講生宛: コーチからの chat / 自分の質問への回答 / コーチによる面談キャンセル。
     *
     * @return array<int, BusinessNotification>
     */
    private function studentSources(User $student): array
    {
        $chatMessages = ChatMessage::query()
            ->whereHas('chatRoom.members', fn ($q) => $q->where('user_id', $student->id))
            ->where('sender_user_id', '!=', $student->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (ChatMessage $message) => new ChatMessageReceivedNotification($message));

        $replies = QaReply::query()
            ->whereHas('thread', fn ($q) => $q->where('user_id', $student->id))
            ->where('user_id', '!=', $student->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (QaReply $reply) => new QaReplyReceivedNotification($reply));

        $meetings = Meeting::query()
            ->where('student_id', $student->id)
            ->with('coach')
            ->latest('scheduled_at')
            ->limit(5)
            ->get()
            ->map(fn (Meeting $meeting) => new MeetingCanceledNotification($meeting, $meeting->coach));

        return $this->interleave([$chatMessages->all(), $replies->all(), $meetings->all()]);
    }

    /**
     * コーチ宛: 受講生からの chat / 面談予約 / 受講生による面談キャンセル。
     *
     * @return array<int, BusinessNotification>
     */
    private function coachSources(User $coach): array
    {
        $chatMessages = ChatMessage::query()
            ->whereHas('chatRoom.members', fn ($q) => $q->where('user_id', $coach->id))
            ->where('sender_user_id', '!=', $coach->id)
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn (ChatMessage $message) => new ChatMessageReceivedNotification($message));

        $meetings = Meeting::query()
            ->where('coach_id', $coach->id)
            ->with('student')
            ->latest('scheduled_at')
            ->limit(10)
            ->get();

        $reserved = $meetings->map(fn (Meeting $meeting) => new MeetingReservedNotification($meeting));
        $canceled = $meetings->take(3)->map(fn (Meeting $meeting) => new MeetingCanceledNotification($meeting, $meeting->student));

        return $this->interleave([$chatMessages->all(), $reserved->all(), $canceled->all()]);
    }

    /**
     * 種別が偏らないよう、各種別から 1 件ずつ順番に取り出して並べる。
     *
     * @param array<int, array<int, BusinessNotification>> $groups
     *
     * @return array<int, BusinessNotification>
     */
    private function interleave(array $groups): array
    {
        $result = [];
        $max = max(array_map('count', $groups) ?: [0]);

        for ($i = 0; $i < $max; $i++) {
            foreach ($groups as $group) {
                if (isset($group[$i])) {
                    $result[] = $group[$i];
                }
            }
        }

        return $result;
    }

    /**
     * @param array<int, BusinessNotification> $sources
     */
    private function seedFor(User $user, array $sources, int $count): void
    {
        if ($sources === []) {
            $this->command?->warn("NotificationSeeder: {$user->email} の通知の元データがありません。スキップします。");

            return;
        }

        for ($i = 0; $i < $count; $i++) {
            $notification = $sources[$i % count($sources)];
            // 0 番目が最新。約 5 時間ずつさかのぼる
            $createdAt = Carbon::now()->subHours($i * 5 + 1)->subMinutes(($i * 13) % 60);
            $isUnread = $i < 4 || $i % 3 === 0;

            $user->notifications()->create([
                'id' => (string) Str::uuid(),
                'type' => $notification::class,
                'data' => $notification->toArray($user),
                'read_at' => $isUnread ? null : $createdAt->copy()->addMinutes(30),
                'created_at' => $createdAt,
                'updated_at' => $createdAt,
            ]);
        }
    }
}
