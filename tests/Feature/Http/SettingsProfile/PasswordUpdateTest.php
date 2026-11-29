<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordUpdateTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_change_password_with_current_password(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $response = $this->actingAs($student)->put(route('settings.password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertRedirect(route('settings.profile.edit', ['tab' => 'password']));
        $response->assertSessionHas('success', 'パスワードを変更しました。');
        $this->assertTrue(Hash::check('new-password', $student->fresh()->password));
    }

    public function test_all_roles_and_graduated_student_can_change_password(): void
    {
        $users = [
            User::factory()->coach()->create(['password' => 'old-password']),
            User::factory()->admin()->create(['password' => 'old-password']),
            User::factory()->student()->graduated()->create(['password' => 'old-password']),
        ];

        foreach ($users as $user) {
            $this->actingAs($user)->put(route('settings.password.update'), [
                'current_password' => 'old-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])->assertSessionHasNoErrors();

            $this->assertTrue(Hash::check('new-password', $user->fresh()->password));
        }
    }

    public function test_wrong_current_password_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $this->actingAs($student)
            ->from(route('settings.profile.edit', ['tab' => 'password']))
            ->put(route('settings.password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertRedirect(route('settings.profile.edit', ['tab' => 'password']))
            ->assertSessionHasErrorsIn('updatePassword', 'current_password');

        $this->assertTrue(Hash::check('old-password', $student->fresh()->password));
    }

    public function test_short_or_unconfirmed_password_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $this->actingAs($student)->put(route('settings.password.update'), [
            'current_password' => 'old-password',
            'password' => 'short77',
            'password_confirmation' => 'short77',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->actingAs($student)->put(route('settings.password.update'), [
            'current_password' => 'old-password',
            'password' => 'new-password',
            'password_confirmation' => 'other-password',
        ])->assertSessionHasErrorsIn('updatePassword', 'password');

        $this->assertTrue(Hash::check('old-password', $student->fresh()->password));
    }

    public function test_password_of_exactly_8_chars_is_accepted(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $this->actingAs($student)->put(route('settings.password.update'), [
            'current_password' => 'old-password',
            'password' => 'abcd1234',
            'password_confirmation' => 'abcd1234',
        ])->assertSessionHasNoErrors();
    }

    public function test_settings_page_shows_password_errors(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $this->actingAs($student)
            ->from(route('settings.profile.edit', ['tab' => 'password']))
            ->followingRedirects()
            ->put(route('settings.password.update'), [
                'current_password' => 'wrong-password',
                'password' => 'new-password',
                'password_confirmation' => 'new-password',
            ])
            ->assertOk()
            ->assertSee('パスワード変更')
            ->assertSee('現在のパスワードが正しくありません。');
    }

    public function test_password_error_uses_japanese_attribute_name(): void
    {
        $student = User::factory()->student()->inProgress()->create(['password' => 'old-password']);

        $this->actingAs($student)
            ->from(route('settings.profile.edit', ['tab' => 'password']))
            ->followingRedirects()
            ->put(route('settings.password.update'), [
                'current_password' => 'old-password',
                'password' => '',
                'password_confirmation' => '',
            ])
            ->assertSee('新しいパスワード を入力してください。')
            ->assertDontSee('password を入力してください。');
    }

    public function test_guest_cannot_change_password(): void
    {
        $this->put(route('settings.password.update'), [
            'current_password' => 'x',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ])->assertRedirect(route('login'));
    }
}
