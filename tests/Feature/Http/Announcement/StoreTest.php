<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\Enrollment;
use App\Models\User;
use App\Notifications\AdminAnnouncementNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * `POST /admin/announcements`(お知らせの配信)の検証。
 *
 * - 全受講生 / 資格指定 / ユーザー指定 それぞれで、対象の受講生にだけ届く
 * - 受講中の受講生以外(卒業・退会・招待中、コーチ・管理者)には届かない
 * - 配信記録(配信件数・配信日時・配信者)が残り、詳細画面へ移動する
 * - 通知の中身(本文の全文、遷移先は通知詳細ページ)とメール
 * - 対象が 0 人のときも、配信件数 0 で配信記録(配信日時)を残す。通知は送らない
 * - 資格指定は、公開状態を問わず存在する資格を選べる(アーカイブ済み・下書きでも、学習中の受講生には届く)
 * - 入力の検証、admin 以外は 403
 */
class StoreTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->inProgress()->create();
    }

    /**
     * @param array<string, mixed> $overrides
     *
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'title' => '年末年始の運営休止について',
            'body' => "12 月 29 日から運営を休止します。\nよろしくお願いします。",
            'target_type' => AnnouncementTargetType::AllStudents->value,
        ], $overrides);
    }

    // ---------------------------------------------------------------- 配信対象

    public function test_all_students_target_sends_to_in_progress_students_only(): void
    {
        Notification::fake();
        $student1 = User::factory()->student()->inProgress()->create();
        $student2 = User::factory()->student()->inProgress()->create();
        $graduated = User::factory()->student()->graduated()->create();
        $withdrawn = User::factory()->student()->withdrawn()->create();
        $invited = User::factory()->student()->invited()->create();
        $deleted = User::factory()->student()->inProgress()->create();
        $deleted->delete();
        $coach = User::factory()->coach()->inProgress()->create();
        $otherAdmin = User::factory()->admin()->inProgress()->create();

        $response = $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload());

        $announcement = Announcement::query()->sole();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを 2 件配信しました。');
        Notification::assertSentTo([$student1, $student2], AdminAnnouncementNotification::class);
        Notification::assertNotSentTo(
            [$graduated, $withdrawn, $invited, $deleted, $coach, $otherAdmin, $this->admin],
            AdminAnnouncementNotification::class,
        );
        Notification::assertCount(2);
    }

    public function test_certification_target_sends_to_learning_students_of_the_certification(): void
    {
        Notification::fake();
        $certification = Certification::factory()->published()->create();
        $learning = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($learning)->for($certification)->learning()->create();
        $passed = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($passed)->for($certification)->passed()->create();
        $failed = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($failed)->for($certification)->failed()->create();
        $otherCertification = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($otherCertification)->learning()->create();
        $graduated = User::factory()->student()->graduated()->create();
        Enrollment::factory()->for($graduated)->for($certification)->learning()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
        ]))->assertSessionHasNoErrors();

        Notification::assertSentTo($learning, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo([$passed, $failed, $otherCertification, $graduated], AdminAnnouncementNotification::class);
        $this->assertDatabaseHas('announcements', [
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
            'target_user_id' => null,
            'dispatched_count' => 1,
        ]);
    }

    public function test_user_target_sends_to_the_selected_student_only(): void
    {
        Notification::fake();
        $target = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $target->id,
        ]))->assertSessionHasNoErrors();

        Notification::assertSentTo($target, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($other, AdminAnnouncementNotification::class);
        $this->assertDatabaseHas('announcements', [
            'target_type' => AnnouncementTargetType::User->value,
            'target_certification_id' => null,
            'target_user_id' => $target->id,
            'dispatched_count' => 1,
        ]);
    }

    public function test_unrelated_select_values_are_ignored_for_other_target_types(): void
    {
        Notification::fake();
        $certification = Certification::factory()->published()->create();
        $student = User::factory()->student()->inProgress()->create();

        // 全受講生を選んだまま、資格・受講生のセレクトにも値が残っている
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_certification_id' => $certification->id,
            'target_user_id' => $student->id,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('announcements', [
            'target_type' => AnnouncementTargetType::AllStudents->value,
            'target_certification_id' => null,
            'target_user_id' => null,
        ]);
    }

    // ---------------------------------------------------------------- 配信記録と通知の中身

    public function test_records_dispatch_and_stores_notification_with_full_body(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 2)->setTime(10, 0));
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload());

        $announcement = Announcement::query()->sole();
        $this->assertSame('年末年始の運営休止について', $announcement->title);
        $this->assertSame(1, $announcement->dispatched_count);
        $this->assertSame('2026-12-02 10:00:00', $announcement->dispatched_at->format('Y-m-d H:i:s'));
        $this->assertSame($this->admin->id, $announcement->created_by_user_id);

        /** @var DatabaseNotification $notification */
        $notification = $student->notifications()->sole();
        $this->assertSame(AdminAnnouncementNotification::class, $notification->type);
        $this->assertNull($notification->read_at);
        $this->assertSame('admin_announcement', $notification->data['notification_type']);
        $this->assertSame('年末年始の運営休止について', $notification->data['title']);
        $this->assertSame("12 月 29 日から運営を休止します。\nよろしくお願いします。", $notification->data['body']);
        $this->assertSame($announcement->id, $notification->data['announcement_id']);
        // 遷移先は、この通知自身の詳細ページ
        $this->assertSame('/notifications/'.$notification->id, $notification->data['url']);
    }

    public function test_mail_contains_title_body_and_link_to_notification_page(): void
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '受講生A']);
        $announcement = Announcement::factory()->create([
            'title' => 'メンテナンスのお知らせ',
            'body' => "1 行目の本文\n2 行目の本文",
        ]);
        $notification = new AdminAnnouncementNotification($announcement);
        $notification->id = '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d';

        $mail = $notification->toMail($student);

        $this->assertSame('【Certify LMS】メンテナンスのお知らせ', $mail->subject);
        $this->assertSame('受講生A さん', $mail->greeting);
        $this->assertContains('1 行目の本文', $mail->introLines);
        $this->assertContains('2 行目の本文', $mail->introLines);
        $this->assertSame(url('/notifications/9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'), $mail->actionUrl);
    }

    public function test_notification_is_sent_via_database_and_mail(): void
    {
        Notification::fake();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload());

        Notification::assertSentTo(
            $student,
            AdminAnnouncementNotification::class,
            fn (AdminAnnouncementNotification $n, array $channels) => $channels === ['database', 'mail'],
        );
    }

    // ---------------------------------------------------------------- 対象 0 人

    public function test_no_recipients_records_announcement_with_zero_dispatched_count(): void
    {
        Notification::fake();
        $this->travelTo(now()->setDate(2026, 12, 7)->setTime(15, 0));
        $certification = Certification::factory()->published()->create();
        // 合格済みの受講生だけ(学習中の受講生がいない)
        Enrollment::factory()->for(User::factory()->student()->inProgress())->for($certification)->passed()->create();

        $response = $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
        ]));

        $announcement = Announcement::query()->sole();
        $response->assertRedirect(route('admin.announcements.show', $announcement));
        $response->assertSessionHas('success', 'お知らせを 0 件配信しました。');
        $this->assertSame(0, $announcement->dispatched_count);
        $this->assertSame('2026-12-07 15:00:00', $announcement->dispatched_at->format('Y-m-d H:i:s'));
        $this->assertSame($certification->id, $announcement->target_certification_id);
        $this->assertSame($this->admin->id, $announcement->created_by_user_id);
        Notification::assertNothingSent();
    }

    public function test_all_students_target_with_no_in_progress_students_records_zero(): void
    {
        Notification::fake();
        User::factory()->student()->graduated()->create();
        User::factory()->coach()->inProgress()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload())
            ->assertSessionHasNoErrors();

        $this->assertSame(0, Announcement::query()->sole()->dispatched_count);
        Notification::assertNothingSent();
    }

    // ---------------------------------------------------------------- 公開していない資格

    public function test_archived_and_draft_certifications_can_be_targeted(): void
    {
        Notification::fake();
        $archived = Certification::factory()->archived()->create();
        $learning = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($learning)->for($archived)->learning()->create();
        $passed = User::factory()->student()->inProgress()->create();
        Enrollment::factory()->for($passed)->for($archived)->passed()->create();
        $draft = Certification::factory()->draft()->create();

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $archived->id,
        ]))->assertSessionHasNoErrors();

        // アーカイブ済みの資格でも、その資格を学習中の受講生には届く
        Notification::assertSentTo($learning, AdminAnnouncementNotification::class);
        Notification::assertNotSentTo($passed, AdminAnnouncementNotification::class);
        $this->assertDatabaseHas('announcements', [
            'target_certification_id' => $archived->id,
            'dispatched_count' => 1,
        ]);

        $this->actingAs($this->admin)->post(route('admin.announcements.store'), $this->payload([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $draft->id,
        ]))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('announcements', [
            'target_certification_id' => $draft->id,
            'dispatched_count' => 0,
        ]);
    }

    // ---------------------------------------------------------------- 入力の検証

    public function test_title_body_and_target_type_are_required(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), [])
            ->assertSessionHasErrors(['title', 'body', 'target_type']);

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_title_and_body_max_length(): void
    {
        User::factory()->student()->inProgress()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload([
                'title' => str_repeat('あ', 201),
                'body' => str_repeat('あ', 5001),
            ]))
            ->assertSessionHasErrors(['title', 'body']);

        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload([
                'title' => str_repeat('あ', 200),
                'body' => str_repeat('あ', 5000),
            ]))
            ->assertSessionHasNoErrors();
    }

    public function test_unknown_target_type_is_rejected(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload(['target_type' => 'coaches']))
            ->assertSessionHasErrors('target_type');
    }

    public function test_certification_is_required_and_must_exist_for_certification_target(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload([
                'target_type' => AnnouncementTargetType::Certification->value,
            ]))
            ->assertSessionHasErrors('target_certification_id');

        // 存在しない資格
        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload([
                'target_type' => AnnouncementTargetType::Certification->value,
                'target_certification_id' => (string) Str::ulid(),
            ]))
            ->assertSessionHasErrors('target_certification_id');

        $this->assertDatabaseCount('announcements', 0);
    }

    public function test_user_is_required_and_must_be_in_progress_student_for_user_target(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $coach = User::factory()->coach()->inProgress()->create();

        $this->actingAs($this->admin)
            ->post(route('admin.announcements.store'), $this->payload([
                'target_type' => AnnouncementTargetType::User->value,
            ]))
            ->assertSessionHasErrors('target_user_id');

        foreach ([$graduated, $coach] as $user) {
            $this->actingAs($this->admin)
                ->post(route('admin.announcements.store'), $this->payload([
                    'target_type' => AnnouncementTargetType::User->value,
                    'target_user_id' => $user->id,
                ]))
                ->assertSessionHasErrors('target_user_id');
        }

        $this->assertDatabaseCount('announcements', 0);
    }

    // ---------------------------------------------------------------- 認可

    public function test_coach_and_student_are_forbidden(): void
    {
        Notification::fake();
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($coach)->post(route('admin.announcements.store'), $this->payload())->assertForbidden();
        $this->actingAs($student)->post(route('admin.announcements.store'), $this->payload())->assertForbidden();

        $this->assertDatabaseCount('announcements', 0);
        Notification::assertNothingSent();
    }
}
