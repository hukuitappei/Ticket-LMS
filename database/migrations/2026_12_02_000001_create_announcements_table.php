<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 管理者お知らせ(配信履歴)テーブル。
 *
 * - 配信は不可逆なので、1 行 = 1 回の配信の記録。作成と同時に配信し、編集・削除はしない。
 * - 対象の資格・ユーザー・配信者が物理削除されても配信記録は残すため、nullable + nullOnDelete。
 * - dispatched_count は実際に通知を送った人数、dispatched_at は配信日時。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('announcements', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('title', 200);
            $table->text('body');
            $table->string('target_type');
            $table->foreignUlid('target_certification_id')->nullable()->constrained('certifications')->nullOnDelete();
            $table->foreignUlid('target_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignUlid('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('dispatched_count')->default(0);
            $table->timestamp('dispatched_at')->nullable();
            $table->timestamps();

            // 配信履歴の一覧(配信日時の新しい順)で使う
            $table->index('dispatched_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
    }
};
