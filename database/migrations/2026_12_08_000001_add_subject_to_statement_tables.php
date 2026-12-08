<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * «Верные суждения» по истории (08.12.2026): тот же тренажёр, второй предмет.
 * Всё, что было до этого, — обществознание (default social). user_statements
 * и statement_answers предмет берут через statement_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('statements', function (Blueprint $table) {
            $table->string('subject', 16)->default('social')->after('key');
            $table->index(['subject', 'is_active', 'block']);
        });

        Schema::table('statement_sessions', function (Blueprint $table) {
            $table->string('subject', 16)->default('social')->after('user_id');
            $table->index(['user_id', 'subject', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('statement_sessions', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'subject', 'status']);
            $table->dropColumn('subject');
        });

        Schema::table('statements', function (Blueprint $table) {
            $table->dropIndex(['subject', 'is_active', 'block']);
            $table->dropColumn('subject');
        });
    }
};
