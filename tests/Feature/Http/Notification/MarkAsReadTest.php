<?php

declare(strict_types=1);

namespace Tests\Feature\Http\Notification;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * `POST /notifications/{notification}/read` の検証。
 *
 * - 本人: 既読にして、通知の url(関連する業務画面)へ移動する
 * - 他人宛: 403 で、既読にならない
 * - url が無い・外部を指す場合は一覧へ戻す
 * - 既読の通知をもう一度押しても、最初の既読日時は変わらない
 */
class MarkAsReadTest extends TestCase
{
    use NotificationTestHelpers;
    use RefreshDatabase;

    public function test_owner_marks_as_read_and_is_redirected_to_related_page(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, ['url' => '/qa-board/01ABC#reply-01XYZ']);

        $response = $this->actingAs($student)->post(route('notifications.markAsRead', $notification));

        $response->assertRedirect('/qa-board/01ABC#reply-01XYZ');
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_coach_marks_own_notification_as_read(): void
    {
        $coach = User::factory()->coach()->inProgress()->create();
        $notification = $this->createNotification($coach, ['url' => '/meetings/01MEETING']);

        $this->actingAs($coach)
            ->post(route('notifications.markAsRead', $notification))
            ->assertRedirect('/meetings/01MEETING');

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_other_users_notification_is_forbidden_and_stays_unread(): void
    {
        $owner = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($owner);

        $this->actingAs($other)
            ->post(route('notifications.markAsRead', $notification))
            ->assertForbidden();

        $this->assertNull($notification->fresh()->read_at);
    }

    public function test_unknown_notification_returns_404(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)
            ->post(route('notifications.markAsRead', '00000000-0000-0000-0000-000000000000'))
            ->assertNotFound();
    }

    public function test_already_read_notification_keeps_first_read_at(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $firstReadAt = now()->subDay()->startOfSecond();
        $notification = $this->createNotification($student, readAt: $firstReadAt);

        $this->actingAs($student)->post(route('notifications.markAsRead', $notification));

        $this->assertTrue($notification->fresh()->read_at->equalTo($firstReadAt));
    }

    public function test_redirects_to_list_when_url_is_missing(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student, ['url' => null]);

        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $notification))
            ->assertRedirect(route('notifications.index'));

        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_redirects_to_list_when_url_points_outside(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $external = $this->createNotification($student, ['url' => 'https://example.com/phishing']);
        $protocolRelative = $this->createNotification($student, ['url' => '//example.com/phishing']);

        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $external))
            ->assertRedirect(route('notifications.index'));
        $this->actingAs($student)
            ->post(route('notifications.markAsRead', $protocolRelative))
            ->assertRedirect(route('notifications.index'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $notification = $this->createNotification($student);

        $this->post(route('notifications.markAsRead', $notification))->assertRedirect(route('login'));

        $this->assertNull($notification->fresh()->read_at);
    }
}
