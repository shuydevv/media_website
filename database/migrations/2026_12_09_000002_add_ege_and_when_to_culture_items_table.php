<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * bank_hits — сколько заданий банка ЕГЭ упоминают экспонат или его автора
     * (значок частоты). «Когда» (data_culture/tools/when.py): when_label —
     * часть века / десятилетие для карточки, when_q — [верно, неверно] для
     * суждения о времени, ruler / ruler_q — правитель и [верно, [неверно…]].
     */
    public function up(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->unsignedSmallInteger('bank_hits')->default(0)->after('level');
            $table->string('when_label', 60)->nullable()->after('date_label');
            $table->json('when_q')->nullable()->after('when_label');
            $table->string('ruler', 60)->nullable()->after('when_q');
            $table->json('ruler_q')->nullable()->after('ruler');
        });
    }

    public function down(): void
    {
        Schema::table('culture_items', function (Blueprint $table) {
            $table->dropColumn(['bank_hits', 'when_label', 'when_q', 'ruler', 'ruler_q']);
        });
    }
};
