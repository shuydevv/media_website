<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Экзамен категории: ege | oge. Категория — это предмет курса и банка
 * заданий (критерии — по паре категория + номер), поэтому экзамен живёт на
 * ней: «Обществознание ОГЭ» — отдельная категория со своими номерами и
 * баллами. Все существующие категории — ЕГЭ. См. App\Support\Exam.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('exam', 8)->default('ege')->after('title');
        });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropColumn('exam');
        });
    }
};
