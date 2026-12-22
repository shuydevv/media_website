<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Библиотека (docs/library/Библиотека — механика.md): книги-темы, чтение
 * ученика и вопросы, которые вернутся на повтор. Финал книги — обычный
 * раунд станции «Задания» (task_rounds.kind = book).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('library_books', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->string('subject', 16);
            $table->string('key', 60);
            $table->string('title', 160);
            $table->string('subtitle', 255)->nullable();
            $table->string('emoji', 16)->nullable();
            $table->string('section', 120);
            $table->unsignedSmallInteger('position')->default(0);
            // Главы и темы финала — как в docs/library/*/*.json.
            $table->json('content');
            // draft — видят только админ и куратор; меняется кнопкой на
            // странице книги, импорт статус не трогает.
            $table->string('status', 12)->default('draft');
            $table->timestamps();

            $table->unique(['subject', 'key']);
            $table->index(['subject', 'status', 'position']);
        });

        Schema::create('library_progress', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_book_id')->constrained()->cascadeOnDelete();
            // {глава: {step, done}}
            $table->json('chapters')->nullable();
            // ключи карточек
            $table->json('bookmarks')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('gold_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'library_book_id']);
        });

        Schema::create('library_reviews', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('library_book_id')->constrained()->cascadeOnDelete();
            $table->string('check_key', 60);
            $table->unsignedTinyInteger('step')->default(1);
            $table->date('due_on')->nullable();
            $table->unsignedSmallInteger('wrong_count')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'library_book_id', 'check_key']);
            $table->index(['user_id', 'due_on']);
        });

        Schema::table('task_rounds', function (Blueprint $table) {
            $table->foreignId('library_book_id')->nullable()->after('kind')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('task_rounds', function (Blueprint $table) {
            $table->dropConstrainedForeignId('library_book_id');
        });
        Schema::dropIfExists('library_reviews');
        Schema::dropIfExists('library_progress');
        Schema::dropIfExists('library_books');
    }
};
