<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Models\Announcement;
use App\Models\Certification;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /admin/announcements`(配信履歴の一覧)の検証。
 *
 * - admin だけが開ける(コーチ・受講生は 403、未ログインはログイン画面へ)
 * - 配信日時の新しい順、20 件ずつ
 * - 対象の種類・対象名・配信件数・配信者が出る
 */
class IndexTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.announcements.index'))->assertRedirect(route('login'));
    }

    public function test_coach_and_student_are_forbidden(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($coach)->get(route('admin.announcements.index'))->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.index'))->assertForbidden();
    }

    public function test_admin_sees_announcements_newest_first(): void
    {
        $admin = User::factory()->admin()->inProgress()->create(['name' => '管理者A']);
        Announcement::factory()->create([
            'title' => '古いお知らせ',
            'created_by_user_id' => $admin->id,
            'dispatched_at' => now()->subDays(3),
        ]);
        Announcement::factory()->create([
            'title' => '新しいお知らせ',
            'created_by_user_id' => $admin->id,
            'dispatched_at' => now()->subHour(),
        ]);

        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        $response->assertOk();
        $response->assertViewIs('announcement.management.index');
        $response->assertSeeInOrder(['新しいお知らせ', '古いお知らせ']);
        $response->assertSee('管理者A');
    }

    public function test_target_name_and_dispatched_count_are_shown(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $certification = Certification::factory()->published()->create(['name' => '対象の資格']);
        $student = User::factory()->student()->inProgress()->create(['name' => '対象の受講生']);
        Announcement::factory()->create([
            'target_type' => AnnouncementTargetType::Certification->value,
            'target_certification_id' => $certification->id,
            'dispatched_count' => 12,
            'created_by_user_id' => $admin->id,
        ]);
        Announcement::factory()->create([
            'target_type' => AnnouncementTargetType::User->value,
            'target_user_id' => $student->id,
            'dispatched_count' => 1,
            'created_by_user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        $response->assertSee('資格指定');
        $response->assertSee('対象の資格');
        $response->assertSee('ユーザー指定');
        $response->assertSee('対象の受講生');
        $response->assertSee('12');
    }

    public function test_paginates_by_20(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        Announcement::factory()->count(21)->create(['created_by_user_id' => $admin->id]);

        $response = $this->actingAs($admin)->get(route('admin.announcements.index'));

        $this->assertCount(20, $response->viewData('announcements')->items());
        $this->assertSame(21, $response->viewData('announcements')->total());
    }

    public function test_empty_state_is_shown_when_no_announcements(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)
            ->get(route('admin.announcements.index'))
            ->assertOk()
            ->assertSee('まだ配信履歴がありません');
    }
}
