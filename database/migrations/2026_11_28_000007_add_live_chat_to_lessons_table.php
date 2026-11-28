<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Какой чат у урока: true — наш (live-chat), false — iframe чата Kinescope.
 * Новые уроки — наш чат (default true), уже существующие остаются с чатом
 * Kinescope: там вся переписка и привычки учеников. Меняется в форме урока.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->boolean('live_chat')->default(true)->after('meet_link');
        });
        DB::table('lessons')->update(['live_chat' => false]);
    }

    public function down(): void
    {
        Schema::table('lessons', function (Blueprint $table) {
            $table->dropColumn('live_chat');
        });
    }
};
