<?php

namespace App\Service\Trainers;

use App\Models\MapRun;
use App\Models\User;
use App\Service\Dates\HistAccess;
use App\Service\Maps\MapTrainer;
use Illuminate\Support\Carbon;

/**
 * Тренажёр карт на дашборде и в «Качалке». «Повторение» — этапы карт,
 * которые ждут сегодня; «новое» — можно открыть новую карту.
 */
class MapsTrainerCard implements Trainer
{
    public function __construct(private HistAccess $access, private MapTrainer $trainer)
    {
    }

    public function title(): string
    {
        return 'Карты';
    }

    public function url(): string
    {
        return route('student.maps.index');
    }

    public function availableFor(User $user): bool
    {
        // Пока выключен (FEATURE_MAPS) — станции нет нигде (и в зале, см. TrainerGym).
        return \App\Support\Feature::on(\App\Support\Feature::MAPS) && $this->access->allows($user);
    }

    public function words(): array
    {
        return [
            'what' => ['карта', 'карты', 'карт'],
            'new_what' => ['новая карта', 'новые карты', 'новых карт'],
            'items' => 'карты',
            'new_items' => 'новые карты',
        ];
    }

    public function statusFor(User $user): array
    {
        $o = $this->trainer->overview($user);
        $due = min($o['due'], (int) config('maps.daily_limit', 4));
        $newOpen = $o['new'] === 'available';

        [$situation, $count, $kind] = match (true) {
            $due > 0 => [$o['overdue'] > 0 ? self::OVERDUE : self::REVIEW, $due, 'review'],
            $newOpen => [self::NEW, (int) config('maps.new_per_day', 1), 'learn'],
            default => [self::DONE, 0, null],
        };

        $next = null;
        if ($situation === self::DONE && $o['next'] && $o['next']->isSameDay(Carbon::tomorrow())) {
            $next = $this->trainer->dueCount($user, Carbon::tomorrow()->toDateString());
        }

        return [
            'pending' => $due + ($newOpen ? 1 : 0),
            'situation' => $situation,
            'count' => $count,
            'next' => $next,
            'kind' => $kind,
        ];
    }

    /** Заход в карту = «сессия»: знакомство — learn, остальное — review. */
    public function planSessions(User $user, int $limit): array
    {
        return MapRun::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->limit($limit)
            ->get()
            ->map(fn (MapRun $r) => [
                'kind' => $r->stage === 2 ? 'learn' : 'review',
                'items' => 1,
                'seconds' => (int) $r->seconds,
                'finished_at' => $r->created_at,
                'day' => $r->day->toDateString(),
            ])
            ->all();
    }
}
