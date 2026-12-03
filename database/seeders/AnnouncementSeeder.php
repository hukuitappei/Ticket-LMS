<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\AnnouncementTargetType;
use App\Enums\EnrollmentStatus;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\Services\AnnouncementRecipientService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * 管理者お知らせ(S-B-08)のデモデータシーダー。
 *
 * - 配信対象の 3 種類(全受講生 / 資格指定 / ユーザー指定)を 1 件ずつ、管理者(admin@)が配信した記録として入れる。
 * - 各お知らせの受信者(配信時と同じ AnnouncementRecipientService で求める)に、未読の通知を入れる。受講生花子(student@)には 3 件とも届く。
 * - メールは送らない(本物の Notification クラスで data だけ組み立てて、notifications テーブルに直接入れる)。
 *
 * 依存: UserSeeder / CertificationSeeder / EnrollmentSeeder の後に走る前提。
 */
final class AnnouncementSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::query()->where('email', 'admin@certify-lms.test')->first();
        $student = User::query()->where('email', 'student@certify-lms.test')->first();

        if ($admin === null || $student === null) {
            $this->command?->warn('AnnouncementSeeder: 固定の管理者・受講生が存在しません。スキップします。');

            return;
        }

        // 受講生花子が学習中の資格のうち、学習中の受講生がいちばん多い資格を「資格指定」の対象にする
        $certification = Certification::query()
            ->whereHas('enrollments', fn (Builder $q) => $q
                ->where('user_id', $student->id)
                ->where('status', EnrollmentStatus::Learning->value))
            ->withCount(['enrollments' => fn (Builder $q) => $q->where('status', EnrollmentStatus::Learning->value)])
            ->orderByDesc('enrollments_count')
            ->first();

        $this->dispatch(
            $admin,
            AnnouncementTargetType::AllStudents,
            '年末年始の運営休止について',
            "いつも Certify LMS をご利用いただきありがとうございます。\n\n12 月 29 日(火)から 1 月 3 日(日)まで、運営チームの対応を休止します。\nこの期間の chat・質問掲示板への回答は、1 月 4 日(月)以降に順次行います。\n\n教材・演習・模試は期間中もご利用いただけます。",
            Carbon::now()->subDays(6),
        );

        if ($certification !== null) {
            $this->dispatch(
                $admin,
                AnnouncementTargetType::Certification,
                "{$certification->name} の教材を更新しました",
                "{$certification->name} の教材の一部を、最新の出題範囲に合わせて更新しました。\n\n更新したセクションは、学習画面で「更新あり」と表示されます。\nすでに読み終えたセクションも、一度見直しておくことをおすすめします。",
                Carbon::now()->subDays(2),
                certification: $certification,
            );
        }

        $this->dispatch(
            $admin,
            AnnouncementTargetType::User,
            '学習の進み具合についてのご連絡',
            "{$student->name} さん\n\n最近の学習時間が目標を下回っているようです。\n予定の調整が必要であれば、面談予約からお気軽にご相談ください。",
            Carbon::now()->subMinutes(30),
            user: $student,
        );
    }

    private function dispatch(
        User $admin,
        AnnouncementTargetType $targetType,
        string $title,
        string $body,
        Carbon $dispatchedAt,
        ?Certification $certification = null,
        ?User $user = null,
    ): void {
        $recipients = app(AnnouncementRecipientService::class)->resolve($targetType, $certification?->id, $user?->id);

        // created_at を配信日時にそろえるため forceCreate(created_at は fillable にしていない)
        $announcement = Announcement::query()->forceCreate([
            'title' => $title,
            'body' => $body,
            'target_type' => $targetType,
            'target_certification_id' => $certification?->id,
            'target_user_id' => $user?->id,
            'created_by_user_id' => $admin->id,
            'dispatched_count' => $recipients->count(),
            'dispatched_at' => $dispatchedAt,
            'created_at' => $dispatchedAt,
            'updated_at' => $dispatchedAt,
        ]);

        foreach ($recipients as $recipient) {
            $notification = new AdminAnnouncementNotification($announcement);
            // 本番の送信では Laravel が採番する ID を、ここでは自分で振る(url が通知詳細ページを指すため)
            $notification->id = (string) Str::uuid();

            $recipient->notifications()->create([
                'id' => $notification->id,
                'type' => $notification::class,
                'data' => $notification->toArray($recipient),
                'read_at' => null,
                'created_at' => $dispatchedAt,
                'updated_at' => $dispatchedAt,
            ]);
        }
    }
}
