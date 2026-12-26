<?php

namespace App\Console\Commands;

use App\Models\CourseUser;
use App\Models\User;
use App\Service\Payments\Tariffs;
use App\Support\Money;
use Illuminate\Console\Command;

/**
 * Цены для старых учеников — по их последней оплате (Tariffs::suggestions):
 * сумма и курсы пакета. Без --apply только показывает, что будет заведено.
 * Ученики, у которых тариф уже есть, не трогаются.
 */
class SeedTariffsFromPayments extends Command
{
    protected $signature = 'tariffs:from-payments {--apply : записать, без него — только показать}';

    protected $description = 'Завести ученикам цены по их последней оплате';

    public function handle(Tariffs $tariffs): int
    {
        $userIds = CourseUser::whereIn('status', ['active', 'suspended'])
            ->whereNull('tariff_id')
            ->distinct()
            ->pluck('user_id');

        $rows = [];
        $count = 0;
        User::whereIn('id', $userIds)->where('is_demo', false)->orderBy('id')->chunk(200, function ($users) use ($tariffs, &$rows, &$count) {
            foreach ($users as $user) {
                foreach ($tariffs->suggestions($user) as $s) {
                    // «Раз в 2 недели»: за какой период была оплата, неизвестно — такие в списке «Без цены».
                    if (CourseUser::where('user_id', $user->id)->whereIn('course_id', $s['course_ids'])->where('billing_interval_days', 14)->exists()) {
                        continue;
                    }
                    $titles = \App\Models\Course::whereIn('id', $s['course_ids'])->pluck('title')->implode(' + ');
                    $rows[] = [$user->id, trim($user->first_name.' '.$user->last_name) ?: $user->name, $titles, Money::format($s['amountCents']), $s['paidAt']->format('d.m.Y')];
                    if ($this->option('apply')) {
                        $tariffs->save($user, $s['course_ids'], $s['amountCents']);
                    }
                    $count++;
                }
            }
        });

        $this->table(['id', 'Ученик', 'Курсы', 'Цена', 'Последняя оплата'], $rows);
        $this->info($this->option('apply') ? "Заведено цен: {$count}." : "Будет заведено цен: {$count}. Запустите с --apply, чтобы записать.");

        return self::SUCCESS;
    }
}
