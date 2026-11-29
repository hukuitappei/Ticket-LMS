<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EditTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_can_open_settings_page_with_own_profile(): void
    {
        $student = User::factory()->student()->inProgress()->create([
            'name' => '受講生太郎',
            'bio' => '基本情報を勉強中です。',
        ]);

        $response = $this->actingAs($student)->get(route('settings.profile.edit'));

        $response->assertOk();
        $response->assertViewIs('settings.profile');
        $response->assertViewHas('user', fn (User $user) => $user->is($student));
        $response->assertSee('受講生太郎');
        $response->assertSee('基本情報を勉強中です。');
        $response->assertSee($student->email);
    }

    public function test_coach_and_admin_can_open_settings_page(): void
    {
        foreach ([User::factory()->coach()->create(), User::factory()->admin()->create()] as $user) {
            $this->actingAs($user)->get(route('settings.profile.edit'))->assertOk();
        }
    }

    public function test_graduated_student_can_open_settings_page(): void
    {
        $graduated = User::factory()->student()->graduated()->create();

        $this->actingAs($graduated)->get(route('settings.profile.edit'))->assertOk();
    }

    public function test_meeting_url_field_is_shown_only_to_coach(): void
    {
        $coach = User::factory()->coach()->create(['meeting_url' => 'https://meet.google.com/abc-defg-hij']);
        $student = User::factory()->student()->inProgress()->create();
        $admin = User::factory()->admin()->create();

        $this->actingAs($coach)->get(route('settings.profile.edit'))
            ->assertSee('固定面談 URL')
            ->assertSee('https://meet.google.com/abc-defg-hij');

        $this->actingAs($student)->get(route('settings.profile.edit'))->assertDontSee('固定面談 URL');
        $this->actingAs($admin)->get(route('settings.profile.edit'))->assertDontSee('固定面談 URL');
    }

    public function test_password_tab_is_shown_with_tab_query(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->get(route('settings.profile.edit', ['tab' => 'password']))
            ->assertOk()
            ->assertSee('現在のパスワード');
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('settings.profile.edit'))->assertRedirect(route('login'));
    }
}
