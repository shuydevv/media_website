<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Иллюстрация экспоната без своей картинки (extras.json → culture:import):
     * {path, role: work|author, person, credit}. Только для карточки и «Моего музея», не для заданий.
     */
    public function up(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->json('illustration')->nullable()->after('video');
        });
    }

    public function down(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->dropColumn('illustration');
        });
    }
};
