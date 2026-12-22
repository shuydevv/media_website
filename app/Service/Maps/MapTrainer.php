<?php

namespace App\Service\Maps;

use App\Models\HistMap;
use App\Models\MapRun;
use App\Models\User;
use App\Models\UserMap;
use App\Service\FishFoodService;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Тренажёр карт: этапы карты у ученика, уровни эпох, корм.
 * Правила — docs/maps/Тренажёр карт — механика.md.
 *
 * Этап (user_maps.stage) — последний пройденный: 2 после знакомства
 * (этапы 1 и 2 — один заход), 3, 4, 5 (освоена). Следующий заход —
 * nextStage(): этап stage+1, после 5 — повторение (REVIEW).
 */
class MapTrainer
{
    public const REVIEW = 6;

    public function __construct(private FishFoodService $fish)
    {
    }

    public function today(): string
    {
        return now()->toDateString();
    }

    /** @return Collection<int, HistMap> */
    public function maps(): Collection
    {
        return HistMap::active()->orderBy('epoch')->orderBy('level')->orderBy('sort_order')->get();
    }

    /** @return Collection<int, UserMap> keyed by hist_map_id */
    public function progress(User $user): Collection
    {
        return UserMap::where('user_id', $user->id)->get()->keyBy('hist_map_id');
    }

    /**
     * Открытый уровень эпохи: N+1 — когда все карты уровней ≤ N прошли
     * этап unlock_stage.
     */
    public function openLevel(Collection $maps, Collection $progress, int $epoch): int
    {
        $need = (int) config('maps.unlock_stage', 3);
        $levels = $maps->where('epoch', $epoch)->groupBy('level')->sortKeys();
        $open = 1;
        foreach ($levels as $level => $items) {
            if ($level > $open) {
                break;
            }
            $done = $items->every(fn (HistMap $m) => (int) optional($progress->get($m->id))->stage >= $need);
            if ($done) {
                $open = $level + 1;
            }
        }

        return min($open, max(1, (int) $levels->keys()->max()));
    }

    public function nextStage(?UserMap $row): int
    {
        if (!$row) {
            return 2;
        }

        return $row->stage >= 5 ? self::REVIEW : $row->stage + 1;
    }

    public function isDue(?UserMap $row): bool
    {
        return $row !== null && $row->due_on->toDateString() <= $this->today();
    }

    public function overdueCount(User $user): int
    {
        return UserMap::where('user_id', $user->id)->whereDate('due_on', '<', $this->today())->count();
    }

    public function dueCount(User $user, ?string $day = null): int
    {
        return UserMap::where('user_id', $user->id)->whereDate('due_on', '<=', $day ?? $this->today())->count();
    }

    public function newStartedToday(User $user): int
    {
        return UserMap::where('user_id', $user->id)->whereDate('started_on', $this->today())->count();
    }

    /** Можно ли начать новую карту сегодня (и почему нет). */
    public function newState(User $user): string
    {
        if ($this->overdueCount($user) > 0) {
            return 'blocked_due';
        }
        if ($this->newStartedToday($user) >= (int) config('maps.new_per_day', 1)) {
            return 'done_today';
        }

        return 'available';
    }

    /**
     * Что ученик может сделать с картой сейчас: 'start' (новая, можно начать),
     * 'run' (этап ждёт), 'wait' (этап позже), 'locked' (уровень закрыт),
     * 'new_blocked' (новая, но сегодня нельзя).
     */
    public function mapState(User $user, HistMap $map, Collection $maps, Collection $progress): string
    {
        $row = $progress->get($map->id);
        if ($row) {
            return $this->isDue($row) ? 'run' : 'wait';
        }
        if ($map->level > $this->openLevel($maps, $progress, $map->epoch)) {
            return 'locked';
        }

        return $this->newState($user) === 'available' ? 'start' : 'new_blocked';
    }

    /** Сводка для главной, карточки «Качалки» и плана дня. */
    public function overview(User $user): array
    {
        $progress = $this->progress($user);
        $due = $progress->filter(fn (UserMap $r) => $this->isDue($r));
        $next = $progress->reject(fn (UserMap $r) => $this->isDue($r))->sortBy('due_on')->first();

        return [
            'due' => $due->count(),
            'overdue' => $this->overdueCount($user),
            'new' => $this->newState($user),
            'started' => $progress->count(),
            'mastered' => $progress->where('stage', '>=', 5)->count(),
            'next' => $next ? $next->due_on : null,
        ];
    }

    /** Карты, которые ждут сегодня, — сначала просроченные и ранние этапы. */
    public function dueMaps(User $user): Collection
    {
        return UserMap::with('map')->where('user_id', $user->id)->whereDate('due_on', '<=', $this->today())
            ->orderBy('due_on')->orderBy('stage')->get()->filter(fn ($r) => $r->map && $r->map->is_active)->values();
    }

    /**
     * Запись результата захода. Проверяет, что этап сейчас доступен, двигает
     * этап и срок, начисляет корм (раз в день на карту за пройденный этап).
     */
    public function finish(User $user, HistMap $map, int $stage, int $correct, int $total, int $seconds): array
    {
        $total = max(1, min(60, $total));
        $correct = max(0, min($total, $correct));

        return DB::transaction(function () use ($user, $map, $stage, $correct, $total, $seconds) {
            $row = UserMap::where('user_id', $user->id)->where('hist_map_id', $map->id)->lockForUpdate()->first();
            $expected = $this->nextStage($row);
            if ($stage !== $expected) {
                throw new DomainException('stage');
            }
            if ($row && !$this->isDue($row)) {
                throw new DomainException('not_due');
            }
            if (!$row) {
                $maps = $this->maps();
                $progress = $this->progress($user);
                $state = $this->mapState($user, $map, $maps, $progress);
                if ($state !== 'start') {
                    throw new DomainException($state);
                }
            }

            $today = $this->today();
            // Знакомство засчитывается всегда: это первая встреча с картой.
            $passed = $stage === 2 || $correct >= ceil($total * (float) config('maps.pass_share', 0.7));

            if (!$row) {
                $row = new UserMap(['user_id' => $user->id, 'hist_map_id' => $map->id, 'started_on' => $today]);
            }

            if ($stage === self::REVIEW) {
                $row->reviews++;
                if ($passed) {
                    $row->due_on = now()->addDays((int) config('maps.review_days', 21))->toDateString();
                } else {
                    // Забыл — назад на этап «без подсказок».
                    $row->lapses++;
                    $row->stage = 2;
                    $row->due_on = now()->addDay()->toDateString();
                }
            } elseif ($passed) {
                $row->stage = $stage;
                $row->due_on = now()->addDays((int) (config('maps.intervals')[$stage] ?? 1))->toDateString();
            } else {
                $row->due_on = now()->addDay()->toDateString();
            }
            $row->last_on = $today;
            $row->save();

            $corm = 0;
            if ($passed) {
                $already = MapRun::where('user_id', $user->id)->where('hist_map_id', $map->id)
                    ->whereDate('day', $today)->where('corm', '>', 0)->exists();
                if (!$already) {
                    $corm = (int) (config('maps.corm')[$stage === self::REVIEW ? 'review' : $stage] ?? 0);
                }
            }

            MapRun::create([
                'user_id' => $user->id, 'hist_map_id' => $map->id, 'stage' => $stage,
                'correct' => $correct, 'total' => $total, 'passed' => $passed, 'corm' => $corm,
                'seconds' => max(0, min(3600, $seconds)), 'day' => $today,
            ]);

            if ($corm > 0) {
                $this->fish->awardTermSession($user, $corm);
            }

            return [
                'passed' => $passed, 'corm' => $corm, 'stage' => (int) $row->stage,
                'due_on' => $row->due_on->toDateString(), 'mastered' => $row->stage >= 5,
            ];
        });
    }
}
