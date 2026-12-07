<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Тема оформления: null = «Авто» (по времени суток, см. config/theme.php),
 * 'light' / 'dark' — выбор пользователя в профиле. Хранится на сервере, а не
 * только в браузере, чтобы выбор был один на всех устройствах.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('theme', 8)->nullable()->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
