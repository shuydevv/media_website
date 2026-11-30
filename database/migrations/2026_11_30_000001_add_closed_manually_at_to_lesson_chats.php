<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Админ закрыл чат вручную (кнопка «Закрыть чат» в пульте). Пока стоит —
 * чат закрыт, что бы ни говорили расписание и сигналы Kinescope; открыть
 * снова — та же кнопка.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_chats', function (Blueprint $table) {
            $table->timestamp('closed_manually_at')->nullable()->after('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_chats', function (Blueprint $table) {
            $table->dropColumn('closed_manually_at');
        });
    }
};
