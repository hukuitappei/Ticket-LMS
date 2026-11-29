<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * アイコン画像(S-B-06)のデモデータシーダー。
 *
 * **設計思想**:
 *
 * - アイコン設定済み / 未設定のユーザーを混在させ、差し替え・削除・未設定(イニシャル)表示を確認できるようにする。
 *   - 設定済み: admin@ / coach@ / 修了済の受講生 1 名
 *   - 未設定: coach2@ / student@ ほか(設定画面からのアップロードを確認する用)
 * - 画像は public disk の `avatars/seed-*.svg` に置く(GD などの画像ライブラリに依存しないよう SVG で生成)。
 *   アップロードと同じ disk に置くので、設定画面で差し替え・削除すると実ファイルも消える。
 *
 * 依存: UserSeeder の後に走る前提。public disk の公開には `sail artisan storage:link` が必要。
 */
final class UserAvatarSeeder extends Seeder
{
    /** email => [ファイル名, 背景色] */
    private const FIXED_AVATARS = [
        'admin@certify-lms.test' => ['seed-admin.svg', '#7c3aed'],
        'coach@certify-lms.test' => ['seed-coach.svg', '#0d9488'],
    ];

    public function run(): void
    {
        foreach (self::FIXED_AVATARS as $email => [$fileName, $color]) {
            $user = User::query()->where('email', $email)->first();
            if ($user !== null) {
                $this->attachAvatar($user, $fileName, $color);
            }
        }

        $graduated = User::query()
            ->where('status', UserStatus::Graduated->value)
            ->orderBy('created_at')
            ->first();
        if ($graduated !== null) {
            $this->attachAvatar($graduated, 'seed-graduated.svg', '#ea580c');
            // 修了済の受講生はメールがランダムなので、動作確認でログインできるよう表示しておく(パスワードは password)
            $this->command?->info("アイコン設定済みの修了済受講生: {$graduated->email}");
        }
    }

    private function attachAvatar(User $user, string $fileName, string $color): void
    {
        $disk = Storage::disk('public');
        $path = "avatars/{$fileName}";

        $disk->put($path, <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" width="200" height="200" viewBox="0 0 200 200">
              <rect width="200" height="200" fill="{$color}"/>
              <circle cx="100" cy="80" r="36" fill="#ffffff" fill-opacity="0.85"/>
              <rect x="44" y="128" width="112" height="56" rx="28" fill="#ffffff" fill-opacity="0.85"/>
            </svg>
            SVG);

        $user->update(['avatar_url' => $disk->url($path)]);
    }
}
