<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* Уровень чтения книги: 1 — начальный, 2 — продвинутый. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('library_progress', function (Blueprint $table) {
            $table->unsignedTinyInteger('level')->nullable()->after('library_book_id');
        });
    }

    public function down(): void
    {
        Schema::table('library_progress', function (Blueprint $table) {
            $table->dropColumn('level');
        });
    }
};
