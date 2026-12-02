<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /notifications` の検証。
 *
 * - 未ログインはログイン画面へ
 * - 自分宛の通知だけが新着順で出る(他人宛は出ない)
 * - 「未読のみ」タブ / 未読件数 / 20 件ずつのページネーション
 * - 卒業した受講生・管理者も開ける(active-learning を付けていない)
 */
class IndexTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('notifications.index'))->assertRedirect(route('login'));
    }

    public function test_student_sees_only_own_notifications_newest_first(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $old = $this->createNotification($student, ['title' => '古い通知'], createdAt: now()->subDays(2));
        $new = $this->createNotification($student, ['title' => '新しい通知'], createdAt: now()->subHour());
        $foreign = $this->createNotification($other, ['title' => '他人宛の通知']);

        $response = $this->actingAs($student)->get(route('notifications.index'));

        $response->assertOk();
        $response->assertViewIs('notifications.index');
        $response->assertViewHas('tab', 'all');
        $response->assertViewHas('notifications', fn ($notifications) => $notifications->pluck('id')->all() === [$new->id, $old->id]);
        $response->assertSeeInOrder(['新しい通知', '古い通知']);
        $response->assertDontSee('他人宛の通知');
    }

    public function test_coach_sees_own_notifications(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $this->createNotification($coach, ['title' => 'コーチ宛の通知']);

        $this->actingAs($coach)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('コーチ宛の通知');
    }

    public function test_unread_tab_shows_only_unread_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $unread = $this->createNotification($student, ['title' => '未読の通知']);
        $this->createNotification($student, ['title' => '既読の通知'], readAt: now());

        $response = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unread']));

        $response->assertOk();
        $response->assertViewHas('tab', 'unread');
        $response->assertViewHas('notifications', fn ($notifications) => $notifications->pluck('id')->all() === [$unread->id]);
        $response->assertSee('未読の通知');
        $response->assertDontSee('既読の通知');
    }

    public function test_unknown_tab_falls_back_to_all(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->createNotification($student);
        $this->createNotification($student, readAt: now());

        $response = $this->actingAs($student)->get(route('notifications.index', ['tab' => 'unknown']));

        $response->assertOk();
        $response->assertViewHas('tab', 'all');
        $response->assertViewHas('notifications', fn ($notifications) => $notifications->total() === 2);
    }

    public function test_unread_count_counts_all_own_unread_regardless_of_tab(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $this->createNotification($student);
        $this->createNotification($student);
        $this->createNotification($student, readAt: now());
        $this->createNotification($other);

        $response = $this->actingAs($student)->get(route('notifications.index'));

        $response->assertViewHas('unreadCount', 2);
        $response->assertSee('全件既読にする');
    }

    public function test_mark_all_button_is_hidden_when_no_unread(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->createNotification($student, readAt: now());

        $this->actingAs($student)
            ->get(route('notifications.index'))
            ->assertViewHas('unreadCount', 0)
            ->assertSee('未読の通知はありません。')
            ->assertDontSee('全件既読にする');
    }

    public function test_paginates_twenty_per_page(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        for ($i = 0; $i < 21; $i++) {
            $this->createNotification($student, createdAt: now()->subMinutes($i));
        }

        $this->actingAs($student)
            ->get(route('notifications.index'))
            ->assertViewHas('notifications', fn ($notifications) => $notifications->count() === 20 && $notifications->total() === 21);

        $this->actingAs($student)
            ->get(route('notifications.index', ['page' => 2]))
            ->assertViewHas('notifications', fn ($notifications) => $notifications->count() === 1);
    }

    public function test_empty_state_when_no_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('通知はありません');
    }

    public function test_graduated_student_can_still_open_list(): void
    {
        $graduated = User::factory()->student()->graduated()->create();
        $this->createNotification($graduated, ['title' => '卒業前の通知']);

        $this->actingAs($graduated)
            ->get(route('notifications.index'))
            ->assertOk()
            ->assertSee('卒業前の通知');
    }

    public function test_admin_can_open_list(): void
    {
        $admin = User::factory()->admin()->inProgress()->create();

        $this->actingAs($admin)->get(route('notifications.index'))->assertOk();
    }
}
