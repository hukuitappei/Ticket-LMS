<?php

declare(strict_types=1);

namespace App\Http\Requests\QaReply;

use App\Models\QaReply;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * 回答の編集リクエスト。
 */
class UpdateRequest extends FormRequest
{
    /**
     * Policy の判定(公開停止の資格は 404 / 投稿者以外は 403)をそのまま返す。
     */
    public function authorize(): Response|bool
    {
        $reply = $this->route('reply');

        return $reply instanceof QaReply && $this->user() !== null
            ? Gate::forUser($this->user())->inspect('update', $reply)
            : false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'body' => ['required', 'string', 'max:5000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'body' => '回答本文',
        ];
    }
}
