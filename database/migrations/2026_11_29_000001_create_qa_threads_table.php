<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 質問掲示板のスレッド(受講生が資格を選んで投稿する質問)テーブル。
 *
 * - 1 資格 : N スレッド。資格の物理削除時はスレッドも消える(cascade)。
 * - 投稿者が物理削除された場合に備えて nullable + nullOnDelete(画面は「不明」と表示)。
 * - 解決状態は status(open / resolved)、解決した日時は resolved_at に持つ。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qa_threads', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->foreignUlid('certification_id')->constrained('certifications')->cascadeOnDelete();
            $table->foreignUlid('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 200);
            $table->text('body');
            $table->string('status')->default('open');
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            // 一覧(資格 + 状態で絞り込み、新着順)とコーチダッシュボードの未回答集計で使う
            $table->index(['certification_id', 'status', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qa_threads');
    }
};
