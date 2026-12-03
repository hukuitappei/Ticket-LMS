<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `GET /notifications/{notification}`(通知詳細ページ)の検証。
 *
 * - 宛先本人だけが開ける(他人宛は 403、存在しない ID は 404、未ログインはログイン画面へ)
 * - 本文の全文が出る(運営からのお知らせ)
 * - 開いたら既読になる。既読の通知は最初の既読日時のまま
 * - 卒業した受講生も開ける
 */
class ShowTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    /**
     * @return array<string, string>
     */
    private function announcementData(): array
    {
        return [
            'notification_type' => 'admin_announcement',
            'title' => '年末年始の運営休止について',
            'message' => '12 月 29 日から運営を休止します。',
            'body' => "12 月 29 日から運営を休止します。\n期間中の回答は 1 月 4 日以降になります。",
        ];
    }

    public function test_owner_sees_full_body_and_notification_is_marked_as_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, $this->announcementData());

        $response = $this->actingAs($student)->get(route('notifications.show', $notification));

        $response->assertOk();
        $response->assertViewIs('notifications.show');
        $response->assertSee('年末年始の運営休止について');
        $response->assertSee('運営からのお知らせ');
        $response->assertSee("12 月 29 日から運営を休止します。\n期間中の回答は 1 月 4 日以降になります。", false);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_read_at_is_not_overwritten(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $readAt = now()->subDay()->startOfSecond();
        $notification = $this->createNotification($student, $this->announcementData(), readAt: $readAt);

        $this->actingAs($student)->get(route('notifications.show', $notification))->assertOk();

        $this->assertTrue($notification->fresh()->read_at->equalTo($readAt));
    }

    public function test_other_users_notification_is_forbidden_and_stays_unread(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($owner, $this->announcementData());

        $this->actingAs($other)->get(route('notifications.show', $notification))->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_unknown_notification_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->get(route('notifications.show', '9b1deb4d-3b7d-4bad-9bdd-2b0d7b3dcb6d'))
            ->assertNotFound();
    }

    public function test_graduated_student_can_open(): void
    {
        $student = User::factory()->student()->graduated()->create();
        $notification = $this->createNotification($student, $this->announcementData());

        $this->actingAs($student)->get(route('notifications.show', $notification))->assertOk();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, $this->announcementData());

        $this->get(route('notifications.show', $notification))->assertRedirect(route('login'));
    }

    public function test_clicking_announcement_row_redirects_to_detail_page(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, $this->announcementData());
        $notification->forceFill(['data' => [...$notification->data, 'url' => '/notifications/'.$notification->id]])->save();

        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $notification))
            ->assertRedirect('/notifications/'.$notification->id);
    }
}
