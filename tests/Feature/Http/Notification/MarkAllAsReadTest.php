<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `POST /notifications/read-all` の検証。
 *
 * - 自分宛の未読がすべて既読になり、一覧へ戻る
 * - 他人宛の通知は既読にならない
 * - 既読済みの通知の既読日時は変わらない
 */
class MarkAllAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_marks_all_own_unread_notifications_as_read(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->createNotification($student);
        $this->createNotification($student);
        $this->createNotification($student);

        $response = $this->actingAs($student)->post(route('notifications.markAllAsRead'));

        $response->assertRedirect(route('notifications.index'));
        $response->assertSessionHas('success', 'すべての通知を既読にしました。');
        $this->assertSame(0, $student->unreadNotifications()->count());
    }

    public function test_does_not_touch_other_users_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->coach()->inProgress()->create();
        $this->createNotification($student);
        $foreign = $this->createNotification($other);

        $this->actingAs($student)->post(route('notifications.markAllAsRead'));

        $this->assertNull($foreign->fresh()->read_at);
    }

    public function test_keeps_read_at_of_already_read_notifications(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $firstReadAt = now()->subDays(3)->startOfSecond();
        $alreadyRead = $this->createNotification($student, readAt: $firstReadAt);
        $this->createNotification($student);

        $this->actingAs($student)->post(route('notifications.markAllAsRead'));

        $this->assertTrue($alreadyRead->fresh()->read_at->equalTo($firstReadAt));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->post(route('notifications.markAllAsRead'))->assertRedirect(route('login'));
    }
}
