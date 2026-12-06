<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 同じコーチ × 同じ時刻の面談を DB レベルで 1 件に制限する。
 *
 * meetings の作成 migration のコメントにある UNIQUE(coach_id, scheduled_at) が定義されておらず、
 * 同時に予約されると空きコーチの抽出を両方が通過して二重予約になっていた。
 * 2 件目の INSERT は UniqueConstraintViolationException になり、MeetingController::store() が
 * MeetingNoAvailableCoachException(409)に変換する。状態(reserved / completed / canceled)は問わない。
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            $table->unique(['coach_id', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::table('meetings', function (Blueprint $table) {
            // MySQL は coach_id の外部キー用に自動で作った索引を、この UNIQUE で代用して消すことがある。
            // UNIQUE を外すと外部キーの索引が無くなり削除に失敗するので、先に coach_id 単独の索引を作る。
            $table->index('coach_id');
            $table->dropUnique(['coach_id', 'scheduled_at']);
        });
    }
};
