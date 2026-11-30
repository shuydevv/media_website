<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ученик подтвердил свой часовой пояс (выбрал при регистрации, в профиле или
 * ответил на всплывающее окно). Пока null — при заходе на сайт браузер
 * сверяет свой пояс с users.timezone и, если они разные, спрашивает один раз
 * (partials/timezone-prompt). Сам пояс уже лежит в users.timezone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('timezone_confirmed_at')->nullable()->after('timezone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('timezone_confirmed_at');
        });
    }
};
