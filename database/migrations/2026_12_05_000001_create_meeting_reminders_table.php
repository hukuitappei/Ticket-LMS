<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 面談リマインダーの送信記録テーブル。
 *
 * 1 行 = 1 つの面談に 1 つのタイミング(前日 / 1 時間前)のリマインダーを送った記録。
 * (meeting_id, reminder_window) UNIQUE で、コマンドが二重に起動・再実行されても同じリマインダーを
 * 2 回送らないことを DB レベルでも保証する。面談が物理削除されたら記録も消す(cascadeOnDelete)。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('meeting_reminders', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('meeting_id')->constrained('meetings')->cascadeOnDelete();
            // window は MySQL 8 の予約語なので reminder_window にする
            $table->string('reminder_window', 20);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->unique(['meeting_id', 'reminder_window']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('meeting_reminders');
    }
};
