<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Страница родителя по ссылке + онлайн-оплата через ЮKassa.
 *
 * - users.parent_token — секрет в ссылке /p/<токен> (выдаёт админ на странице
 *   ученика, новая ссылка отключает старую).
 * - student_tariffs — цена ученика: админ сам вводит, сколько стоит обучение
 *   именно этому ученику (цены менялись, ученики пришли в разное время).
 *   Тариф с несколькими курсами — пакет: одна оплата продлевает все.
 * - online_payments — платёж в ЮKassa от создания до продления доступа.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('parent_token', 64)->nullable()->unique();
            $table->timestamp('parent_token_at')->nullable();
            $table->timestamp('parent_seen_at')->nullable();
        });

        // InnoDB явно: на сервере движок по умолчанию — MyISAM, а без InnoDB
        // не работают ни внешние ключи, ни lockForUpdate() в OnlinePayments::apply()
        // (защита от двойного продления доступа).
        Schema::create('student_tariffs', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('amount_cents');
            $table->foreignId('set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('course_user', function (Blueprint $table) {
            $table->foreignId('tariff_id')->nullable()->constrained('student_tariffs')->nullOnDelete();
        });

        Schema::create('online_payments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->id();
            // Адрес возврата из ЮKassa — /pay/return/<uuid>: по нему страница
            // находит платёж без входа (родитель платит без пароля).
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tariff_id')->nullable()->constrained('student_tariffs')->nullOnDelete();
            $table->json('course_ids');
            $table->unsignedInteger('amount_cents');
            $table->string('currency', 3)->default('RUB');
            $table->string('payer', 16); // student | parent
            $table->string('provider', 16)->default('yookassa');
            $table->string('provider_payment_id', 64)->nullable()->unique();
            $table->uuid('idempotence_key');
            $table->string('status', 24)->default('new'); // new | pending | succeeded | canceled | error
            $table->text('confirmation_url')->nullable();
            $table->string('cancel_reason', 64)->nullable();
            $table->boolean('is_test')->default(false);
            $table->json('payment_ids')->nullable(); // строки payments, созданные при продлении
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('applied_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            // Самозанятый: чек в «Мой налог» выбивается вручную (ЮKassa этого
            // больше не делает) — отметка, что чек выбит.
            $table->timestamp('receipt_done_at')->nullable();
            $table->foreignId('receipt_done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('online_payments');
        Schema::table('course_user', function (Blueprint $table) {
            $table->dropConstrainedForeignId('tariff_id');
        });
        Schema::dropIfExists('student_tariffs');
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['parent_token']);
            $table->dropColumn(['parent_token', 'parent_token_at', 'parent_seen_at']);
        });
    }
};
