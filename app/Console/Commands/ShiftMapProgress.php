<?php

namespace App\Console\Commands;

use App\Models\MapRun;
use App\Models\User;
use App\Models\UserMap;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ShiftMapProgress extends Command
{
    protected $signature = 'maps:shift
        {user : Email или ID ученика}
        {days=1 : На сколько дней назад сдвинуть}
        {--reset : Вместо сдвига стереть весь прогресс ученика в тренажёре карт}';

    protected $description = 'Сдвигает прогресс ученика в тренажёре карт в прошлое — чтобы проверить «следующий день»';

    public function handle(): int
    {
        $id = $this->argument('user');
        $user = is_numeric($id) ? User::find($id) : User::where('email', $id)->first();
        if (!$user) {
            $this->error("Пользователь \"{$id}\" не найден.");

            return self::FAILURE;
        }
        if ($this->option('reset')) {
            UserMap::where('user_id', $user->id)->delete();
            MapRun::where('user_id', $user->id)->delete();
            $this->info("Готово: прогресс {$user->email} в картах стёрт (корм не тронут).");

            return self::SUCCESS;
        }
        $days = max(1, (int) $this->argument('days'));
        foreach (['due_on', 'started_on', 'last_on'] as $col) {
            UserMap::where('user_id', $user->id)->whereNotNull($col)
                ->update([$col => DB::raw($this->minus($col, $days))]);
        }
        MapRun::where('user_id', $user->id)->update(['day' => DB::raw($this->minus('day', $days))]);
        $this->info("Готово: прогресс {$user->email} в картах сдвинут на {$days} дн. назад.");

        return self::SUCCESS;
    }

    private function minus(string $col, int $days): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "date({$col}, '-{$days} day')"
            : "DATE_SUB({$col}, INTERVAL {$days} DAY)";
    }
}
