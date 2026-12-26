<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * За какой период цена ученика: 30 — месяц, 14 — полмесяца. Раньше сумма
 * хранилась без периода, и онлайн-оплата брала месячную цену за две недели.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_tariffs', function (Blueprint $table) {
            $table->unsignedSmallInteger('interval_days')->default(30)->after('amount_cents');
        });
        Schema::table('online_payments', function (Blueprint $table) {
            $table->unsignedSmallInteger('interval_days')->nullable()->after('amount_cents');
        });

        // Уже заведённые цены платящих раз в две недели: явно половинная сумма
        // (месячные цены — от 4300 за курс и от 6400 за пакет) — за полмесяца.
        // Остальные остаются месячными, админ увидит их в «Проверьте цену».
        $tariffs = DB::table('student_tariffs as t')
            ->join('course_user as cu', 'cu.tariff_id', '=', 't.id')
            ->whereIn('cu.status', ['active', 'suspended'])
            ->groupBy('t.id', 't.amount_cents')
            ->havingRaw('MAX(CASE WHEN cu.billing_interval_days = 14 THEN 1 ELSE 0 END) = 1')
            ->selectRaw('t.id, t.amount_cents, COUNT(*) as courses')
            ->get();
        foreach ($tariffs as $t) {
            if ($t->amount_cents <= ($t->courses > 1 ? 500000 : 350000)) {
                DB::table('student_tariffs')->where('id', $t->id)->update(['interval_days' => 14]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('student_tariffs', fn (Blueprint $table) => $table->dropColumn('interval_days'));
        Schema::table('online_payments', fn (Blueprint $table) => $table->dropColumn('interval_days'));
    }
};
