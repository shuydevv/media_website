<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Медиа экспоната из docs/culture/extras.json (culture:import):
     * audio — отрывки [{file, label, credit}], details — точки на картине
     * [{x, y, title, text, draft}] (x, y — проценты от ширины/высоты).
     */
    public function up(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->json('audio')->nullable()->after('image_path');
            $table->json('details')->nullable()->after('audio');
        });
    }

    public function down(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->dropColumn(['audio', 'details']);
        });
    }
};
