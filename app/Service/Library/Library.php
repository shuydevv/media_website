<?php

namespace App\Service\Library;

use App\Models\LibraryBook;
use App\Models\LibraryProgress;
use App\Models\LibraryReview;
use App\Models\Task;
use App\Models\TaskRound;
use App\Models\User;
use App\Service\Bank\TaskSubject;
use App\Service\Dates\HistAccess;
use App\Service\FishFoodService;
use App\Service\Statements\StatementSchedule;
use App\Service\Terms\TermAccess;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Библиотека: полки, чтение, повторение и финал книги.
 * Правила — docs/library/Библиотека — механика.md.
 *
 * Вопросы внутри главы проверяет сама страница: за них ничего не дают,
 * сервер только запоминает, что вернуть на повтор. Корм — лишь за финал,
 * а его считает TaskTrainer, как любой раунд станции «Задания».
 */
class Library
{
    private StatementSchedule $schedule;

    public function __construct(private TermAccess $terms, private HistAccess $hist, private FishFoodService $fish)
    {
        $this->schedule = new StatementSchedule(config('library.intervals'));
    }

    /*
    |--------------------------------------------------------------------------
    | Доступ
    |--------------------------------------------------------------------------
    */

    /** Черновики (книги до вычитки автором) видят только админ и куратор. */
    public function seesDrafts(User $user): bool
    {
        return $user->isAdmin() || $user->isMentor();
    }

    /**
     * Шкафы, открытые ученику: есть доступ к предмету и хотя бы одна книга.
     * Пусто — библиотеки для него нет, ссылки на неё не показываем.
     *
     * @return string[]
     */
    public function subjects(User $user): array
    {
        // Пока выключена (FEATURE_LIBRARY) — кнопки «Библиотека» нет.
        if (! \App\Support\Feature::on(\App\Support\Feature::LIBRARY)) {
            return [];
        }
        $filled = LibraryBook::query()
            ->when(! $this->seesDrafts($user), fn ($q) => $q->where('status', LibraryBook::PUBLISHED))
            ->distinct()->pluck('subject')->all();

        return array_values(array_filter(
            array_keys(config('library.subjects')),
            fn (string $s) => in_array($s, $filled, true) && $this->allowsSubject($user, $s),
        ));
    }

    private function allowsSubject(User $user, string $subject): bool
    {
        return $subject === TaskSubject::HISTORY ? $this->hist->allows($user) : $this->terms->allows($user);
    }

    public function allows(User $user, LibraryBook $book): bool
    {
        return \App\Support\Feature::on(\App\Support\Feature::LIBRARY) && ($book->isPublished() || $this->seesDrafts($user)) && $this->allowsSubject($user, $book->subject);
    }

    /** @return Collection<int, LibraryBook> */
    private function books(User $user, string $subject): Collection
    {
        return LibraryBook::where('subject', $subject)
            ->when(! $this->seesDrafts($user), fn ($q) => $q->where('status', LibraryBook::PUBLISHED))
            ->orderBy('position')->orderBy('id')->get();
    }

    /*
    |--------------------------------------------------------------------------
    | Полки
    |--------------------------------------------------------------------------
    */

    /**
     * @return array{sections: array, last: ?array, due: int, bookmarks: int, gold: int, total: int}
     *                                                                                               sections — [{title, cover, books: [{book, percent, gold, read}]}];
     *                                                                                               last — книга, которую ученик читал последней и не дочитал
     */
    public function shelf(User $user, string $subject): array
    {
        $books = $this->books($user, $subject);
        $progress = LibraryProgress::where('user_id', $user->id)
            ->whereIn('library_book_id', $books->modelKeys())
            ->get()->keyBy('library_book_id');
        $covers = config('library.covers');

        $sections = [];
        $last = null;
        foreach ($books as $book) {
            $row = $progress[$book->id] ?? null;
            $sections[$book->section] ??= [
                'title' => $book->section,
                'cover' => $covers[count($sections) % count($covers)],
                'books' => [],
            ];
            $level = $this->level($user, $row);
            $item = ['book' => $book, 'percent' => $this->percent($book, $row, $level), 'read' => (bool) $row?->read_at, 'gold' => (bool) $row?->gold_at];
            $sections[$book->section]['books'][] = $item;
            if ($row?->chapters && $item['percent'] < 100 && ! $row->read_at && (! $last || $row->updated_at > $last['at'])) {
                $last = $item + ['at' => $row->updated_at, 'chapter' => $this->nextChapter($book, $row, $level)];
            }
        }

        return [
            'sections' => array_values($sections),
            'last' => $last,
            'due' => $this->dueQuery($user, $books->modelKeys())->count(),
            'bookmarks' => $progress->sum(fn ($p) => count($p->bookmarks ?? [])),
            'gold' => $progress->whereNotNull('gold_at')->count(),
            'total' => $books->count(),
        ];
    }

    /** Цвет обложки — по разделу, тот же, что на полке. */
    public function cover(User $user, LibraryBook $book): array
    {
        $sections = $this->books($user, $book->subject)->pluck('section')->unique()->values()->all();
        $covers = config('library.covers');

        return $covers[(int) array_search($book->section, $sections, true) % count($covers)];
    }

    public function progress(User $user, LibraryBook $book): ?LibraryProgress
    {
        return LibraryProgress::where('user_id', $user->id)->where('library_book_id', $book->id)->first();
    }

    /*
    |--------------------------------------------------------------------------
    | Уровни: 1 — начальный, 2 — продвинутый
    |--------------------------------------------------------------------------
    | Продвинутый включает начальный: у шага и у блока внутри шага поле
    | level — с какого уровня он появляется (нет поля — с первого).
    */

    /** Уровень книги; ещё не выбран — тот, что ученик взял последним. */
    public function level(User $user, ?LibraryProgress $row): int
    {
        return (int) ($row?->level
            ?? LibraryProgress::where('user_id', $user->id)->whereNotNull('level')->latest('updated_at')->value('level')
            ?? 1);
    }

    public function setLevel(User $user, LibraryBook $book, int $level): void
    {
        $this->change($user, $book, function (LibraryProgress $row) use ($level) {
            $row->level = $level;
        });
    }

    /** Главы книги на этом уровне; глава, где читать нечего, пропадает. */
    public static function chapters(LibraryBook $book, int $level): array
    {
        $fits = fn (array $x) => (int) ($x['level'] ?? 1) <= $level;
        $chapters = [];
        foreach ($book->chapters() as $chapter) {
            $chapter['steps'] = array_map(function (array $step) use ($fits) {
                if (isset($step['blocks'])) {
                    $step['blocks'] = array_values(array_filter($step['blocks'], $fits));
                }

                return $step;
            }, array_values(array_filter($chapter['steps'], $fits)));
            if ($chapter['steps']) {
                $chapters[] = $chapter;
            }
        }

        return $chapters;
    }

    /** Глава дочитана на этом уровне или выше. */
    public static function isDone(?LibraryProgress $row, string $chapter, int $level): bool
    {
        return (int) ($row?->chapters[$chapter]['done'] ?? 0) >= $level;
    }

    /** Номер шага по ключу; ключа на этом уровне нет — начало главы. */
    public static function stepIndex(array $chapter, ?string $key): int
    {
        return (int) array_search($key, array_column($chapter['steps'], 'key'), true);
    }

    /** Сколько процентов шагов книги пройдено на этом уровне. */
    public function percent(LibraryBook $book, ?LibraryProgress $row, int $level): int
    {
        $total = 0;
        $done = 0;
        foreach (self::chapters($book, $level) as $chapter) {
            $steps = count($chapter['steps']);
            $total += $steps;
            $done += self::isDone($row, $chapter['key'], $level) ? $steps
                : self::stepIndex($chapter, $row?->chapters[$chapter['key']]['far'] ?? null);
        }

        return $total > 0 ? (int) floor(100 * $done / $total) : 0;
    }

    /** Первая непрочитанная глава; всё прочитано — null. */
    public function nextChapter(LibraryBook $book, ?LibraryProgress $row, int $level): ?array
    {
        foreach (self::chapters($book, $level) as $chapter) {
            if (! self::isDone($row, $chapter['key'], $level)) {
                return $chapter;
            }
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | Чтение
    |--------------------------------------------------------------------------
    */

    /**
     * Запомнить место в главе: step — где ученик сейчас, far — докуда
     * доходил (листание назад его не уменьшает), done — уровень, на котором
     * глава дочитана; перечитывание его не сбрасывает.
     */
    public function saveStep(User $user, LibraryBook $book, array $chapter, int $level, string $step, bool $done): void
    {
        $this->change($user, $book, function (LibraryProgress $row) use ($book, $chapter, $level, $step, $done) {
            $chapters = $row->chapters ?? [];
            $was = $chapters[$chapter['key']] ?? [];
            $far = $was['far'] ?? null;
            $chapters[$chapter['key']] = [
                'step' => $done ? null : $step,
                'far' => self::stepIndex($chapter, $step) >= self::stepIndex($chapter, $far) ? $step : $far,
                'done' => max((int) ($was['done'] ?? 0), $done ? $level : 0),
            ];
            $row->chapters = $chapters;
            $row->level ??= $level;
            if (! $row->read_at && $this->nextChapter($book, $row, $level) === null) {
                $row->read_at = now();
            }
        });
    }

    /** Поставить или снять закладку (состояние присылает страница — повтор запроса его не перевернёт). */
    public function setBookmark(User $user, LibraryBook $book, string $card, bool $on): void
    {
        $this->change($user, $book, function (LibraryProgress $row) use ($card, $on) {
            $marks = array_values(array_diff($row->bookmarks ?? [], [$card]));
            $row->bookmarks = $on ? [...$marks, $card] : $marks;
        });
    }

    private function change(User $user, LibraryBook $book, callable $fn): void
    {
        DB::transaction(function () use ($user, $book, $fn) {
            // Строки ещё может не быть — два запроса подряд разводит замок на ученике.
            User::whereKey($user->id)->lockForUpdate()->first();
            $row = LibraryProgress::firstOrNew(['user_id' => $user->id, 'library_book_id' => $book->id]);
            $fn($row);
            $row->save();
        });
    }

    /**
     * Первый ответ на вопрос главы или повторения. Ошибка — вопрос вернётся
     * завтра; верно, когда подошёл срок, — следующий шаг лесенки.
     */
    public function recordCheck(User $user, LibraryBook $book, string $check, bool $correct): void
    {
        DB::transaction(function () use ($user, $book, $check, $correct) {
            User::whereKey($user->id)->lockForUpdate()->first();
            $row = LibraryReview::firstOrNew(['user_id' => $user->id, 'library_book_id' => $book->id, 'check_key' => $check]);
            $today = now()->toDateString();
            $due = $row->due_on?->toDateString();
            if ($correct && ($due === null || $due > $today)) {
                return;
            }
            $next = $this->schedule->after($row->exists ? (int) $row->step : null, $due, $correct, $today);
            $row->fill($next + ['wrong_count' => (int) $row->wrong_count + ($correct ? 0 : 1)])->save();
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Повторение и закладки
    |--------------------------------------------------------------------------
    */

    private function dueQuery(User $user, array $bookIds)
    {
        return LibraryReview::where('user_id', $user->id)
            ->whereIn('library_book_id', $bookIds)
            ->whereDate('due_on', '<=', now()->toDateString());
    }

    /** @return array<int, array> вопросы на сегодня вместе с карточкой, где есть ответ */
    public function due(User $user, string $subject): array
    {
        $books = $this->books($user, $subject)->keyBy('id');
        $items = [];
        foreach ($this->dueQuery($user, $books->keys()->all())->orderBy('due_on')->orderBy('id')->get() as $row) {
            $book = $books[$row->library_book_id];
            $check = $book->step($row->check_key);
            if (! $check) {
                // Вопрос убрали из книги при правке — повторять нечего.
                $row->delete();

                continue;
            }
            $items[] = ['book' => $book, 'check' => $check, 'card' => $book->step($check['card'])];
            if (count($items) >= (int) config('library.review_size')) {
                break;
            }
        }

        return $items;
    }

    /** @return array<int, array{book: LibraryBook, cards: array}> */
    public function bookmarks(User $user, string $subject): array
    {
        $result = [];
        $rows = LibraryProgress::where('user_id', $user->id)->get()->keyBy('library_book_id');
        foreach ($this->books($user, $subject) as $book) {
            $marks = $rows->get($book->id)?->bookmarks ?? [];
            $cards = array_values(array_filter(array_map(fn ($key) => $book->step($key), $marks)));
            if ($cards) {
                $result[] = ['book' => $book, 'cards' => $cards];
            }
        }

        return $result;
    }

    /*
    |--------------------------------------------------------------------------
    | Финал
    |--------------------------------------------------------------------------
    */

    /** Задания банка по темам книги. Демо-набор станции тут не действует: финал нужен и на показе. */
    private function finalTasks(LibraryBook $book)
    {
        $final = $book->content['final'] ?? [];

        return Task::query()
            ->where('subject', $book->subject)
            ->where('status', 'active')
            ->whereNotNull('block')
            ->whereIn('category_id', \App\Models\Category::ege()->select('id'))
            ->whereIn('theme', $final['themes'] ?? [])
            ->whereIn('number', array_map('strval', $final['numbers'] ?? TaskSubject::part1($book->subject)));
    }

    public function hasFinal(LibraryBook $book): bool
    {
        return $this->finalTasks($book)->count() >= (int) config('library.final.min');
    }

    public function unfinishedFinal(User $user, LibraryBook $book): ?TaskRound
    {
        return TaskRound::where('user_id', $user->id)->where('library_book_id', $book->id)
            ->where('kind', TaskRound::KIND_BOOK)->where('status', TaskRound::IN_PROGRESS)
            ->latest('id')->first();
    }

    /**
     * Финал: задания разных номеров; сначала те, что в финале этой книги ещё
     * не попадались. null — книга не дочитана или заданий мало. Начатый
     * финал продолжается, а не выдаётся заново.
     */
    public function startFinal(User $user, LibraryBook $book): ?TaskRound
    {
        return DB::transaction(function () use ($user, $book) {
            User::whereKey($user->id)->lockForUpdate()->first();
            if (! $this->progress($user, $book)?->read_at) {
                return null;
            }
            if ($open = $this->unfinishedFinal($user, $book)) {
                return $open;
            }
            $seen = TaskRound::where('user_id', $user->id)->where('library_book_id', $book->id)
                ->pluck('items')->flatten()->map(fn ($v) => (int) $v)->all();
            $pool = $this->finalTasks($book)->inRandomOrder()->get(['id', 'number'])
                ->map(fn (Task $t) => ['id' => (int) $t->id, 'number' => (int) $t->number])->all();
            $items = self::pickFinal($pool, $seen, (int) config('library.final.size'));
            if (count($items) < (int) config('library.final.min')) {
                return null;
            }

            return TaskRound::create([
                'user_id' => $user->id,
                'subject' => $book->subject,
                'kind' => TaskRound::KIND_BOOK,
                'library_book_id' => $book->id,
                'numbers' => array_values(array_unique(array_column($items, 'number'))),
                'blocks' => [],
                'items' => array_column($items, 'id'),
                'results' => [],
                'total' => count($items),
                'day' => now()->toDateString(),
            ]);
        });
    }

    /**
     * Чистый отбор: новые раньше виденных, номера — по одному, пока есть
     * разные; на экране — по возрастанию номера, как на экзамене.
     *
     * @param  array<int, array{id: int, number: int}>  $pool  уже перемешан
     * @param  int[]  $seen
     */
    public static function pickFinal(array $pool, array $seen, int $size): array
    {
        $isSeen = fn (array $task) => (int) in_array($task['id'], $seen, true);
        usort($pool, fn ($a, $b) => $isSeen($a) <=> $isSeen($b));
        $used = [];
        $ranked = [];
        foreach ($pool as $task) {
            $used[$task['number']] = ($used[$task['number']] ?? 0) + 1;
            $ranked[] = ['rank' => [$isSeen($task), $used[$task['number']]], 'task' => $task];
        }
        usort($ranked, fn ($a, $b) => $a['rank'] <=> $b['rank']);
        $items = array_column(array_slice($ranked, 0, $size), 'task');
        usort($items, fn ($a, $b) => $a['number'] <=> $b['number']);

        return $items;
    }

    public function passed(TaskRound $round): bool
    {
        return (int) $round->max_score > 0
            && (int) $round->score * 100 >= (int) config('library.final.pass') * (int) $round->max_score;
    }

    /**
     * Финал закончен (зовёт TaskTrainer под блокировкой раунда). Сдан
     * впервые — золотой корешок и корм; корм за книгу — один раз.
     *
     * @return int корм
     */
    public function settleFinal(TaskRound $round): int
    {
        $book = LibraryBook::find($round->library_book_id);
        $user = User::find($round->user_id);
        if (! $book || ! $user || ! $this->passed($round)) {
            return 0;
        }
        $first = false;
        $this->change($user, $book, function (LibraryProgress $row) use (&$first) {
            $first = $row->gold_at === null;
            $row->gold_at ??= now();
        });
        if (! $first) {
            return 0;
        }
        $corm = (int) config('library.final.corm');
        $this->fish->awardTermSession($user, $corm);

        return $corm;
    }
}
