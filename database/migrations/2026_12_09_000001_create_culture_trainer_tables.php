<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Тренажёр культуры (docs/culture/Тренажёр культуры — механика.md) —
     * устроен как тренажёр личностей, таблицы свои. Доступ — как у дат
     * (App\Service\Dates\HistAccess). Всё InnoDB: расписание и корм
     * меняются под lockForUpdate(). Игр в первой версии нет — таблицы
     * culture_game_days пока тоже нет.
     */
    public function up(): void
    {
        Schema::create('culture_items', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            // Ключ перезаливки — id из docs/culture/culture_base.json.
            $table->string('slug', 120)->unique();
            // Зал — номер периода (0…11, порядок — config('culture.halls')).
            $table->unsignedTinyInteger('hall');
            $table->string('kind', 16);
            $table->string('title', 191);
            $table->string('author', 191)->nullable();
            $table->string('date_label', 60);
            $table->smallInteger('year');
            $table->smallInteger('year_from');
            $table->smallInteger('year_to');
            $table->string('city', 120)->nullable();
            $table->string('style', 120)->nullable();
            $table->string('style_group', 60)->nullable();
            $table->string('genre', 40)->nullable();
            $table->string('fact', 500);
            $table->unsignedTinyInteger('level')->default(1);
            $table->unsignedInteger('sort_order')->default(0);
            $table->string('image_path')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'hall', 'level', 'sort_order']);
        });

        Schema::create('user_culture', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('culture_item_id')->constrained('culture_items')->cascadeOnDelete();
            $table->unsignedTinyInteger('step')->default(1);
            $table->date('due_on');
            $table->date('learned_on');
            $table->date('last_reviewed_on')->nullable();
            // Вид задания => номер повторения, когда его давали последний раз:
            // следующим берётся тот, что давался давнее всего.
            $table->json('task_log')->nullable();
            $table->unsignedSmallInteger('reviews')->default(0);
            $table->boolean('last_failed')->default(false);
            $table->timestamps();

            $table->unique(['user_id', 'culture_item_id']);
            $table->index(['user_id', 'due_on']);
        });

        Schema::create('culture_sessions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('kind', 8); // learn (экскурсия) | review
            $table->date('day');
            $table->unsignedTinyInteger('hall')->nullable();
            $table->json('state');
            $table->unsignedSmallInteger('total')->default(0);
            $table->unsignedSmallInteger('correct_first')->default(0);
            $table->unsignedTinyInteger('corm_awarded')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'kind', 'day']);
        });

        Schema::create('culture_reports', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('culture_item_id')->constrained('culture_items')->cascadeOnDelete();
            $table->string('task', 16);
            // Задание целиком, как его видел ученик (варианты, утверждения).
            $table->json('payload');
            $table->string('comment', 500)->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['culture_item_id', 'resolved_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('culture_reports');
        Schema::dropIfExists('culture_sessions');
        Schema::dropIfExists('user_culture');
        Schema::dropIfExists('culture_items');
    }
};
