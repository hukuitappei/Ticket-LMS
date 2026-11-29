<?php

declare(strict_types=1);

namespace App\Http\Requests\Avatar;

use Illuminate\Foundation\Http\FormRequest;

/**
 * アイコン画像のアップロードリクエスト。PNG / JPEG / WebP の 2MB 以内に制限する(自動リサイズはしない)。
 */
class StoreRequest extends FormRequest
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
        return [
            // mimes: 拡張子ではなくファイルの中身から判定した形式で、カンマ区切りで許可する形式を並べる
            // max: ファイルのときは「KB」単位
            'avatar' => ['required', 'file', 'mimes:png,jpeg,jpg,webp', 'max:2048'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'avatar' => 'アイコン画像',
        ];
    }
}
