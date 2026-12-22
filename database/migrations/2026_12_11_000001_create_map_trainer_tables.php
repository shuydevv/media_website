<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Тренажёр карт (docs/maps/Тренажёр карт — механика.md). Карты — из
     * docs/maps/maps_base.json (`php artisan maps:import`), прогресс — этап
     * карты у ученика (user_maps), заходы — map_runs (корм раз в день,
     * план дня).
     */
    public function up(): void
    {
        Schema::create('hist_maps', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('slug', 120)->unique();
            $table->unsignedTinyInteger('epoch');
            $table->unsignedTinyInteger('level')->default(1);
            // Тема карты: карты одной темы не бывают неверными вариантами друг другу.
            $table->string('topic', 120);
            $table->string('title', 191);
            $table->string('date_label', 80)->nullable();
            $table->string('image_path')->nullable();
            $table->unsignedSmallInteger('image_w')->default(0);
            $table->unsignedSmallInteger('image_h')->default(0);
            // points, keys, remember, variants, tasks — см. MapImporter.
            $table->json('data');
            $table->unsignedSmallInteger('bank_count')->default(0);
            $table->string('source', 8)->default('sheet');
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'epoch', 'level', 'sort_order']);
        });

        Schema::create('user_maps', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('hist_map_id')->constrained('hist_maps')->cascadeOnDelete();
            // Последний пройденный этап (2…5); 5 — карта освоена, дальше повторения.
            $table->unsignedTinyInteger('stage')->default(0);
            $table->date('due_on');
            $table->date('started_on');
            $table->date('last_on')->nullable();
            $table->unsignedSmallInteger('reviews')->default(0);
            $table->unsignedSmallInteger('lapses')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'hist_map_id']);
            $table->index(['user_id', 'due_on']);
        });

        Schema::create('map_runs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('hist_map_id')->constrained('hist_maps')->cascadeOnDelete();
            // 2 — знакомство, 3…5 — этапы, 6 — повторение.
            $table->unsignedTinyInteger('stage');
            $table->unsignedTinyInteger('correct');
            $table->unsignedTinyInteger('total');
            $table->boolean('passed');
            $table->unsignedTinyInteger('corm')->default(0);
            $table->unsignedSmallInteger('seconds')->default(0);
            $table->date('day');
            $table->timestamps();

            $table->index(['user_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('map_runs');
        Schema::dropIfExists('user_maps');
        Schema::dropIfExists('hist_maps');
    }
};
