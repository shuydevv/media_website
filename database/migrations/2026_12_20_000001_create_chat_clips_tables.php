<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// «Тикток» в чате трансляции: библиотека роликов, сборы корма на показ и взносы.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_clips', function (Blueprint $table) {
            $table->id();
            $table->string('title', 64);
            $table->string('category', 32)->nullable();
            $table->string('status', 12)->default('processing'); // processing | ready | failed
            $table->string('error', 255)->nullable();
            $table->string('source_path')->nullable();  // исходник, пока ролик не сжат (диск local)
            $table->string('file_path')->nullable();    // сжатый mp4 (диск public)
            $table->string('poster_path')->nullable();
            $table->unsignedInteger('bytes')->default(0);
            $table->float('duration')->default(0);
            $table->float('ratio')->default(0.5625);    // ширина / высота кадра
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('chat_clip_rounds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('lesson_id');
            $table->unsignedBigInteger('clip_id')->index(); // выпал случайно из категории
            $table->string('category', 32)->default('');    // что выбрал ученик — как называлась тогда
            $table->unsignedBigInteger('message_id')->nullable()->unique();
            $table->unsignedBigInteger('user_id');
            $table->string('author_name', 64);
            $table->unsignedSmallInteger('goal');           // 0 — включил преподаватель, без сбора
            $table->string('status', 12);                   // collecting | shown | failed | cancelled
            $table->dateTime('collect_until')->nullable();
            $table->dateTime('paused_at')->nullable();      // сбор замер: тишина, опрос, перерыв
            $table->dateTime('starts_at')->nullable();
            $table->dateTime('ends_at')->nullable();        // конец показа или неудачного сбора
            $table->timestamps();
            $table->index(['lesson_id', 'status']);
            $table->index(['status', 'collect_until']);
        });
        Schema::create('chat_clip_pledges', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('round_id');
            $table->unsignedBigInteger('user_id');
            $table->string('name', 64);
            $table->unsignedSmallInteger('corm')->default(1);
            $table->boolean('is_team')->default(false);     // докинул преподаватель — ни с кого не списано
            $table->dateTime('refunded_at')->nullable();
            $table->timestamps();
            $table->index(['round_id', 'user_id']);
        });
        Schema::table('lesson_chats', function (Blueprint $table) {
            $table->boolean('clips_off')->default(false);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_clip_pledges');
        Schema::dropIfExists('chat_clip_rounds');
        Schema::dropIfExists('chat_clips');
        Schema::table('lesson_chats', function (Blueprint $table) {
            $table->dropColumn('clips_off');
        });
    }
};
