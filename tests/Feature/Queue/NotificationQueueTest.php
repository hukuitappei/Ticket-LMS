<?php

declare(strict_types=1);

namespace Tests\Feature\Queue;

use App\Enums\AnnouncementTargetType;
use App\Mail\InvitationMail;
use App\Models\Announcement;
use App\Models\Invitation;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use App\Notifications\ChatMessageReceivedNotification;
use App\Notifications\MeetingCanceledNotification;
use App\Notifications\MeetingReminderNotification;
use App\Notifications\MeetingReservedNotification;
use App\Notifications\QaReplyReceivedNotification;
use App\Services\NotificationDispatchService;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use RuntimeException;
use Tests\TestCase;

/**
 * 通知・メール送信のキュー化(T-A-05)の検証。
 *
 * phpunit.xml は QUEUE_CONNECTION=sync なので、キューに積まれることを確かめるテストでは
 * 接続を database(jobs テーブル)に切り替え、`queue:work --stop-when-empty` で worker を動かす。
 *
 * - 業務通知 6 種と招待メールは、commit 後にキューへ積まれ、10 秒 → 60 秒の間隔で最大 3 回試す
 * - お知らせの配信リクエストは、通知を積むだけで送らない(worker が受信者 × チャネルごとに送る)
 * - トランザクションがロールバックされたら、キューに積まれない
 * - 送信の失敗はリトライされ、上限を超えたら failed_jobs に記録され、再投入すると送られる
 */
class NotificationQueueTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['queue.default' => 'database']);
    }

    private function queuedJobCount(): int
    {
        return DB::table('jobs')->count();
    }

    private function sentMailCount(): int
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->count();
    }

    /**
     * 積まれているジョブを処理し終えたら止まる worker を、このプロセスの中で動かす。
     * テストスイート全体を 1 プロセスで流すとメモリ使用量が worker の既定の上限(128MB)を超え、
     * ジョブを処理する前に終了してしまう(終了コード 12)ので、上限を引き上げておく。
     */
    private function runWorker(): void
    {
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 4096])->assertExitCode(0)->run();
    }

    // ---------------------------------------------------------------- キュー化とリトライの設定

    /**
     * @return array<string, array{class-string}>
     */
    public static function queuedDeliveries(): array
    {
        return [
            'chat' => [ChatMessageReceivedNotification::class],
            'Q&A 回答' => [QaReplyReceivedNotification::class],
            '面談予約' => [MeetingReservedNotification::class],
            '面談キャンセル' => [MeetingCanceledNotification::class],
            '面談リマインダー' => [MeetingReminderNotification::class],
            '管理者お知らせ' => [AdminAnnouncementNotification::class],
            '招待メール' => [InvitationMail::class],
        ];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('queuedDeliveries')]
    public function test_delivery_is_queued_after_commit_and_retried_with_backoff(string $class): void
    {
        $reflection = new ReflectionClass($class);
        $this->assertTrue($reflection->implementsInterface(ShouldQueueAfterCommit::class), "{$class} は commit 後にキューへ積むはず");

        $instance = $reflection->newInstanceWithoutConstructor();
        $this->assertSame(3, $instance->tries);
        $this->assertSame([10, 60], $instance->backoff());
    }

    // ---------------------------------------------------------------- 一斉配信はキューに積むだけ

    public function test_announcement_request_only_queues_notifications_and_worker_sends_them(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        User::factory()->student()->inProgress()->count(3)->create();

        $this->actingAs($admin)->post(route('admin.announcements.store'), [
            'title' => '年末年始の運営休止について',
            'body' => '12 月 29 日から運営を休止します。',
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ])->assertSessionHas('success', 'お知らせを 3 件配信しました。');

        // リクエストの中では送らない: アプリ内通知もメールもまだ無く、3 人 × 2 チャネル分のジョブが積まれている
        $this->assertDatabaseCount('notifications', 0);
        $this->assertSame(0, $this->sentMailCount());
        $this->assertSame(6, $this->queuedJobCount());

        $this->runWorker();

        $this->assertDatabaseCount('notifications', 3);
        $this->assertSame(3, $this->sentMailCount());
        $this->assertSame(0, $this->queuedJobCount());
        // 通知 ID は積む時点で受信者ごとに決まるので、通知詳細ページの URL も正しく入る
        $notification = DB::table('notifications')->first();
        $this->assertSame('/notifications/'.$notification->id, json_decode($notification->data, true)['url']);
    }

    // ---------------------------------------------------------------- commit 後の投入

    public function test_notification_is_queued_only_after_commit(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $announcement = Announcement::factory()->create();
        $dispatcher = app(NotificationDispatchService::class);

        try {
            DB::transaction(function () use ($dispatcher, $student, $announcement): void {
                $dispatcher->send([$student], new AdminAnnouncementNotification($announcement));
                throw new RuntimeException('ロールバックさせる');
            });
        } catch (RuntimeException) {
            // ロールバック済み
        }

        $this->assertSame(0, $this->queuedJobCount(), 'ロールバックされたら積まれない');

        DB::transaction(function () use ($dispatcher, $student, $announcement): void {
            $dispatcher->send([$student], new AdminAnnouncementNotification($announcement));
            $this->assertSame(0, $this->queuedJobCount(), 'commit 前はまだ積まれない');
        });

        $this->assertSame(2, $this->queuedJobCount(), 'commit 後にアプリ内通知とメールの 2 件が積まれる');
    }

    public function test_invitation_mail_is_queued_only_after_commit(): void
    {
        $invitation = Invitation::factory()->pending()->create();

        try {
            DB::transaction(function () use ($invitation): void {
                Mail::send(new InvitationMail($invitation));
                throw new RuntimeException('ロールバックさせる');
            });
        } catch (RuntimeException) {
            // ロールバック済み
        }

        $this->assertSame(0, $this->queuedJobCount());

        DB::transaction(fn () => Mail::send(new InvitationMail($invitation)));

        $this->assertSame(1, $this->queuedJobCount());
        $this->assertSame(0, $this->sentMailCount());

        $this->runWorker();

        $this->assertSame(1, $this->sentMailCount());
    }

    // ---------------------------------------------------------------- リトライと失敗ジョブ

    public function test_failed_mail_is_retried_with_backoff_then_recorded_and_can_be_retried(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        app(NotificationDispatchService::class)->send([$student], new AdminAnnouncementNotification(Announcement::factory()->create()));

        // メールサーバーに繋がらない状態にする(アプリ内通知のジョブは成功し、メールのジョブだけが失敗する)
        config([
            'mail.default' => 'unreachable',
            'mail.mailers.unreachable' => ['transport' => 'smtp', 'host' => '127.0.0.1', 'port' => 1, 'timeout' => 1],
        ]);

        // 1 回目: 失敗して 10 秒後に再実行される
        $this->runWorker();
        $this->assertDatabaseCount('notifications', 1);
        $this->assertSame(1, $this->queuedJobCount());
        $this->assertDatabaseCount('failed_jobs', 0);

        // 9 秒後はまだ再実行されない
        $this->travel(9)->seconds();
        $this->runWorker();
        $this->assertSame(1, DB::table('jobs')->value('attempts'));

        // 10 秒後に 2 回目: 失敗して 60 秒後に再実行される
        $this->travel(1)->seconds();
        $this->runWorker();
        $this->assertSame(2, DB::table('jobs')->value('attempts'));

        // 60 秒後に 3 回目: 上限に達したので failed_jobs に記録される
        $this->travel(60)->seconds();
        $this->runWorker();
        $this->assertSame(0, $this->queuedJobCount());
        $this->assertDatabaseCount('failed_jobs', 1);

        // メールサーバーが戻ったあとに再投入すると、送られる
        config(['mail.default' => 'array']);
        $this->artisan('queue:retry', ['id' => ['all']])->assertExitCode(0)->run();
        $this->assertSame(1, $this->queuedJobCount());
        $this->assertDatabaseCount('failed_jobs', 0);

        $this->runWorker();

        $this->assertSame(1, $this->sentMailCount());
        $this->assertSame(0, $this->queuedJobCount());
    }
}
