<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ручное закрытие чата «сильнее эфира» (2026_11_30_000001) заменено кнопкой
 * «Урок окончен»: она закрывает чат так же, как сигнал Kinescope о конце
 * эфира (lesson_chats.closed_at), — отдельная колонка больше не нужна.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('lesson_chats', 'closed_manually_at')) {
            Schema::table('lesson_chats', function (Blueprint $table) {
                $table->dropColumn('closed_manually_at');
            });
        }
    }

    public function down(): void
    {
        // колонка создаётся миграцией 2026_11_30_000001 — её down() её и уберёт
    }
};
