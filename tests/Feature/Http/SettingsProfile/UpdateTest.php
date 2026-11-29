<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class UpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_update_name_and_bio(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $response = $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => '新しい名前',
            'bio' => '応用情報も目指しています。',
        ]);

        $response->assertRedirect(route('settings.profile.edit'));
        $response->assertSessionHas('success', 'プロフィールを更新しました。');
        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'name' => '新しい名前',
            'bio' => '応用情報も目指しています。',
        ]);
    }

    public function test_bio_can_be_cleared(): void
    {
        $student = User::factory()->student()->inProgress()->create(['bio' => '消す予定の自己紹介']);

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => $student->name,
            'bio' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($student->fresh()->bio);
    }

    public function test_graduated_student_can_update_profile(): void
    {
        $graduated = User::factory()->student()->graduated()->create();

        $this->actingAs($graduated)->patch(route('settings.profile.update'), [
            'name' => '修了した受講生',
        ])->assertSessionHasNoErrors();

        $this->assertSame('修了した受講生', $graduated->fresh()->name);
    }

    public function test_name_and_bio_accept_max_length(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => Str::repeat('あ', 50),
            'bio' => Str::repeat('い', 1000),
        ])->assertSessionHasNoErrors();
    }

    public function test_name_is_required_and_lengths_are_limited(): void
    {
        $student = User::factory()->student()->inProgress()->create(['name' => '元の名前']);

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => '',
        ])->assertSessionHasErrors('name');

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => Str::repeat('あ', 51),
            'bio' => Str::repeat('い', 1001),
        ])->assertSessionHasErrors(['name', 'bio']);

        $this->assertSame('元の名前', $student->fresh()->name);
    }

    public function test_email_role_and_status_are_not_changed(): void
    {
        $student = User::factory()->student()->inProgress()->create(['email' => 'me@example.com']);

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'name' => '名前',
            'email' => 'changed@example.com',
            'role' => UserRole::Admin->value,
            'status' => UserStatus::Graduated->value,
        ])->assertSessionHasNoErrors();

        $fresh = $student->fresh();
        $this->assertSame('me@example.com', $fresh->email);
        $this->assertSame(UserRole::Student, $fresh->role);
        $this->assertSame(UserStatus::InProgress, $fresh->status);
    }

    public function test_only_own_profile_is_updated(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $other = User::factory()->student()->inProgress()->create(['name' => '他の受講生']);

        $this->actingAs($student)->patch(route('settings.profile.update'), [
            'id' => $other->id,
            'name' => '書き換え',
        ]);

        $this->assertSame('他の受講生', $other->fresh()->name);
        $this->assertSame('書き換え', $student->fresh()->name);
    }

    public function test_coach_can_update_meeting_url(): void
    {
        $coach = User::factory()->coach()->create();

        $this->actingAs($coach)->patch(route('settings.profile.update'), [
            'name' => $coach->name,
            'meeting_url' => 'https://zoom.us/j/1234567890',
        ])->assertSessionHasNoErrors();

        $this->assertSame('https://zoom.us/j/1234567890', $coach->fresh()->meeting_url);
    }

    public function test_coach_can_clear_meeting_url(): void
    {
        $coach = User::factory()->coach()->create(['meeting_url' => 'https://meet.google.com/abc-defg-hij']);

        $this->actingAs($coach)->patch(route('settings.profile.update'), [
            'name' => $coach->name,
            'meeting_url' => '',
        ])->assertSessionHasNoErrors();

        $this->assertNull($coach->fresh()->meeting_url);
    }

    public function test_meeting_url_must_be_http_or_https_url_within_500_chars(): void
    {
        $coach = User::factory()->coach()->create();

        foreach (['abc', 'javascript:alert(1)', 'ftp://example.com/room', 'https://example.com/'.Str::repeat('a', 481)] as $invalid) {
            $this->actingAs($coach)->patch(route('settings.profile.update'), [
                'name' => $coach->name,
                'meeting_url' => $invalid,
            ])->assertSessionHasErrors('meeting_url');
        }

        $this->actingAs($coach)->patch(route('settings.profile.update'), [
            'name' => $coach->name,
            'meeting_url' => 'https://example.com/'.Str::repeat('a', 480),
        ])->assertSessionHasNoErrors();
    }

    public function test_student_and_admin_cannot_set_meeting_url(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->create();

        foreach ([$student, $admin] as $user) {
            $this->actingAs($user)->patch(route('settings.profile.update'), [
                'name' => $user->name,
                'meeting_url' => 'https://meet.google.com/abc-defg-hij',
            ])->assertSessionHasNoErrors();

            $this->assertNull($user->fresh()->meeting_url);
        }
    }

    public function test_guest_cannot_update(): void
    {
        $this->patch(route('settings.profile.update'), ['name' => 'x'])->assertRedirect(route('login'));
    }
}
