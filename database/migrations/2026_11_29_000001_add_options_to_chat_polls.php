<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Опросы в чате не только «Пон / Не пон»: «1 или 2» и свои варианты.
 * chat_polls.options — подписи вариантов (null — «Пон / Не пон»), question — вопрос.
 * chat_poll_votes.option — номер варианта (с 0); choice остаётся только у
 * «Пон / Не пон» (true — пон): по нему считают итоги урока и отчёт по ученику.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_polls', function (Blueprint $table) {
            $table->json('options')->nullable()->after('created_by');
            $table->string('question', 120)->nullable()->after('options');
        });
        Schema::table('chat_poll_votes', function (Blueprint $table) {
            $table->unsignedTinyInteger('option')->nullable()->after('voter_name');
        });
        Schema::table('chat_poll_votes', function (Blueprint $table) {
            $table->boolean('choice')->nullable()->change();
        });
        DB::table('chat_poll_votes')->whereNotNull('choice')->update(['option' => DB::raw('CASE WHEN choice THEN 0 ELSE 1 END')]);
    }

    public function down(): void
    {
        DB::table('chat_poll_votes')->whereNull('choice')->delete();
        Schema::table('chat_poll_votes', function (Blueprint $table) {
            $table->dropColumn('option');
        });
        Schema::table('chat_poll_votes', function (Blueprint $table) {
            $table->boolean('choice')->nullable(false)->change();
        });
        Schema::table('chat_polls', function (Blueprint $table) {
            $table->dropColumn(['options', 'question']);
        });
    }
};
