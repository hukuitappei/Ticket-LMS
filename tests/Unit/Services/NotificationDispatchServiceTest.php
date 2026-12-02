<?php

declare(strict_types=1);

namespace Tests\Unit\Services;

use App\Models\User;
use App\Services\NotificationDispatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * 通知の受信対象の絞り込み(NotificationDispatchService)の検証。
 *
 * 受信対象は受講中(in_progress)の受講生・コーチだけ。管理者・招待中・卒業・退会・論理削除済み・操作した本人は除く。
 */
class NotificationDispatchServiceTest extends TestCase
{
    use RefreshDatabase;

    private NotificationDispatchService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new NotificationDispatchService;
    }

    public function test_in_progress_student_and_coach_can_receive(): void
    {
        $this->assertTrue($this->service->canReceive(User::factory()->student()->inProgress()->make()));
        $this->assertTrue($this->service->canReceive(User::factory()->coach()->inProgress()->make()));
    }

    public function test_admin_cannot_receive(): void
    {
        $this->assertFalse($this->service->canReceive(User::factory()->admin()->inProgress()->make()));
    }

    public function test_users_not_in_progress_cannot_receive(): void
    {
        $this->assertFalse($this->service->canReceive(User::factory()->student()->invited()->make()));
        $this->assertFalse($this->service->canReceive(User::factory()->student()->graduated()->make()));
        $this->assertFalse($this->service->canReceive(User::factory()->student()->withdrawn()->make()));
    }

    public function test_soft_deleted_user_cannot_receive(): void
    {
        $user = User::factory()->coach()->inProgress()->create();
        $user->delete();

        $this->assertFalse($this->service->canReceive($user));
    }

    public function test_filter_recipients_excludes_actor_nulls_and_duplicates(): void
    {
        $actor = User::factory()->student()->inProgress()->create();
        $coach = User::factory()->coach()->inProgress()->create();
        $admin = User::factory()->admin()->inProgress()->create();

        $result = $this->service->filterRecipients([$actor, $coach, $coach, null, $admin], $actor);

        $this->assertSame([$coach->id], $result->pluck('id')->all());
    }
}
