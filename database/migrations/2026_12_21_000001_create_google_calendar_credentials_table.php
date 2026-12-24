<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * コーチの Google カレンダー連携情報（OAuth のトークン）を保持するテーブル。
 *
 * 1 コーチにつき 1 行（user_id UNIQUE）。連携し直すと同じ行を上書きし、連携を解除すると行を削除する。
 * calendar_id はプライマリカレンダーの ID（Google アカウントのメールアドレス）で、面談設定タブの「連携中」に表示する。
 * トークンは平文で保存する（暗号化はチケットのスコープ外。本番運用では暗号化を推奨すると README に書いている）。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('google_calendar_credentials', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->string('calendar_id');
            $table->text('access_token');
            $table->text('refresh_token');
            $table->timestamp('expires_at');
            $table->timestamp('connected_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('google_calendar_credentials');
    }
};
