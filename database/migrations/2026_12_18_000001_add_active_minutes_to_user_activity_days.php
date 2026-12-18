<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Минуты, в которые ученик правда был за экраном (см. TrackStudentActivity).
     * Прежний active_slots завышал: целая пятиминутка за любой запрос, и
     * фоновая проверка сессии из забытой вкладки тоже шла в счёт. null —
     * день посчитан по-старому, пересчитать его не из чего.
     */
    public function up(): void
    {
        Schema::table('user_activity_days', function (Blueprint $table) {
            $table->unsignedSmallInteger('active_minutes')->nullable()->after('active_slots');
        });
    }

    public function down(): void
    {
        Schema::table('user_activity_days', function (Blueprint $table) {
            $table->dropColumn('active_minutes');
        });
    }
};
