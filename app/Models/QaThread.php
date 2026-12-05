<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\QaThreadStatus;
use App\Enums\UserRole;
use Database\Factories\QaThreadFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 質問掲示板のスレッド。受講生が資格を選んで投稿し、受講生・コーチが回答する。
 *
 * 関連: Certification(belongsTo) / User(投稿者、退会済みでも名前を出すため withTrashed) / QaReply(hasMany)
 * scope: visibleTo(User)(ロールごとに見えるスレッドだけに絞る) / filter(array)(一覧の絞り込み)
 */
class QaThread extends Model
{
    /** @use HasFactory<QaThreadFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'certification_id',
        'user_id',
        'title',
        'body',
        'status',
        'resolved_at',
    ];

    protected $casts = [
        'status' => QaThreadStatus::class,
        'resolved_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Certification, $this>
     */
    public function certification(): BelongsTo
    {
        return $this->belongsTo(Certification::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class)->withTrashed();
    }

    /**
     * 回答は古い順(会話の流れどおり)に並べる。
     *
     * @return HasMany<QaReply, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(QaReply::class)->oldest();
    }

    public function isResolved(): bool
    {
        return $this->status === QaThreadStatus::Resolved;
    }

    /**
     * ロールごとに見えるスレッドだけに絞る。
     * - admin: 全資格(公開停止中も含む)
     * - coach: 公開中かつ担当している資格
     * - student: 公開中の資格すべて
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match ($user->role) {
            UserRole::Admin => $query,
            UserRole::Coach => $query->whereHas('certification', fn (Builder $q) => $q->published()->assignedTo($user)),
            UserRole::Student => $query->whereHas('certification', fn (Builder $q) => $q->published()),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /**
     * 一覧の絞り込み(資格・解決状態・キーワード)。空の条件は無視する。
     *
     * @param array{certification_id?: ?string, status?: ?string, keyword?: ?string} $filters
     */
    public function scopeFilter(Builder $query, array $filters): Builder
    {
        $certificationId = $filters['certification_id'] ?? null;
        $status = $filters['status'] ?? null;
        $keyword = $filters['keyword'] ?? null;

        return $query
            ->when($certificationId, fn (Builder $q) => $q->where('certification_id', $certificationId))
            ->when($status === 'unresolved', fn (Builder $q) => $q->where('status', QaThreadStatus::Open))
            ->when($status === 'resolved', fn (Builder $q) => $q->where('status', QaThreadStatus::Resolved))
            // タイトル・本文・回答の本文の部分一致(どれかに含まれていればヒット)
            ->when($keyword, fn (Builder $q) => $q->where(function (Builder $w) use ($keyword) {
                $like = '%'.addcslashes($keyword, '\\%_').'%';
                $w->where('title', 'LIKE', $like)
                    ->orWhere('body', 'LIKE', $like)
                    ->orWhereHas('replies', fn (Builder $r) => $r->where('body', 'LIKE', $like));
            }));
    }
}
