<?php

declare(strict_types=1);

namespace App\Http\Requests\Profile;

use App\Enums\UserRole;
use Illuminate\Foundation\Http\FormRequest;

/**
 * プロフィール更新リクエスト(氏名 / 自己紹介、コーチのみ固定面談 URL)。
 *
 * メール・ロール・状態はこの画面からは変更できないので、rules に含めない(validated() に入らない)。
 * 固定面談 URL はコーチのときだけ rules に含めるので、受講生 / 管理者が送っても保存されない。
 */
class UpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        // ルートの auth middleware でログイン済みが保証され、更新対象は常に本人
        return $this->user() !== null;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:50'],
            'bio' => ['nullable', 'string', 'max:1000'],
        ];

        if ($this->user()?->role === UserRole::Coach) {
            // url:http,https で「http / https の URL だけ」に絞る(javascript: などを弾く)
            $rules['meeting_url'] = ['nullable', 'url:http,https', 'max:500'];
        }

        return $rules;
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => '氏名',
            'bio' => '自己紹介',
            'meeting_url' => '固定面談 URL',
        ];
    }
}
