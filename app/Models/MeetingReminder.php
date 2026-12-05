<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MeetingReminderWindow;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 面談リマインダーの送信記録。1 つの面談 × 1 つのタイミングにつき 1 行だけ作る(二重送信の防止)。
 *
 * 関連: Meeting
 */
class MeetingReminder extends Model
{
    use HasUlids;

    protected $fillable = [
        'meeting_id',
        'reminder_window',
        'sent_at',
    ];

    protected $casts = [
        'reminder_window' => MeetingReminderWindow::class,
        'sent_at' => 'datetime',
    ];

    /**
     * @return BelongsTo<Meeting, $this>
     */
    public function meeting(): BelongsTo
    {
        return $this->belongsTo(Meeting::class);
    }
}
