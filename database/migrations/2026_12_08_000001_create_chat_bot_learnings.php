<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Чему ученики научили бота чата (App\Service\LiveChat\Bots\BotMemory).
 * Решение автора 08.12.2026: ребята «дрессируют» Кибер Булата всерьёз —
 * правило работает сразу (после фильтра ИИ), админ может удалить в пульте.
 *
 * kind: rule — манера для ИИ («точки иногда отдельно»), swap — замена слова
 * во всех его репликах (from → to: «спасибо» → «спс (спасибо)»).
 * strength растёт, когда правило подтверждают; слабое и давно не
 * подтверждённое забывается само (не попадает в активные), лишнее сверх
 * предела — forgotten_at.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_bot_learnings', function (Blueprint $table) {
            $table->id();
            $table->string('persona', 24);
            $table->string('kind', 8);
            $table->string('text', 200);
            $table->string('from_word', 60)->nullable();
            $table->string('to_word', 80)->nullable();
            $table->unsignedInteger('strength')->default(1);
            $table->unsignedBigInteger('lesson_id')->nullable();
            $table->unsignedBigInteger('taught_by')->nullable(); // id в чате (у гостя — GUEST_BASE + id)
            $table->string('taught_by_name', 80)->nullable();
            $table->timestamp('reinforced_at')->nullable();
            $table->timestamp('forgotten_at')->nullable();
            $table->string('forgotten_by', 12)->nullable(); // admin / kids / limit
            $table->timestamps();

            $table->index(['persona', 'forgotten_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_bot_learnings');
    }
};
