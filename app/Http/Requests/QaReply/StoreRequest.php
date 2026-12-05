<?php

declare(strict_types=1);

namespace App\Http\Requests\QaReply;

use App\Models\QaReply;
use App\Models\QaThread;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * 回答の投稿リクエスト。
 */
class StoreRequest extends FormRequest
{
    /**
     * Policy の判定(公開停止の資格は 404 / 担当外・管理者は 403)をそのまま返す。
     */
    public function authorize(): Response|bool
    {
        $thread = $this->route('thread');

        return $thread instanceof QaThread && $this->user() !== null
            ? Gate::forUser($this->user())->inspect('create', [QaReply::class, $thread])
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
            'body' => '回答',
        ];
    }
}
