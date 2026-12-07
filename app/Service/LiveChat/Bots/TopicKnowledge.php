<?php

namespace App\Service\LiveChat\Bots;

use App\Models\HistEvent;
use App\Models\Lesson;
use App\Models\Person;
use App\Models\Term;

/**
 * О чём урок — для вопросов бота «по теме». Источник — наши базы: термины
 * (с признаками), личности (с описанием), даты (с фактами). Сопоставление —
 * по основам слов из названия урока и из чата: «Екатерина 2. Практика» →
 * Екатерина II; «Безработица» → термин; «XVII век» → даты этого века.
 *
 * Ключ сущности: «t:12» (термин), «p:5» (личность), «e:8» (дата).
 */
class TopicKnowledge
{
    private const ROMAN = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10];

    /** @var array<string, array{need: string[], num: ?int, strong: bool}>|null */
    private ?array $index = null;

    /** Сущности темы урока, самые подходящие первыми. */
    public function forLesson(Lesson $lesson, int $limit = 15): array
    {
        $text = trim($lesson->title.' '.strip_tags((string) $lesson->description));
        $scores = [];
        foreach ($this->match($text, false) as $key) {
            $scores[$key] = ($scores[$key] ?? 0) + 3;
        }
        // «XVII век», «17 век» — даты этого века
        if (preg_match('/\b([XVI]{1,5}|\d{1,2})\s*век/u', $lesson->title, $m)) {
            $c = ctype_digit($m[1]) ? (int) $m[1] : $this->roman(mb_strtolower($m[1]));
            if ($c >= 9 && $c <= 21) {
                HistEvent::where('is_active', true)->whereBetween('year_start', [($c - 1) * 100 + 1, $c * 100])
                    ->orderBy('level')->limit(12)->pluck('id')
                    ->each(function ($id) use (&$scores) { $scores['e:'.$id] = ($scores['e:'.$id] ?? 0) + 2; });
            }
        }
        arsort($scores);

        return array_slice(array_keys($scores), 0, $limit);
    }

    /**
     * Сущности, названные в тексте. $strict — для реплик из чата: у правителя
     * с номером номер обязателен («Иван» в чате — скорее ученик, а не Иван III),
     * короткие имена не считаются.
     *
     * @return string[]
     */
    public function match(string $text, bool $strict = true): array
    {
        $norm = ChatReader::norm($text);
        preg_match_all('/\p{L}{4,}/u', $norm, $w);
        if (! $w[0]) {
            return [];
        }
        $stems = [];
        foreach ($w[0] as $word) {
            $stems[self::stem($word)] = true;
        }
        // номер сразу после имени: «екатерина 2», «александр ii»
        $nums = [];
        if (preg_match_all('/(\p{L}{4,})\s+(\d{1,2}|[ivx]{1,4})(?![\p{L}\d])/u', $norm, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $p) {
                $nums[self::stem($p[1])] = ctype_digit($p[2]) ? (int) $p[2] : $this->roman($p[2]);
            }
        }

        $out = [];
        foreach ($this->index() as $key => $e) {
            $ok = true;
            foreach ($e['need'] as $s) {
                if (! isset($stems[$s])) {
                    $ok = false;
                    break;
                }
            }
            if (! $ok) {
                continue;
            }
            if ($e['num'] !== null) {
                $said = $nums[$e['need'][0]] ?? null;
                if ($said !== null && $said !== $e['num']) {
                    continue;
                }
                if ($said === null && $strict) {
                    continue;
                }
            } elseif ($strict && ! $e['strong']) {
                continue;
            }
            $out[] = $key;
        }

        return $out;
    }

    /** Данные сущности для вопроса. */
    public function entity(string $key): ?array
    {
        [$type, $id] = explode(':', $key) + [null, null];
        $id = (int) $id;
        if ($type === 't') {
            $t = Term::with(['features', 'confusables'])->find($id);

            return $t ? ['type' => 't', 'key' => $key, 'title' => $t->title, 'section' => (int) $t->section,
                'features' => $t->features->pluck('text')->all(),
                // «не путать с …» из тренажёра — для вопроса «это одно и тоже?»
                'pairs' => $t->confusables->where('is_active', true)->pluck('title')->values()->all()] : null;
        }
        if ($type === 'p') {
            $p = Person::find($id);

            return $p ? ['type' => 'p', 'key' => $key, 'name' => $p->name, 'short' => self::personShort($p->name), 'desc' => (string) $p->description, 'era' => (int) $p->era] : null;
        }
        if ($type === 'e') {
            $e = HistEvent::with('facts')->find($id);

            return $e ? ['type' => 'e', 'key' => $key, 'title' => $e->title, 'kind' => $e->kind, 'year' => $e->year_start, 'era' => (int) $e->era,
                'date' => $e->date_display, 'facts' => $e->facts->pluck('text')->all()] : null;
        }

        return null;
    }

    /**
     * Близко ли к теме урока то, что назвали в чате: термин — из того же
     * раздела, что термины урока; история — из той же эпохи. Иначе вопрос
     * был бы «не про урок» («экономика» на уроке истории).
     */
    public function related(string $key, array $topic): bool
    {
        if (in_array($key, $topic, true)) {
            return true;
        }
        $e = $this->entity($key);
        if (! $e) {
            return false;
        }
        foreach (array_slice($topic, 0, 6) as $k) {
            $t = $this->entity($k);
            if (! $t) {
                continue;
            }
            if ($e['type'] === 't' && $t['type'] === 't' && $e['section'] === $t['section']) {
                return true;
            }
            if ($e['type'] !== 't' && $t['type'] !== 't' && $e['era'] && $e['era'] === $t['era']) {
                return true;
            }
        }

        return false;
    }

    /** «Багратион Пётр» → «Багратион»; «Иван IV Грозный» → «Иван Грозный». */
    public static function personShort(string $name): string
    {
        $w = preg_split('/\s+/u', trim($name));
        if (count($w) >= 2 && isset(self::ROMAN[mb_strtolower($w[1])])) {
            return $w[0].' '.self::arabic($w[1]);
        }

        return $w[0];
    }

    /** «IV» → «4» — так пишут ученики («Иван 4»). */
    public static function arabic(string $roman): string
    {
        return (string) (self::ROMAN[mb_strtolower($roman)] ?? $roman);
    }

    public static function stem(string $word): string
    {
        return mb_substr($word, 0, 5);
    }

    private function roman(string $r): ?int
    {
        return self::ROMAN[$r] ?? null;
    }

    /** Ключевые основы всех сущностей — раз на запрос. */
    private function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }
        $idx = [];
        foreach (Term::where('is_active', true)->get(['id', 'title', 'other_names']) as $t) {
            foreach (array_merge([$t->title], (array) $t->other_names) as $name) {
                $need = array_map([self::class, 'stem'], ChatReader::words($name));
                if ($need) {
                    $idx['t:'.$t->id] = ['need' => $need, 'num' => null, 'strong' => true];
                    break;
                }
            }
        }
        foreach (Person::where('is_active', true)->get(['id', 'name']) as $p) {
            if ($e = $this->nameKey($p->name, true)) {
                $idx['p:'.$p->id] = $e;
            }
        }
        foreach (HistEvent::where('is_active', true)->get(['id', 'title', 'kind']) as $ev) {
            if ($e = $this->eventKey($ev->title, $ev->kind === 'reign')) {
                $idx['e:'.$ev->id] = $e;
            }
        }

        return $this->index = $idx;
    }

    /** Имя: первое слово (+ номер, если есть). */
    private function nameKey(string $name, bool $person): ?array
    {
        $w = preg_split('/\s+/u', trim(preg_replace('/\(.*?\)/u', '', $name)));
        $first = ChatReader::norm($w[0] ?? '');
        if (mb_strlen($first) < 4) {
            return null;
        }
        $num = isset($w[1]) ? $this->roman(mb_strtolower($w[1])) : null;

        return ['need' => [self::stem($first)], 'num' => $num, 'strong' => $num !== null || mb_strlen($first) >= 6];
    }

    /**
     * Событие: имена собственные в названии («Убийство Александра II» →
     * «александр» + 2), а если их нет — все значимые слова
     * («Февральская революция»). Правление — как имя.
     */
    private function eventKey(string $title, bool $reign): ?array
    {
        $clean = trim(preg_replace('/\(.*?\)/u', '', $title));
        if ($reign) {
            $w = preg_split('/\s+/u', $clean);
            $num = isset($w[1]) ? $this->roman(mb_strtolower($w[1])) : null;
            if ($num === null && count($w) > 1) {
                // «Андрей Боголюбский», «Мстислав Великий» — имя И прозвище
                // (одно «великий» в чате — не про Мстислава).
                $first = ChatReader::norm($w[0]);
                $last = ChatReader::norm(end($w));

                return mb_strlen($last) >= 4 && mb_strlen($first) >= 4 ? ['need' => [self::stem($first), self::stem($last)], 'num' => null, 'strong' => true] : null;
            }

            return $this->nameKey($clean, false);
        }
        $words = preg_split('/[\s\-]+/u', $clean);
        $proper = [];
        $num = null;
        foreach (array_slice($words, 1) as $i => $w) {
            if (isset(self::ROMAN[mb_strtolower($w)]) && $proper) {
                $num ??= $this->roman(mb_strtolower($w));
            } elseif (preg_match('/^\p{Lu}\p{Ll}{3,}/u', $w)) {
                $proper[] = self::stem(ChatReader::norm($w));
            }
        }
        if ($proper) {
            return ['need' => array_slice($proper, 0, 2), 'num' => $num, 'strong' => true];
        }
        $need = array_map([self::class, 'stem'], array_filter(ChatReader::words($clean), fn ($w) => mb_strlen($w) >= 5));

        return $need ? ['need' => array_values($need), 'num' => null, 'strong' => count($need) >= 2] : null;
    }
}
