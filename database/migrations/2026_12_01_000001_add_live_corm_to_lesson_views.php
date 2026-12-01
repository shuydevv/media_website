<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Корм за просмотр эфира (Student\LessonWatchController::liveCorm): секунды,
// просмотренные, пока эфир шёл, и сколько корма за них уже начислено.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lesson_views', function (Blueprint $table) {
            $table->unsignedInteger('live_corm_seconds')->default(0)->after('duration_seconds');
            $table->unsignedInteger('live_corm')->default(0)->after('live_corm_seconds');
        });
    }

    public function down(): void
    {
        Schema::table('lesson_views', function (Blueprint $table) {
            $table->dropColumn(['live_corm_seconds', 'live_corm']);
        });
    }
};
