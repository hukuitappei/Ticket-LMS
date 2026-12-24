<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\GoogleCalendarCredentialFactory;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * コーチの Google カレンダー連携情報（OAuth のトークン）を表す Model。
 *
 * 1 コーチにつき 1 件。access_token の期限（expires_at）が切れたら refresh_token で取り直して上書きする。
 * トークンは画面や JSON に出さない（$hidden）。
 *
 * 関連: User(coach)
 */
class GoogleCalendarCredential extends Model
{
    /** @use HasFactory<GoogleCalendarCredentialFactory> */
    use HasFactory, HasUlids;

    protected $fillable = [
        'user_id',
        'calendar_id',
        'access_token',
        'refresh_token',
        'expires_at',
        'connected_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected $casts = [
        'expires_at' => 'datetime',
        'connected_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * access_token の期限が切れている（または 1 分以内に切れる）か。
     */
    public function isAccessTokenExpired(): bool
    {
        return $this->expires_at->lessThanOrEqualTo(now()->addMinute());
    }
}
