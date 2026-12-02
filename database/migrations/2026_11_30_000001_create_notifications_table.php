<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * アプリ内通知テーブル(Laravel 標準の database 通知チャネルが使う形)。
 *
 * - id は Laravel が通知ごとに採番する UUID。
 * - users の主キーは ULID なので、notifiable は morphs ではなく ulidMorphs で作る。
 * - 一覧は「本人宛 × 新しい順」、未読件数は「本人宛 × read_at IS NULL」で引くため、その 2 つに索引を張る。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->ulidMorphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['notifiable_type', 'notifiable_id', 'created_at']);
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
