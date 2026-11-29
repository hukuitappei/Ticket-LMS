<?php

declare(strict_types=1);

namespace Tests\Feature\Http\SettingsProfile;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarStoreTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_user_can_upload_avatar(): void
    {
        $student = User::factory()->student()->inProgress()->create(['avatar_url' => null]);

        $response = $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('me.png', 200, 200),
        ]);

        $response->assertRedirect(route('settings.profile.edit'));
        $response->assertSessionHas('success', 'アイコン画像を変更しました。');

        $url = $student->fresh()->avatar_url;
        $this->assertNotNull($url);

        $path = $this->pathFromUrl($url);
        $this->assertStringStartsWith('avatars/', $path);
        Storage::disk('public')->assertExists($path);
    }

    public function test_jpeg_and_webp_are_accepted(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        foreach (['me.jpg', 'me.jpeg', 'me.webp'] as $name) {
            $this->actingAs($student)->post(route('settings.avatar.store'), [
                'avatar' => UploadedFile::fake()->image($name),
            ])->assertSessionHasNoErrors();
        }
    }

    public function test_replacing_avatar_deletes_old_file(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('old.png'),
        ]);
        $oldPath = $this->pathFromUrl($student->fresh()->avatar_url);

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('new.png'),
        ]);
        $newPath = $this->pathFromUrl($student->fresh()->avatar_url);

        $this->assertNotSame($oldPath, $newPath);
        Storage::disk('public')->assertMissing($oldPath);
        Storage::disk('public')->assertExists($newPath);
    }

    public function test_external_avatar_url_is_replaced_without_touching_storage(): void
    {
        $student = User::factory()->student()->inProgress()->create([
            'avatar_url' => 'https://example.com/avatar.png',
        ]);

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('me.png'),
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('https://example.com/avatar.png', $student->fresh()->avatar_url);
    }

    public function test_graduated_student_can_upload_avatar(): void
    {
        $graduated = User::factory()->student()->graduated()->create();

        $this->actingAs($graduated)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('me.png'),
        ])->assertSessionHasNoErrors();

        $this->assertNotNull($graduated->fresh()->avatar_url);
    }

    public function test_file_over_2mb_is_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create();

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('big.png')->size(2049),
        ])->assertSessionHasErrors('avatar');

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('just.png')->size(2048),
        ])->assertSessionHasNoErrors();
    }

    public function test_non_allowed_format_and_missing_file_are_rejected(): void
    {
        $student = User::factory()->student()->inProgress()->create(['avatar_url' => null]);

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('anim.gif'),
        ])->assertSessionHasErrors('avatar');

        $this->actingAs($student)->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->create('doc.pdf', 100, 'application/pdf'),
        ])->assertSessionHasErrors('avatar');

        $this->actingAs($student)->post(route('settings.avatar.store'), [])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($student->fresh()->avatar_url);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post(route('settings.avatar.store'), [
            'avatar' => UploadedFile::fake()->image('me.png'),
        ])->assertRedirect(route('login'));
    }

    private function pathFromUrl(string $url): string
    {
        return substr($url, strlen(Storage::disk('public')->url('')));
    }
}
