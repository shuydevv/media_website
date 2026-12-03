<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Станция «Задания»: закрыть повторы, накопленные по старой лестнице
 * (1/3/7/14/30 дней), как будто они уже верно повторены. С 29.11.2026
 * повтор один — через неделю после ошибки (config task_trainer.intervals),
 * верно на повторе — задание усвоено. Решение автора 03.12.2026: старые
 * очереди не досматривать, а закрыть. Счётчики right/wrong_count не
 * трогаем — это история ответов, а не расписание. Новая ошибка снова
 * поставит повтор по новому правилу.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_tasks')->whereNotNull('due_on')->update([
            'step' => 1,
            'due_on' => null,
            'last_correct' => true,
        ]);
    }

    public function down(): void
    {
        // Расписание не восстанавливается.
    }
};
