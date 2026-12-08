<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Картинка к суждению (08.12.2026): суждения истории о культуре показывают
 * памятник вместе с пояснением. Файл — на диске public, statements/<имя>.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statements', function (Blueprint $table) {
            $table->string('image_path')->nullable()->after('correction');
        });
    }

    public function down(): void
    {
        Schema::table('statements', function (Blueprint $table) {
            $table->dropColumn('image_path');
        });
    }
};
