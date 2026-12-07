<?php

declare(strict_types=1);

namespace App\Http\Requests\Announcement;

use App\Enums\AnnouncementTargetType;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Announcement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * 管理者お知らせの配信リクエスト。
 *
 * - 対象資格・対象受講生のセレクトは常に表示されているので、選んだ配信対象の種類に対応する欄だけを検証し、
 *   それ以外の欄は値が入っていても無視する(exclude_unless で validated() から外す)。
 * - 対象資格は、存在する資格ならどれでも選べる(公開状態は問わない。資格の公開状態と受講登録の状態は別のもので、
 *   配信対象は AnnouncementRecipientService が「その資格を学習中」の受講生に絞る)。
 * - 対象受講生は受講中の受講生だけ選べる。
 * - どちらも作成画面のセレクトと同じ範囲。
 */
class StoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Announcement::class) ?? false;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:5000'],
            'target_type' => ['required', Rule::enum(AnnouncementTargetType::class)],
            'target_certification_id' => [
                'exclude_unless:target_type,'.AnnouncementTargetType::Certification->value,
                'required',
                'string',
                'ulid',
                Rule::exists('certifications', 'id'),
            ],
            'target_user_id' => [
                'exclude_unless:target_type,'.AnnouncementTargetType::User->value,
                'required',
                'string',
                'ulid',
                Rule::exists('users', 'id')
                    ->where('role', UserRole::Student->value)
                    ->where('status', UserStatus::InProgress->value)
                    ->whereNull('deleted_at'),
            ],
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
            'target_type' => '配信対象',
            'target_certification_id' => '対象資格',
            'target_user_id' => '対象受講生',
        ];
    }
}
