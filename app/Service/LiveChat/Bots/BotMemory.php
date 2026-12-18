<?php

namespace App\Service\LiveChat\Bots;

use App\Models\ChatBotLearning;
use App\Models\ChatMessage;
use Illuminate\Support\Collection;

/**
 * Чему ребята научили бота (решение автора 08.12.2026: «реально обучали»).
 *
 * Учит ИИ в том же ответе (BotBrain), отдельного запроса нет: служебные
 * строки после реплики —
 *   ЗАПОМНИТЬ: <правило манеры>   — новое правило (для ИИ)
 *   ЗАПОМНИТЬ: #12                — подтвердил уже известное → крепче
 *   ЗАМЕНА: спасибо => спс (спасибо) — замена слова во ВСЕХ его репликах,
 *                                     и правилами тоже (rewrite())
 *   ЗАБЫТЬ: #12                   — ребята переучили
 * Работает сразу, админ удаляет в пульте «🤖 Боты». Помнит не больше
 * learning.max; слабое (strength < strong) и не подтверждённое fade_days дней
 * — забыто само. Мат и заведомо плохое отсекается здесь, остальное — фильтр
 * ИИ по промпту (политика, факты о настоящем Булате).
 */
class BotMemory
{
    /** @var array<string, array{0: float, 1: Collection}> */
    private static array $memo = [];

    public static function forgetMemo(): void
    {
        self::$memo = [];
    }

    /** Активные правила: сильные — сначала. Кэш на 10 с (задачи очереди живут долго). */
    public function active(string $persona): Collection
    {
        $now = microtime(true);
        if (isset(self::$memo[$persona]) && $now - self::$memo[$persona][0] < 10) {
            return self::$memo[$persona][1];
        }
        $c = config('live_chat.bots.learning');
        $list = ChatBotLearning::where('persona', $persona)->whereNull('forgotten_at')
            ->where(fn ($q) => $q->where('strength', '>=', (int) $c['strong'])
                ->orWhere('reinforced_at', '>=', now()->subDays((int) $c['fade_days'])))
            ->orderByDesc('strength')->orderByDesc('reinforced_at')->orderByDesc('id')
            ->limit((int) $c['max'])->get();
        self::$memo[$persona] = [$now, $list];

        return $list;
    }

    /** Блок для ИИ: что уже выучено (номера — для «ЗАПОМНИТЬ: #n» / «ЗАБЫТЬ: #n»). */
    public function promptBlock(string $persona): string
    {
        $list = $this->active($persona);
        if ($list->isEmpty()) {
            return 'Чему тебя научили ребята: пока ничему.';
        }
        $out = ['Чему тебя научили ребята (так и делай; номер — для служебных строк):'];
        foreach ($list as $l) {
            $by = $l->taught_by_name ? ' — научил(а) '.$l->taught_by_name : '';
            $out[] = $l->kind === 'swap'
                ? '#'.$l->id.' вместо «'.$l->from_word.'» пиши «'.$l->to_word.'»'.$by
                : '#'.$l->id.' '.$l->text.$by;
        }

        return implode("\n", $out);
    }

    /**
     * Служебные строки из ответа ИИ → [ответ без них, операции].
     *
     * @return array{0: string, 1: list<array{0: string, 1: string}>}
     */
    public static function extract(string $raw): array
    {
        $ops = [];
        $keep = [];
        foreach (preg_split('/\n/u', $raw) as $line) {
            if (preg_match('/^\s*[-*•]?\s*(ЗАПОМНИТЬ|ЗАМЕНА|ЗАБЫТЬ)\s*:\s*(.+?)\s*$/iu', $line, $m)) {
                $ops[] = [mb_strtoupper($m[1]), $m[2]];
            } else {
                $keep[] = $line;
            }
        }

        return [trim(implode("\n", $keep)), $ops];
    }

    /** Применить операции ИИ. Возвращает, сколько изменилось (для лога/тестов). */
    public function apply(string $persona, array $ops, ChatMessage $from): int
    {
        $n = 0;
        foreach ($ops as [$op, $arg]) {
            $arg = trim($arg, " \t\"«»“”.");
            $n += (int) match ($op) {
                'ЗАБЫТЬ' => $this->forgetById($persona, $arg, 'kids'),
                'ЗАМЕНА' => $this->learnSwap($persona, $arg, $from),
                default => preg_match('/^#?(\d+)$/u', $arg, $m)
                    ? $this->reinforce($persona, (int) $m[1])
                    : $this->learnRule($persona, $arg, $from),
            };
        }
        if ($n) {
            self::forgetMemo();
        }

        return $n;
    }

    /** Замены слов — во всех репликах бота (ИИ и правила). */
    public function rewrite(string $persona, string $text): string
    {
        foreach ($this->active($persona)->where('kind', 'swap') as $s) {
            if ($s->from_word === '' || mb_stripos($text, $s->to_word) !== false) {
                continue; // уже написано по-новому — не «спс (спс (спасибо))»
            }
            $text = preg_replace_callback('/(?<!\p{L})'.preg_quote($s->from_word, '/').'(?!\p{L})/iu',
                function ($m) use ($s) {
                    $to = $s->to_word;
                    $first = mb_substr($m[0], 0, 1);

                    return $first !== mb_strtolower($first) ? mb_strtoupper(mb_substr($to, 0, 1)).mb_substr($to, 1) : $to;
                }, $text);
        }

        return $text;
    }

    /** Для пульта админа. */
    public function list(string $persona): array
    {
        return $this->active($persona)->map(fn ($l) => [
            'id' => $l->id,
            'text' => $l->kind === 'swap' ? '«'.$l->from_word.'» → «'.$l->to_word.'»' : $l->text,
            'by' => $l->taught_by_name,
            'strength' => (int) $l->strength,
        ])->values()->all();
    }

    public function forgetById(string $persona, string|int $id, string $by): bool
    {
        $id = (int) ltrim((string) $id, '#');
        $done = (bool) ChatBotLearning::where('persona', $persona)->whereKey($id)->whereNull('forgotten_at')
            ->update(['forgotten_at' => now(), 'forgotten_by' => $by]);
        self::forgetMemo();

        return $done;
    }

    private function reinforce(string $persona, int $id): bool
    {
        return (bool) ChatBotLearning::where('persona', $persona)->whereKey($id)->whereNull('forgotten_at')
            ->update(['strength' => \DB::raw('strength + 1'), 'reinforced_at' => now()]);
    }

    private function learnRule(string $persona, string $text, ChatMessage $from): bool
    {
        $text = preg_replace('/\s+/u', ' ', $text);
        if (mb_strlen($text) < 4 || mb_strlen($text) > 150 || BotBrain::isBad($text)) {
            return false;
        }
        $same = $this->active($persona)->first(fn ($l) => $l->kind === 'rule' && self::norm($l->text) === self::norm($text));
        if ($same) {
            return $this->reinforce($persona, $same->id);
        }

        return $this->create($persona, ['kind' => 'rule', 'text' => $text], $from);
    }

    private function learnSwap(string $persona, string $arg, ChatMessage $from): bool
    {
        if (! preg_match('/^(.+?)\s*(?:=>|->|→|=)\s*(.+)$/u', $arg, $m)) {
            return false;
        }
        $fromWord = mb_strtolower(trim($m[1], " \t\"«»“”"));
        $to = trim($m[2], " \t\"«»“”");
        if (! preg_match('/^[\p{L}\- ]{2,40}$/u', $fromWord) || $to === '' || mb_strlen($to) > 60
            || mb_strtolower($to) === $fromWord || BotBrain::isBad($to)) {
            return false;
        }
        $old = $this->active($persona)->first(fn ($l) => $l->kind === 'swap' && $l->from_word === $fromWord);
        if ($old && mb_strtolower($old->to_word) === mb_strtolower($to)) {
            return $this->reinforce($persona, $old->id);
        }
        if ($old) {
            $this->forgetById($persona, $old->id, 'kids'); // переучили по-другому
        }

        return $this->create($persona, ['kind' => 'swap', 'text' => $fromWord.' → '.$to, 'from_word' => $fromWord, 'to_word' => $to], $from);
    }

    private function create(string $persona, array $row, ChatMessage $from): bool
    {
        $c = config('live_chat.bots.learning');
        $lesson = ChatBotLearning::where('persona', $persona)->where('lesson_id', $from->lesson_id);
        if ((clone $lesson)->count() >= (int) $c['per_lesson']
            || (clone $lesson)->where('taught_by', $from->user_id)->count() >= (int) $c['per_student']) {
            return false; // за урок хватит — иначе зальют за пять минут
        }
        ChatBotLearning::create($row + [
            'persona' => $persona,
            'lesson_id' => $from->lesson_id,
            'taught_by' => $from->user_id,
            'taught_by_name' => mb_substr(trim((string) $from->author_name), 0, 80) ?: null,
            'reinforced_at' => now(),
        ]);
        self::forgetMemo();
        // Сверх предела — забыть самое слабое и давнее (выцветшие — первыми).
        $all = ChatBotLearning::where('persona', $persona)->whereNull('forgotten_at');
        $over = (clone $all)->count() - (int) $c['max'];
        if ($over > 0) {
            $ids = (clone $all)->orderBy('strength')->orderBy('reinforced_at')->orderBy('id')->limit($over)->pluck('id');
            ChatBotLearning::whereIn('id', $ids)->update(['forgotten_at' => now(), 'forgotten_by' => 'limit']);
            self::forgetMemo();
        }

        return true;
    }

    private static function norm(string $s): string
    {
        return mb_strtolower(preg_replace('/[^\p{L}\d]+/u', '', $s));
    }
}
