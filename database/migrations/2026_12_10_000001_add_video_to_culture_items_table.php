<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Видео экспоната (фильмы) из docs/culture/extras.json (culture:import):
     * [{file, label, credit, poster}] — отрывки, загруженные на наш сайт.
     */
    public function up(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->json('video')->nullable()->after('audio');
        });
    }

    public function down(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->dropColumn('video');
        });
    }
};
