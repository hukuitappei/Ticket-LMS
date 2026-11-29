<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarDestroyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_user_can_delete_avatar_and_file_is_removed(): void
    {
        $student = User::factory()->student()->inProgress()->create();
        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('me.png'),
        ]);
        $url = $student->fresh()->avatar_url;
        $path = substr($url, strlen(Storage::disk('public')->url('')));

        $response = $this->actingAs($student)->delete(route('settings.avatar.destroy'));

        $response->assertRedirect(route('settings.profile.edit'));
        $response->assertSessionHas('success', 'アイコン画像を削除しました。');
        $this->assertNull($student->fresh()->avatar_url);
        Storage::disk('public')->assertMissing($path);
    }

    public function test_settings_page_shows_initial_after_delete(): void
    {
        $student = User::factory()->student()->inProgress()->create([
            'name' => '山田花子',
            'avatar_url' => 'https://example.com/avatar.png',
        ]);

        $this->actingAs($student)->delete(route('settings.avatar.destroy'));

        $this->actingAs($student)->get(route('settings.profile.edit'))
            ->assertDontSee('https://example.com/avatar.png')
            ->assertDontSee('画像を削除する');
    }

    public function test_external_avatar_url_is_cleared_without_touching_storage(): void
    {
        Storage::disk('public')->put('avatars/keep.png', 'x');
        $student = User::factory()->student()->inProgress()->create([
            'avatar_url' => 'https://example.com/avatars/keep.png',
        ]);

        $this->actingAs($student)->delete(route('settings.avatar.destroy'));

        $this->assertNull($student->fresh()->avatar_url);
        Storage::disk('public')->assertExists('avatars/keep.png');
    }

    public function test_deleting_when_no_avatar_does_nothing(): void
    {
        $student = User::factory()->student()->inProgress()->create(['avatar_url' => null]);

        $this->actingAs($student)->delete(route('settings.avatar.destroy'))
            ->assertRedirect(route('settings.profile.edit'));

        $this->assertNull($student->fresh()->avatar_url);
    }

    public function test_only_own_avatar_is_deleted(): void
    {
        $student = User::factory()->student()->inProgress()->create(['avatar_url' => null]);
        $other = User::factory()->coach()->create(['avatar_url' => 'https://example.com/coach.png']);

        $this->actingAs($student)->delete(route('settings.avatar.destroy'));

        $this->assertSame('https://example.com/coach.png', $other->fresh()->avatar_url);
    }

    public function test_guest_cannot_delete(): void
    {
        $this->delete(route('settings.avatar.destroy'))->assertRedirect(route('login'));
    }
}
