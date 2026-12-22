<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Станция «Задания» по истории (18.12.2026): тот же тренажёр, второй
 * предмет. Всё, что было до этого, — обществознание (default social).
 * user_tasks, task_attempts и task_reviews предмет берут через task_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table) {
            $table->string('subject', 16)->default('social')->after('external_id');
            $table->index(['subject', 'status', 'number', 'block']);
        });

        Schema::table('task_rounds', function (Blueprint $table) {
            $table->string('subject', 16)->default('social')->after('user_id');
            $table->index(['user_id', 'subject', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('task_rounds', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'subject', 'status']);
            $table->dropColumn('subject');
        });

        Schema::table('tasks', function (Blueprint $table) {
            $table->dropIndex(['subject', 'status', 'number', 'block']);
            $table->dropColumn('subject');
        });
    }
};
