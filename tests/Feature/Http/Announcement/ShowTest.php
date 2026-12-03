<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Announcement;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /admin/announcements/{announcement}`(配信済みお知らせの詳細)の検証。
 *
 * - admin だけが開ける
 * - タイトル・本文・配信件数・配信者が出る
 * - 編集・削除のルートはない(配信は不可逆)
 */
class ShowTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_sees_announcement_detail(): void
    {
        $admin = User::factory()->admin()->inProgress()->create(['name' => '管理者A']);
        $announcement = Announcement::factory()->create([
            'title' => 'メンテナンスのお知らせ',
            'body' => "1 行目\n2 行目",
            'dispatched_count' => 8,
            'created_by_user_id' => $admin->id,
        ]);

        $response = $this->actingAs($admin)->get(route('admin.announcements.show', $announcement));

        $response->assertOk();
        $response->assertViewIs('announcement.management.show');
        $response->assertSee('メンテナンスのお知らせ');
        $response->assertSee("1 行目\n2 行目", false);
        $response->assertSee('8 件');
        $response->assertSee('管理者A');
    }

    public function test_coach_and_student_are_forbidden(): void
    {
        $announcement = Announcement::factory()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($coach)->get(route('admin.announcements.show', $announcement))->assertForbidden();
        $this->actingAs($student)->get(route('admin.announcements.show', $announcement))->assertForbidden();
    }

    public function test_unknown_announcement_returns_404(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)
            ->get(route('admin.announcements.show', '01JZZZZZZZZZZZZZZZZZZZZZZZ'))
            ->assertNotFound();
    }

    public function test_edit_update_and_delete_routes_do_not_exist(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();
        $announcement = Announcement::factory()->create();

        $this->assertFalse(app('router')->has('admin.announcements.edit'));
        $this->assertFalse(app('router')->has('admin.announcements.update'));
        $this->assertFalse(app('router')->has('admin.announcements.destroy'));

        $this->actingAs($admin)
            ->delete('/admin/announcements/'.$announcement->id)
            ->assertStatus(405);
        $this->assertDatabaseHas('announcements', ['id' => $announcement->id]);
    }
}
