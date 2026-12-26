<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Способ оплаты: сначала выбранный на сайте, после оплаты — чем заплатили по данным ЮKassa. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('online_payments', function (Blueprint $table) {
            $table->string('payment_method', 32)->nullable()->after('provider');
        });
    }

    public function down(): void
    {
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn('payment_method'));
    }
};
