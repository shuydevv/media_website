<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Профессия акулы после «Акулы-выпускника» (5 уровень): business / law /
// power, см. config('fish.careers'). null — ещё не выбрана: тогда с 6
// уровня акула остаётся в образе выпускника, пока ученик не выберет.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('fish_career', 20)->nullable()->after('fish_unlocked_foods');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('fish_career');
        });
    }
};
