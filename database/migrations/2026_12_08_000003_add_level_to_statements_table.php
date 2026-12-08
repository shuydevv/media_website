<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Уровни суждений (08.12.2026): base — школьный минимум, hard — новыми
 * приходят только после базы периода (StatementTrainer::levels). Всё, что
 * уже залито, — base: у обществознания уровней нет.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statements', function (Blueprint $table) {
            $table->string('level', 8)->default('base')->after('block');
        });
    }

    public function down(): void
    {
        Schema::table('statements', function (Blueprint $table) {
            $table->dropColumn('level');
        });
    }
};
