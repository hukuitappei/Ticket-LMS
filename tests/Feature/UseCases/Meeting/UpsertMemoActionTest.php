<?php

declare(strict_types=1);

namespace Tests\Feature\UseCases\Meeting;

use App\Exceptions\Mentoring\MeetingStatusTransitionException;
use App\Models\Meeting;
use App\Models\MeetingMemo;
use App\UseCases\Meeting\UpsertMemoAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * UpsertMemoAction(面談メモの作成・更新)の検証。
 *
 * - メモが無ければ作成し、あれば同じ行を更新する(1 面談 1 メモ)
 * - キャンセル済みの面談にはメモを残せない
 */
class UpsertMemoActionTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_memo_then_updates_same_row(): void
    {
        $meeting = Meeting::factory()->completed()->create();

        $created = app(UpsertMemoAction::class)($meeting, '初回のメモ');
        $updated = app(UpsertMemoAction::class)($meeting, '書き直したメモ');

        $this->assertSame($created->id, $updated->id);
        $this->assertSame(1, MeetingMemo::query()->where('meeting_id', $meeting->id)->count());
        $this->assertSame('書き直したメモ', $updated->fresh()->body);
    }

    public function test_rejects_canceled_meeting(): void
    {
        $meeting = Meeting::factory()->canceled()->create();

        $this->expectException(MeetingStatusTransitionException::class);

        try {
            app(UpsertMemoAction::class)($meeting, 'メモ');
        } finally {
            $this->assertSame(0, MeetingMemo::query()->count());
        }
    }
}
