<?php

declare(strict_types=1);

namespace App\Http\Requests\QaThread;

use App\Models\QaThread;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 質問掲示板一覧の絞り込み条件(受講生・コーチ・管理者モデレーションで共通)。
 */
class IndexRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', QaThread::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in(['unresolved', 'resolved'])],
            'certification_id' => ['nullable', 'string', 'ulid'],
            'keyword' => ['nullable', 'string', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ];
    }

    /**
     * 画面(_filter.blade.php)は未指定を空文字で比較するため、null ではなく '' で返す。
     *
     * @return array{status: string, certification_id: string, keyword: string}
     */
    public function filters(): array
    {
        return [
            'status' => (string) $this->validated('status', ''),
            'certification_id' => (string) $this->validated('certification_id', ''),
            'keyword' => trim((string) $this->validated('keyword', '')),
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'status' => '解決状態',
            'certification_id' => '資格',
            'keyword' => 'キーワード',
        ];
    }
}
