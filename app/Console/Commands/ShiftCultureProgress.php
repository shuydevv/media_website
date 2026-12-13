<?php

namespace App\Console\Commands;

use App\Models\CultureItem;
use App\Models\CultureSession;
use App\Models\User;
use App\Models\UserCulture;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ShiftCultureProgress extends Command
{
    protected $signature = 'culture:shift
        {user : Email или ID ученика}
        {days=1 : На сколько дней назад сдвинуть}
        {--reset : Вместо сдвига стереть весь прогресс ученика в тренажёре}
        {--open-all : Вместо сдвига положить ученику в «Мой музей» все экспонаты (для проверки карточек; повторение — через год)}';

    protected $description = 'Сдвигает прогресс ученика в тренажёре культуры в прошлое — чтобы проверить «следующий день»';

    public function handle(): int
    {
        $identifier = $this->argument('user');
        $user = is_numeric($identifier)
            ? User::find($identifier)
            : User::where('email', $identifier)->first();

        if (!$user) {
            $this->error("Пользователь \"{$identifier}\" не найден.");

            return self::FAILURE;
        }

        if ($this->option('reset')) {
            UserCulture::where('user_id', $user->id)->delete();
            CultureSession::where('user_id', $user->id)->delete();
            $this->info("Готово: прогресс {$user->email} в тренажёре культуры стёрт (корм не тронут).");

            return self::SUCCESS;
        }

        if ($this->option('open-all')) {
            $have = UserCulture::where('user_id', $user->id)->pluck('culture_item_id')->all();
            $today = now()->toDateString();
            $added = 0;
            foreach (CultureItem::active()->whereNotIn('id', $have)->pluck('id') as $id) {
                UserCulture::create([
                    'user_id' => $user->id, 'culture_item_id' => $id, 'step' => 0,
                    'learned_on' => $today, 'due_on' => now()->addYear()->toDateString(),
                ]);
                $added++;
            }
            $this->info("Готово: {$user->email} — открыто ещё {$added} экспонатов (повторение — через год). Убрать: --reset.");

            return self::SUCCESS;
        }

        $days = max(1, (int) $this->argument('days'));

        DB::transaction(function () use ($user, $days) {
            foreach (UserCulture::where('user_id', $user->id)->get() as $row) {
                $row->due_on = $row->due_on->subDays($days);
                $row->learned_on = $row->learned_on->subDays($days);
                $row->last_reviewed_on = $row->last_reviewed_on?->subDays($days);
                $row->save();
            }
            foreach (CultureSession::where('user_id', $user->id)->get() as $session) {
                $session->day = $session->day->subDays($days);
                $session->save();
            }
        });

        $due = UserCulture::where('user_id', $user->id)->whereDate('due_on', '<=', now()->toDateString())->count();
        $this->info("Готово: {$user->email} — сдвиг на {$days} дн., ждут повторения: {$due}.");

        return self::SUCCESS;
    }
}
