<?php

namespace App\Service\Culture;

use App\Models\CultureItem;
use App\Models\CultureSession;
use App\Models\User;
use App\Models\UserCulture;
use App\Service\FishFoodService;
use App\Service\Terms\SessionReward;
use App\Service\Terms\TermSchedule;
use App\Service\Trainers\CultureTrainerCard;
use App\Service\Trainers\DailyPlanService;
use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Сессии тренажёра культуры. Расписание и корм — как у личностей
 * (App\Service\Persons\PersonTrainer); отличия (docs/culture/Тренажёр
 * культуры — механика.md):
 *
 *  - Экскурсия (learn) — 6 экспонатов одного зала-эпохи: сначала все
 *    карточки, потом «экзамен смотрителя» — по заданию на экспонат; ошибка
 *    возвращает экспонат в конец очереди. Одна экскурсия в день. Уровень 2
 *    открывается после 70 % уровня 1 по всем залам, 3 — после 70 % уровня 2;
 *  - Повторение — каждому экспонату одно задание; вид выбирает
 *    CultureTaskBuilder (давнее всего не выпадавший из возможных). В конце —
 *    «Соответствие как в ЕГЭ», на расписание и корм не влияет;
 *  - свободной тренировки нет, игры — во второй версии.
 *
 * Состояние (culture_sessions.state): queue — очередь {t: id экспоната,
 * s: card|exam|task|match, task?: вид}, first — первая попытка по экспонату,
 * done — пройденные, current — текущий шаг (задание целиком, с ответом).
 */
class CultureTrainer
{
    private TermSchedule $schedule;

    private SessionReward $reward;

    private ?CultureTaskBuilder $builder = null;

    public function __construct(private FishFoodService $fish)
    {
        $this->schedule = new TermSchedule(config('culture.intervals'));
        $this->reward = new SessionReward(config('culture.corm'));
    }

    public function today(): string
    {
        return now()->toDateString();
    }

    /*
    |--------------------------------------------------------------------------
    | Что доступно сегодня
    |--------------------------------------------------------------------------
    */

    public function overview(User $user): array
    {
        $today = $this->today();
        $dueCount = $this->dueQuery($user, $today)->count();
        $learnedCount = $this->learnedQuery($user)->count();

        $reviewToday = $this->sessionOf($user, CultureSession::KIND_REVIEW, $today);
        $limit = $this->planCap($user, 'review', (int) config('culture.daily_review_limit'));

        if ($reviewToday && !$reviewToday->finished_at) {
            $review = ['status' => 'in_progress', 'count' => $this->remainingCount($reviewToday)];
        } elseif ($reviewToday) {
            $review = ['status' => 'done', 'count' => 0, 'carried' => $dueCount, 'next' => $this->nextReview($user, $today)];
        } elseif ($dueCount > 0) {
            $review = ['status' => 'available', 'count' => min($dueCount, $limit), 'carried' => max(0, $dueCount - $limit)];
        } else {
            $review = ['status' => 'empty', 'count' => 0, 'next' => $this->nextReview($user, $today)];
        }

        $learnToday = CultureSession::where('user_id', $user->id)->where('kind', CultureSession::KIND_LEARN)
            ->whereDate('day', $today)->latest('id')->get();
        $open = $learnToday->firstWhere('finished_at', null);
        $hasNew = $this->hasNew($user);

        if ($open) {
            $learn = ['status' => 'in_progress', 'count' => $this->remainingCount($open), 'hall' => $open->hall];
        } elseif ($learnToday->count() >= (int) config('culture.batch_per_day')) {
            $learn = ['status' => 'done_today', 'count' => 0];
        } elseif (!$hasNew) {
            $learn = ['status' => 'all_learned', 'count' => 0];
        } elseif ($dueCount > 0 && !($reviewToday && $reviewToday->finished_at)) {
            // Как у личностей: пройденное повторение дня открывает новое,
            // даже если часть экспонатов не влезла в потолок и ждёт завтра.
            $learn = ['status' => 'blocked_due', 'count' => 0];
        } else {
            // По умолчанию Муза собирает экскурсию из разных залов (решение автора 13.12.2026).
            $learn = ['status' => 'available', 'count' => $this->nextBatch($user)->count()];
        }

        return compact('review', 'learn', 'dueCount', 'learnedCount');
    }

    /** Самый высокий открытый уровень: следующий — после 70 % предыдущего по всем залам. */
    public function openLevel(User $user): int
    {
        $learned = $this->learnedIds($user);
        $percent = (int) config('culture.level_open_percent');
        $open = 1;
        foreach (array_keys(CultureItem::LEVELS) as $level) {
            if ($level === 1) {
                continue;
            }
            $prev = CultureItem::active()->where('level', $level - 1)->pluck('id');
            if ($prev->isEmpty() || $prev->intersect($learned)->count() * 100 < $prev->count() * $percent) {
                break;
            }
            $open = $level;
        }

        return $open;
    }

    /**
     * Залы: сколько всего, сколько открыто, сколько можно открыть сейчас
     * (неоткрытые на открытых уровнях).
     *
     * @return array<int, array{n: int, title: string, dates: string, total: int, learned: int, available: int}>
     */
    public function halls(User $user): array
    {
        $learned = array_flip($this->learnedIds($user)->all());
        $level = $this->openLevel($user);
        $items = CultureItem::active()->get(['id', 'hall', 'level']);

        $halls = [];
        foreach (config('culture.halls') as $n => $hall) {
            $ofHall = $items->where('hall', $n);
            $halls[$n] = [
                'n' => $n,
                'title' => $hall['title'],
                'dates' => $hall['dates'],
                'total' => $ofHall->count(),
                'learned' => $ofHall->filter(fn ($i) => isset($learned[$i->id]))->count(),
                'available' => $ofHall->filter(fn ($i) => !isset($learned[$i->id]) && $i->level <= $level)->count(),
            ];
        }

        return $halls;
    }

    /** Есть ли что открыть на открытых уровнях (в любом зале). */
    public function hasNew(User $user): bool
    {
        return CultureItem::active()->whereNotIn('id', $this->learnedIds($user))
            ->where('level', '<=', $this->openLevel($user))->exists();
    }

    /**
     * Экспонаты следующей экскурсии. Без выбора — из всех залов, с выбором —
     * из отмеченных. Сначала самый лёгкий из оставшихся уровней; внутри уровня
     * — по кругу по залам (первыми — где неоткрытого больше), чтобы экскурсия
     * шла по разным залам и залы открывались равномерно. В зале — по порядку
     * базы. Показываются по порядку залов — от древности к XX веку.
     *
     * @param  int[]|null  $halls
     */
    public function nextBatch(User $user, ?array $halls = null): Collection
    {
        $limit = $this->planCap($user, 'learn', (int) config('culture.batch_size'));
        $left = CultureItem::active()
            ->whereNotIn('id', $this->learnedIds($user))
            ->where('level', '<=', $this->openLevel($user))
            ->when($halls, fn ($q) => $q->whereIn('hall', $halls))
            ->orderBy('level')->orderBy('sort_order')
            ->get();

        $picked = [];
        foreach ($left->groupBy('level')->sortKeys() as $ofLevel) {
            $byHall = $ofLevel->groupBy('hall')->map(fn ($c) => $c->values()->all())->all();
            // Порядок обхода: больше неоткрытого — раньше, при равенстве — раньше по времени.
            uksort($byHall, fn ($a, $b) => [count($byHall[$b]), $a] <=> [count($byHall[$a]), $b]);
            while (count($picked) < $limit && $byHall !== []) {
                foreach (array_keys($byHall) as $hall) {
                    if (count($picked) >= $limit) {
                        break;
                    }
                    $picked[] = array_shift($byHall[$hall]);
                    if ($byHall[$hall] === []) {
                        unset($byHall[$hall]);
                    }
                }
            }
            if (count($picked) >= $limit) {
                break;
            }
        }

        return collect($picked)->sortBy([['hall', 'asc'], ['sort_order', 'asc']])->values();
    }

    /** @return array{date: Carbon, count: int}|null */
    public function nextReview(User $user, string $today): ?array
    {
        $date = $this->learnedQuery($user)->whereDate('user_culture.due_on', '>', $today)->min('user_culture.due_on');
        if ($date === null) {
            return null;
        }
        $date = Carbon::parse($date)->startOfDay();

        return ['date' => $date, 'count' => $this->dueQuery($user, $date->toDateString())->count()];
    }

    public function dueTomorrow(User $user): int
    {
        return $this->dueQuery($user, now()->addDay()->toDateString())->count();
    }

    public function overdueCount(User $user): int
    {
        return $this->learnedQuery($user)->whereDate('user_culture.due_on', '<', $this->today())->count();
    }

    public function doneCount(CultureSession $session): int
    {
        $state = $session->state;
        $current = $state['current'] ?? null;
        $answeredRight = ($current['answer']['correct'] ?? false) && ($current['type'] ?? null) !== 'card';

        return count($state['done'] ?? []) + ($answeredRight ? 1 : 0);
    }

    public function totalCount(CultureSession $session): int
    {
        return (int) $session->total;
    }

    public function remainingCount(CultureSession $session): int
    {
        return max(0, $this->totalCount($session) - $this->doneCount($session));
    }

    public function learnedIds(User $user): Collection
    {
        return UserCulture::where('user_id', $user->id)->pluck('culture_item_id')->map(fn ($id) => (int) $id);
    }

    private function dueQuery(User $user, string $date)
    {
        return $this->learnedQuery($user)->whereDate('user_culture.due_on', '<=', $date);
    }

    private function learnedQuery(User $user)
    {
        return UserCulture::query()
            ->join('culture_items', 'culture_items.id', '=', 'user_culture.culture_item_id')
            ->where('culture_items.is_active', true)
            ->where('user_culture.user_id', $user->id);
    }

    private function sessionOf(User $user, string $kind, string $day): ?CultureSession
    {
        return CultureSession::where('user_id', $user->id)->where('kind', $kind)->whereDate('day', $day)->latest('id')->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Запуск
    |--------------------------------------------------------------------------
    */

    /** @throws DomainException если сессия этого вида сейчас недоступна */
    /** @param int[] $halls выбранные учеником залы экскурсии; пусто — Муза берёт из всех */
    public function start(User $user, string $kind, array $halls = []): CultureSession
    {
        return DB::transaction(function () use ($user, $kind, $halls) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $today = $this->today();
            $this->closeStale($user, $today);

            $status = $this->overview($user)[$kind]['status'] ?? null;
            if ($status === 'in_progress') {
                return CultureSession::where('user_id', $user->id)->where('kind', $kind)->whereNull('finished_at')->latest('id')->first();
            }
            if ($status !== 'available') {
                throw new DomainException('Эта сессия сейчас недоступна.');
            }

            if ($kind === CultureSession::KIND_LEARN) {
                $batch = $this->nextBatch($user, $halls ?: null);
                $ids = $batch->pluck('id')->map(fn ($id) => (int) $id)->all();
                if ($ids === []) {
                    throw new DomainException('В выбранных залах сейчас нечего открывать.');
                }
                // Зал у сессии — только если все экспонаты из одного зала (подпись
                // «Экскурсия · зал», ссылка «Мой музей» на этот зал).
                $oneHall = $batch->pluck('hall')->unique();
                $hall = $oneHall->count() === 1 ? (int) $oneHall->first() : null;
                $exam = $ids;
                shuffle($exam);
                $state = $this->emptyState() + ['items' => $ids];
                $state['queue'] = array_merge(
                    array_map(fn ($id) => ['t' => $id, 's' => 'card'], $ids),
                    array_map(fn ($id) => ['t' => $id, 's' => 'exam'], $exam),
                );
                $total = count($ids);
            } else {
                [$state, $total] = $this->newReviewState($user, $today);
            }

            return CultureSession::create([
                'user_id' => $user->id,
                'kind' => $kind,
                'day' => $today,
                'hall' => $kind === CultureSession::KIND_LEARN ? $hall : null,
                'state' => $state,
                'total' => $total,
                'correct_first' => 0,
            ]);
        });
    }

    private function emptyState(): array
    {
        return ['queue' => [], 'first' => [], 'done' => [], 'match' => [], 'current' => null, 'n' => 0];
    }

    private function closeStale(User $user, string $today): void
    {
        CultureSession::where('user_id', $user->id)
            ->whereNull('finished_at')
            ->whereDate('day', '<', $today)
            ->update(['finished_at' => now(), 'corm_awarded' => 0]);
    }

    /** Повторение: вид задания выбирается сразу для всей очереди — так подряд не идут одинаковые. */
    private function newReviewState(User $user, string $today): array
    {
        $rows = $this->dueQuery($user, $today)
            ->orderBy('user_culture.due_on')->orderBy('user_culture.step')->orderBy('user_culture.id')
            ->limit($this->planCap($user, 'review', (int) config('culture.daily_review_limit')))
            ->get(['user_culture.culture_item_id', 'user_culture.step', 'user_culture.task_log']);

        $builder = $this->builder();
        $hardFrom = (int) config('culture.hard_from_step');
        $every = max(1, (int) config('culture.develop_every'));
        $queue = [];
        $previous = null;
        foreach ($rows as $row) {
            $item = $builder->picker()->get((int) $row->culture_item_id);
            if (!$item) {
                continue;
            }
            $log = is_array($row->task_log) ? $row->task_log : (json_decode((string) $row->task_log, true) ?: []);
            $type = $builder->chooseType($builder->candidates($item, (int) $row->step, $hardFrom), $log, $previous);
            if ($type === null) {
                continue;
            }
            $entry = ['t' => (int) $item['id'], 's' => 'task', 'task' => $type];
            // «Проявка» — изредка вместо «Что это?» по картинке, для неожиданности.
            if ($type === CultureTaskBuilder::WHAT && $item['image'] && random_int(1, $every) === 1) {
                $entry['develop'] = true;
            }
            $queue[] = $entry;
            $previous = $type;
        }

        $ids = array_column($queue, 't');
        if (count($ids) >= (int) config('culture.match_rows')) {
            $queue[] = ['t' => 0, 's' => 'match', 'ids' => $ids];
        }

        return [['queue' => $queue] + $this->emptyState(), count($ids)];
    }

    /*
    |--------------------------------------------------------------------------
    | Действия ученика
    |--------------------------------------------------------------------------
    */

    public function prepare(CultureSession $session): CultureSession
    {
        return $this->mutate($session, fn () => null);
    }

    /** Карточка экскурсии: «Дальше». */
    public function card(CultureSession $session): CultureSession
    {
        return $this->mutate($session, function (array &$state) {
            if (($state['current']['type'] ?? null) !== 'card') {
                return;
            }
            array_shift($state['queue']);
            $state['current'] = null;
            $state['n']++;
            $state['flash'] = 'card';
        });
    }

    /** Задания с одним ответом (what, who, style, odd): индекс варианта. */
    public function choose(CultureSession $session, int $choice): CultureSession
    {
        return $this->mutate($session, function (array &$state, CultureSession $session) use ($choice) {
            $current = $state['current'] ?? null;
            $type = $current['type'] ?? null;
            if (!in_array($type, [CultureTaskBuilder::WHAT, CultureTaskBuilder::WHO, CultureTaskBuilder::STYLE, CultureTaskBuilder::ODD], true)
                || $current['answer'] !== null || !isset($current['options'][$choice])) {
                return;
            }

            $picked = $current['options'][$choice];
            $correct = $type === CultureTaskBuilder::STYLE
                ? $picked === ($this->builder()->picker()->get((int) $current['item_id'])['style_group'] ?? null)
                : (int) $picked === (int) $current['item_id'];

            $state['current']['answer'] = ['choice' => $choice, 'correct' => $correct];
            $this->recordFirst($session, $state, (int) $current['item_id'], $type, $correct);
            $this->react($state, $correct);
        });
    }

    /** Задания с несколькими ответами (judge, peers): номера отмеченных. */
    public function pick(CultureSession $session, array $picked): CultureSession
    {
        return $this->mutate($session, function (array &$state, CultureSession $session) use ($picked) {
            $current = $state['current'] ?? null;
            $type = $current['type'] ?? null;
            if (!in_array($type, [CultureTaskBuilder::JUDGE, CultureTaskBuilder::PEERS], true) || $current['answer'] !== null) {
                return;
            }

            $size = $type === CultureTaskBuilder::JUDGE ? count($current['statements']) : count($current['options']);
            $picked = array_values(array_unique(array_filter(array_map('intval', $picked), fn ($i) => $i >= 0 && $i < $size)));
            sort($picked);
            if ($picked === []) {
                return;
            }

            $right = $type === CultureTaskBuilder::JUDGE
                ? array_keys(array_filter($current['statements'], fn ($s) => $s['ok']))
                : array_keys(array_filter($current['options'], fn ($id) => in_array((int) $id, $current['right'], true)));
            $correct = $picked === array_values($right);

            $state['current']['answer'] = ['picked' => $picked, 'correct' => $correct];
            $this->recordFirst($session, $state, (int) $current['item_id'], $type, $correct);
            $this->react($state, $correct);
        });
    }

    /** Соответствие: цифры по буквам, «0» — буква пропущена. Каждая буква — отдельно. */
    public function match(CultureSession $session, string $answer): CultureSession
    {
        return $this->mutate($session, function (array &$state) use ($answer) {
            $current = $state['current'] ?? null;
            if (($current['type'] ?? null) !== 'match' || $current['result'] !== null) {
                return;
            }

            $digits = str_split(substr(preg_replace('/\D/', '', $answer), 0, count($current['rows'])));
            $ok = [];
            foreach ($current['rows'] as $i => $id) {
                $digit = (int) ($digits[$i] ?? 0);
                $ok[] = $digit > 0 && (int) ($current['options'][$digit - 1] ?? 0) === (int) $id;
            }

            $state['current']['result'] = [
                'answer' => implode('', array_map(fn ($i) => $digits[$i] ?? '0', array_keys($current['rows']))),
                'ok' => $ok,
            ];
            $state['match'][] = ['ok' => count(array_filter($ok)), 'of' => count($ok)];
            $this->react($state, !in_array(false, $ok, true));
        });
    }

    /** «Далее» после ответа. */
    public function next(CultureSession $session): CultureSession
    {
        return $this->mutate($session, function (array &$state) {
            $current = $state['current'] ?? null;
            $type = $current['type'] ?? null;

            if ($type === 'match' && $current['result'] !== null) {
                array_shift($state['queue']);
                $state['current'] = null;
                $state['n']++;
                $state['flash'] = 'card';
            } elseif ($type !== 'card' && $type !== 'match' && ($current['answer'] ?? null) !== null) {
                $this->finishStep($state, (bool) $current['answer']['correct']);
            }
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Внутренняя механика
    |--------------------------------------------------------------------------
    */

    private function mutate(CultureSession $session, \Closure $action): CultureSession
    {
        return DB::transaction(function () use ($session, $action) {
            $locked = CultureSession::whereKey($session->id)->lockForUpdate()->first();
            if ($locked->finished_at) {
                return $locked;
            }

            $state = $locked->state;
            $state['flash'] = null;
            $action($state, $locked);
            $this->settle($locked, $state);

            $locked->state = $state;
            $locked->save();

            return $locked;
        });
    }

    private function settle(CultureSession $session, array &$state): void
    {
        $builder = $this->builder();
        while (($state['current'] ?? null) === null) {
            if ($state['queue'] === []) {
                $this->complete($session, $state);

                return;
            }

            $entry = $state['queue'][0];

            if ($entry['s'] === 'match') {
                $step = $this->newMatchStep($session, $entry['ids'] ?? []);
                if ($step === null) {
                    array_shift($state['queue']);
                    continue;
                }
                $state['current'] = $step;
                continue;
            }

            $id = (int) $entry['t'];
            $item = $builder->picker()->get($id);
            if (!$item) {
                // Экспонат скрыли перезаливкой прямо во время сессии.
                $state['queue'] = array_values(array_filter($state['queue'], fn ($i) => (int) $i['t'] !== $id));
                $state['done'][] = $id;
                continue;
            }

            $state['current'] = match ($entry['s']) {
                'card' => ['type' => 'card', 'item_id' => $id],
                'exam' => $builder->examTask($item),
                default => $builder->build($entry['task'], $item) ?? $builder->examTask($item),
            };
            if ($state['current'] === null) {
                array_shift($state['queue']);
                $state['done'][] = $id;
                continue;
            }
            if (!empty($entry['develop']) && $state['current']['type'] === CultureTaskBuilder::WHAT) {
                $state['current']['develop'] = true;
            }
        }
    }

    /** Соответствие: по очереди «памятник — автор» и «памятник — описание». */
    private function newMatchStep(CultureSession $session, array $ids): ?array
    {
        $learned = $this->learnedIds(User::find($session->user_id))->all();
        $finished = CultureSession::where('user_id', $session->user_id)->where('kind', CultureSession::KIND_REVIEW)->whereNotNull('finished_at')->count();
        $modes = $finished % 2 === 0 ? ['author', 'fact'] : ['fact', 'author'];
        foreach ($modes as $mode) {
            $set = $this->builder()->match($ids, $learned, $mode, (int) config('culture.match_rows'), (int) config('culture.match_extra'));
            if ($set !== null) {
                return ['type' => 'match', 'item_id' => 0] + $set + ['result' => null];
            }
        }

        return null;
    }

    private function finishStep(array &$state, bool $success): void
    {
        $item = array_shift($state['queue']);
        $state['current'] = null;
        $state['n']++;
        $state['flash'] = $success ? 'card' : 'again';

        if ($success) {
            $state['done'][] = (int) $item['t'];

            return;
        }
        // Ошибка — экспонат вернётся в конце, с новым набором вариантов.
        // «Проявку» второй раз не даём: картинка уже знакома.
        unset($item['develop']);
        $state['queue'][] = $item;
    }

    private function react(array &$state, bool $correct): void
    {
        $state['combo'] = $correct ? ($state['combo'] ?? 0) + 1 : 0;
        $state['flash'] = $correct ? 'correct' : 'wrong';
    }

    private function recordFirst(CultureSession $session, array &$state, int $id, string $type, bool $correct): void
    {
        if (array_key_exists($id, $state['first'])) {
            return;
        }
        $state['first'][$id] = $correct;

        if ($session->kind !== CultureSession::KIND_REVIEW) {
            return;
        }

        $row = UserCulture::where('user_id', $session->user_id)->where('culture_item_id', $id)->lockForUpdate()->first();
        if (!$row) {
            return;
        }

        $today = $this->today();
        $result = $this->schedule->afterReview((int) $row->step, $correct, $today);
        $log = $row->task_log ?? [];
        $log[$type] = (int) $row->reviews + 1;

        $row->step = $result['step'];
        $row->due_on = $result['due_on'];
        $row->last_reviewed_on = $today;
        $row->reviews = (int) $row->reviews + 1;
        $row->task_log = $log;
        $row->last_failed = !$correct;
        $row->save();
    }

    private function complete(CultureSession $session, array &$state): void
    {
        $today = $this->today();
        $state['current'] = null;

        if ($session->kind === CultureSession::KIND_LEARN) {
            $first = $this->schedule->afterLearning($today);
            foreach ($state['items'] as $id) {
                UserCulture::firstOrCreate(
                    ['user_id' => $session->user_id, 'culture_item_id' => $id],
                    [
                        'step' => $first['step'],
                        'due_on' => $first['due_on'],
                        'learned_on' => $today,
                        'task_log' => [],
                        'reviews' => 0,
                        'last_failed' => ($state['first'][$id] ?? true) === false,
                    ]
                );
            }
        }

        $session->correct_first = count(array_filter($state['first']));
        $session->total = count($state['first']);
        $session->finished_at = now();

        $corm = $session->day->toDateString() === $today
            ? $this->reward->corm((int) $session->correct_first, (int) $session->total)
            : 0;
        // Корм общий для всех тренажёров — то же начисление, что у терминов.
        $this->fish->awardTermSession(User::find($session->user_id), $corm);
        $session->corm_awarded = $corm;
    }

    /** Сборщик заданий на всех активных экспонатах (одна загрузка на запрос). */
    public function builder(): CultureTaskBuilder
    {
        if ($this->builder === null) {
            $pool = CultureItem::active()->orderBy('sort_order')->get()->map(fn (CultureItem $i) => self::asPick($i))->all();
            $styles = json_decode((string) @file_get_contents(base_path('docs/culture/styles.json')), true) ?: [];
            $this->builder = new CultureTaskBuilder(new CulturePicker($pool, $styles['conflicts'] ?? []), config('culture.cities', []));
        }

        return $this->builder;
    }

    public static function asPick(CultureItem $item): array
    {
        return [
            'id' => (int) $item->id,
            'hall' => (int) $item->hall,
            'kind' => $item->kind,
            'title' => $item->title,
            'author' => $item->author,
            'author_asked' => $item->authorAsked(),
            'date_label' => $item->date_label,
            'when_q' => $item->when_q,
            'ruler_q' => $item->ruler_q,
            'year' => (int) $item->year,
            'year_from' => (int) $item->year_from,
            'year_to' => (int) $item->year_to,
            'city' => $item->city,
            'style_group' => $item->style_group,
            'genre' => $item->genre,
            'fact' => $item->fact,
            'image' => $item->image_path !== null,
            'level' => (int) $item->level,
        ];
    }

    /** Потолок сессии: пока тренажёр в «Плане на сегодня» и пункт не сделан — квота плана. */
    private function planCap(User $user, string $kind, int $limit): int
    {
        $quota = app(DailyPlanService::class)->quota($user, CultureTrainerCard::class, $kind);

        return $quota === null ? $limit : min($limit, $quota);
    }
}
