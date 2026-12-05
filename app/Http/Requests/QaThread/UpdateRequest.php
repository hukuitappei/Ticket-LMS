<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Models\QaThread;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * 質問スレッドの編集リクエスト。資格は変更できないため、タイトルと本文だけを受け付ける。
 */
class UpdateRequest extends FormRequest
{
    /**
     * Policy の判定(公開停止の資格は 404 / 投稿者以外は 403)をそのまま返す。
     */
    public function authorize(): Response|bool
    {
        $thread = $this->route('thread');

        return $thread instanceof QaThread && $this->user() !== null
            ? Gate::forUser($this->user())->inspect('update', $thread)
            : false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'title' => 'タイトル',
            'body' => '本文',
        ];
    }
}
