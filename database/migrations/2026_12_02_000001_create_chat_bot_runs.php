<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Боты чата трансляции (App\Service\LiveChat\Bots). Бот в чате — гость
 * (chat_guests.bot = ключ личности, например «bulat»): у гостей уже есть
 * виртуальный id, имя и плашка, нет акулы и корма.
 *
 * chat_bot_runs — бот на уроке: темп, запущен ли, память между ходами
 * (state: что прочитал, что собирается написать) и когда следующий ход.
 * Ход делает опрос ленты (FeedController::feed): кто первым спросил после
 * next_tick_at — тот и запускает, отдельного процесса на сервере нет.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('chat_guests', function (Blueprint $table) {
            $table->string('bot', 24)->nullable();
        });

        Schema::create('chat_bot_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->string('persona', 24);
            $table->unsignedBigInteger('guest_id');
            $table->string('tempo', 12);
            $table->boolean('running')->default(false);
            $table->longText('state')->nullable();
            $table->timestamp('next_tick_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('stopped_at')->nullable();
            $table->timestamps();

            $table->unique(['lesson_id', 'persona']);
            $table->index(['lesson_id', 'running', 'next_tick_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_bot_runs');
        Schema::table('chat_guests', function (Blueprint $table) {
            $table->dropColumn('bot');
        });
    }
};
