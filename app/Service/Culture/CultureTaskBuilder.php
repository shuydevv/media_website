<?php

namespace App\Service\Culture;

/**
 * Сборка заданий тренажёра культуры. Чистая логика без БД — работает на
 * массивах экспонатов (формат — CulturePicker). Задание — массив, который
 * целиком хранится в состоянии сессии: правильный ответ в нём есть, но в
 * страницу до ответа не попадает (это забота контроллера).
 *
 * Виды заданий (docs/culture/Тренажёр культуры — механика.md):
 *  what  — «Что это?»: картинка → название из 4. У экспонатов без картинки —
 *          по описанию (fact): иначе книгу без автора нечем было бы спросить;
 *  who   — «Чьих рук дело?»: название → автор из 4;
 *  style — «Определи стиль»: архитектура и живопись по картинке, литература —
 *          по названию и автору (направление);
 *  judge — «Суждения о памятнике»: 4–5 утверждений, 2–3 верных;
 *  peers — «Современники»: какие из четырёх созданы в том же веке (1–2);
 *  odd   — «Лишний»: у трёх общий автор, век или стиль.
 *  Плюс «Соответствие как в ЕГЭ» — match().
 */
class CultureTaskBuilder
{
    public const WHAT = 'what';

    public const WHO = 'who';

    public const STYLE = 'style';

    public const JUDGE = 'judge';

    public const PEERS = 'peers';

    public const ODD = 'odd';

    public const EASY = [self::WHAT, self::WHO, self::STYLE];

    public const HARD = [self::JUDGE, self::PEERS, self::ODD];

    // Где спрашивается стиль: в «Определи стиль» — только эти виды (скульптуру
    // автор не берёт), в суждениях — ещё и скульптура.
    private const STYLE_KINDS = ['architecture', 'painting', 'literature'];

    private const JUDGE_STYLE_KINDS = ['architecture', 'painting', 'sculpture', 'literature'];

    // «Находится в …» — только у того, что стоит на месте.
    private const PLACED_KINDS = ['architecture', 'sculpture'];

    private const ROMAN = [10 => 'X', 11 => 'XI', 12 => 'XII', 13 => 'XIII', 14 => 'XIV', 15 => 'XV', 16 => 'XVI',
        17 => 'XVII', 18 => 'XVIII', 19 => 'XIX', 20 => 'XX', 21 => 'XXI'];

    /** @var array<string, array<string, int>> вид => стиль => средний год */
    private array $styleYears = [];

    /**
     * @param array<string, string> $cities город => он же в предложном падеже
     */
    public function __construct(private CulturePicker $picker, private array $cities = [])
    {
        $sums = [];
        foreach ($picker->pool() as $item) {
            if ($item['style_group'] ?? null) {
                $sums[$item['kind']][$item['style_group']][] = (int) $item['year'];
            }
        }
        foreach ($sums as $kind => $groups) {
            foreach ($groups as $group => $years) {
                $this->styleYears[$kind][$group] = (int) round(array_sum($years) / count($years));
            }
        }
    }

    public function picker(): CulturePicker
    {
        return $this->picker;
    }

    public static function roman(int $century): string
    {
        return self::ROMAN[$century] ?? (string) $century;
    }

    /*
    |--------------------------------------------------------------------------
    | Какой вид задания дать
    |--------------------------------------------------------------------------
    */

    /** Виды, которые у экспоната на этом шаге собираются. */
    public function candidates(array $item, int $step, int $hardFrom): array
    {
        $types = self::EASY;
        if ($step >= $hardFrom) {
            $types = array_merge($types, self::HARD);
        }

        return array_values(array_filter($types, fn ($type) => $this->build($type, $item) !== null));
    }

    /**
     * Из возможных — тот, что давался давнее всего ($log: вид => номер
     * повторения); подряд два одинаковых вида не идут, если есть другой.
     */
    public function chooseType(array $types, array $log, ?string $previous): ?string
    {
        if ($types === []) {
            return null;
        }
        shuffle($types);
        usort($types, fn ($a, $b) => ($log[$a] ?? -1) <=> ($log[$b] ?? -1));
        if ($types[0] === $previous && count($types) > 1) {
            return $types[1];
        }

        return $types[0];
    }

    /** Задание для экзамена смотрителя на экскурсии: по картинке, иначе — автор, иначе — по описанию. */
    public function examTask(array $item): ?array
    {
        if (!$item['image'] && $this->picker->hasAuthor($item)) {
            return $this->build(self::WHO, $item) ?? $this->build(self::WHAT, $item);
        }

        return $this->build(self::WHAT, $item) ?? $this->build(self::WHO, $item);
    }

    public function build(string $type, array $item): ?array
    {
        return match ($type) {
            self::WHAT => $this->what($item),
            self::WHO => $this->who($item),
            self::STYLE => $this->style($item),
            self::JUDGE => $this->judge($item),
            self::PEERS => $this->peers($item),
            self::ODD => $this->odd($item),
            default => null,
        };
    }

    /*
    |--------------------------------------------------------------------------
    | Задания с одним ответом
    |--------------------------------------------------------------------------
    */

    private function what(array $item): ?array
    {
        $picker = $this->picker;
        $fits = fn (array $c, array $picked) => !$this->anySameTitle($c, $picked);
        $others = $picker->nearest($item, 3, fn ($c) => $c['kind'] === $item['kind'] && !$picker->sameTitle($c, $item), $fits);
        if (count($others) < 3) {
            return null;
        }

        return $this->single(self::WHAT, $item, $others) + ['mode' => $item['image'] ? 'image' : 'fact', 'develop' => false];
    }

    private function who(array $item): ?array
    {
        $picker = $this->picker;
        if (!$picker->hasAuthor($item)) {
            return null;
        }
        $accept = fn ($c) => $picker->hasAuthor($c) && !$picker->sameAuthor($c, $item);
        $fits = function (array $c, array $picked) use ($picker) {
            foreach ($picked as $p) {
                if ($picker->sameAuthor($c, $p)) {
                    return false;
                }
            }

            return true;
        };
        $others = $picker->nearest($item, 3, fn ($c) => $c['kind'] === $item['kind'] && $accept($c), $fits);
        if (count($others) < 3) {
            $others = array_merge($others, $picker->nearest($item, 3 - count($others), $accept,
                fn ($c, $p) => $fits($c, array_merge($others, $p)), array_column($others, 'id')));
        }
        if (count($others) < 3) {
            return null;
        }

        return $this->single(self::WHO, $item, $others);
    }

    private function style(array $item): ?array
    {
        $group = $item['style_group'] ?? null;
        if (!$group || !in_array($item['kind'], self::STYLE_KINDS, true)) {
            return null;
        }
        $others = $this->otherStyles($item, 3);
        if (count($others) < 3) {
            return null;
        }
        $options = array_merge([$group], $others);
        shuffle($options);

        return ['type' => self::STYLE, 'item_id' => (int) $item['id'], 'options' => $options, 'answer' => null];
    }

    /** Другие стили того же вида, ближайшие по времени и не спорные между собой. */
    private function otherStyles(array $item, int $count): array
    {
        $kind = $item['kind'];
        $groups = $this->styleYears[$kind] ?? [];
        uasort($groups, fn ($a, $b) => abs($a - $item['year']) <=> abs($b - $item['year']));
        $near = array_slice(array_keys($groups), 0, $count + 3);
        shuffle($near);
        usort($near, fn ($a, $b) => abs($groups[$a] - $item['year']) <=> abs($groups[$b] - $item['year']));

        $picked = [];
        foreach (array_merge($near, array_keys($groups)) as $group) {
            if (count($picked) >= $count) {
                break;
            }
            if (in_array($group, $picked, true) || $this->picker->stylesConflict($kind, $group, $item['style_group'])) {
                continue;
            }
            foreach ($picked as $p) {
                if ($this->picker->stylesConflict($kind, $group, $p)) {
                    continue 2;
                }
            }
            $picked[] = $group;
        }

        return $picked;
    }

    private function single(string $type, array $item, array $others): array
    {
        $options = array_merge([(int) $item['id']], array_map(fn ($o) => (int) $o['id'], $others));
        shuffle($options);

        return ['type' => $type, 'item_id' => (int) $item['id'], 'options' => $options, 'answer' => null];
    }

    /*
    |--------------------------------------------------------------------------
    | «Суждения о памятнике»
    |--------------------------------------------------------------------------
    */

    /**
     * Утверждения собираются из полей экспоната. Неверное — подмена того же
     * поля (другой автор того же вида и соседней эпохи, соседний век, другой
     * город из списка, другой стиль того же вида), поэтому одно поле даёт
     * либо верное, либо неверное утверждение, не оба. Неверных из чужих
     * фактов не делаем (спецификация). Засчитывается только всё верно.
     */
    private function judge(array $item): ?array
    {
        $picker = $this->picker;
        $fields = [];

        if ($picker->hasAuthor($item)) {
            // nearest() и так берёт сначала тот же вид: архитектору — архитектора.
            $alt = $picker->nearest($item, 1, fn ($c) => $picker->hasAuthor($c) && !$picker->sameAuthor($c, $item))[0] ?? null;
            $fields['author'] = ['Автор — '.$item['author'], $alt ? 'Автор — '.$alt['author'] : null];
        }

        $century = $picker->centuryOf($item);
        if ($century !== null) {
            $altCentury = $century + ($century >= 20 || ($century > 10 && random_int(0, 1)) ? -1 : 1);
            $fields['century'] = ['Время создания — '.self::roman($century).' век', 'Время создания — '.self::roman($altCentury).' век'];
        }
        // Точнее века — половина века (XVIII–XIX) или десятилетие (с 1917), как в
        // линии 7 ЕГЭ; через раз вместо века, чтобы время не спрашивалось дважды.
        // Пары [верно, неверно] считает data_culture/tools/when.py.
        $whenQ = $item['when_q'] ?? null;
        if ($whenQ && (!isset($fields['century']) || random_int(0, 1))) {
            $fields['century'] = ['Время создания — '.$whenQ[0], 'Время создания — '.$whenQ[1]];
        }

        // Правление (с Ивана III, только если всё время создания — при одном
        // правителе): «Укажите государя, в правление которого…» — линия 17.
        $rulerQ = $item['ruler_q'] ?? null;
        if ($rulerQ) {
            // Коротко, как «Автор — …» (решение автора 09.12.2026).
            $prefix = (int) $item['year_from'] >= 1917 ? 'Глава страны — ' : 'Правление — ';
            $wrong = $rulerQ[1] ? $rulerQ[1][array_rand($rulerQ[1])] : null;
            $fields['ruler'] = [$prefix.$rulerQ[0], $wrong ? $prefix.$wrong : null];
        }

        $city = $item['city'] ?? null;
        if ($city && isset($this->cities[$city]) && in_array($item['kind'], self::PLACED_KINDS, true)) {
            $altCity = match ($city) {
                'Москва' => 'Санкт-Петербург',
                'Санкт-Петербург' => 'Москва',
                default => collect(array_keys($this->cities))->reject(fn ($c) => $c === $city)->random(),
            };
            $fields['city'] = ['Находится в '.$this->cities[$city], 'Находится в '.$this->cities[$altCity]];
        }

        $group = $item['style_group'] ?? null;
        if ($group && in_array($item['kind'], self::JUDGE_STYLE_KINDS, true)) {
            $label = $item['kind'] === 'literature' ? 'Направление — ' : 'Стиль — ';
            // «Стиль — шатровый», а не «Стиль — шатровый стиль».
            $short = fn (string $g) => preg_replace('/\s+стиль$/u', '', $g);
            $alt = $this->otherStyles($item, 1)[0] ?? null;
            $fields['style'] = [$label.$short($group), $alt ? $label.$short($alt) : null];
        }

        if ($item['genre'] ?? null) {
            $fields['genre'] = ['Жанр — '.$item['genre'], null];
        }

        $fields['fact'] = [rtrim($item['fact']), null];

        $count = min(5, count($fields));
        if ($count < 4) {
            return null;
        }
        $falsifiable = array_keys(array_filter($fields, fn ($f) => $f[1] !== null));
        $trueCount = $count === 5 ? random_int(2, 3) : 2;
        if ($count - $trueCount > count($falsifiable)) {
            $trueCount = 3;
        }
        $falseCount = $count - $trueCount;
        if ($falseCount < 1 || $falseCount > count($falsifiable)) {
            return null;
        }

        shuffle($falsifiable);
        $false = array_slice($falsifiable, 0, $falseCount);
        // Верные: факт всегда (он учит больше всего), остальные — случайно.
        $rest = array_values(array_diff(array_keys($fields), $false, ['fact']));
        shuffle($rest);
        $true = array_merge(['fact'], array_slice($rest, 0, $trueCount - 1));

        $statements = [];
        foreach ($false as $key) {
            $statements[] = ['text' => $fields[$key][1], 'ok' => false, 'fix' => $fields[$key][0]];
        }
        foreach ($true as $key) {
            $statements[] = ['text' => $fields[$key][0], 'ok' => true];
        }
        shuffle($statements);

        return ['type' => self::JUDGE, 'item_id' => (int) $item['id'], 'statements' => $statements, 'answer' => null];
    }

    /*
    |--------------------------------------------------------------------------
    | «Современники» и «Лишний»
    |--------------------------------------------------------------------------
    */

    /**
     * Какие из четырёх созданы в том же веке. Верные — целиком в веке
     * экспоната; неверные — вне его хотя бы на 10 лет (по year, а не по
     * залу: граница века внутри зала сломала бы ответ).
     */
    private function peers(array $item): ?array
    {
        $picker = $this->picker;
        $century = $picker->centuryOf($item);
        if ($century === null) {
            return null;
        }
        $rightCount = random_int(1, 2);
        $fits = fn (array $c, array $picked) => !$this->anySameTitle($c, $picked);
        $isRight = fn ($c) => $picker->centuryOf($c) === $century && !$picker->sameTitle($c, $item);
        $isWrong = fn ($c) => $picker->outsideCentury($c, $century);

        $right = $this->preferImages($item, $rightCount, $isRight, $fits);
        $wrong = $this->preferImages($item, 4 - $rightCount, $isWrong, fn ($c, $p) => $fits($c, array_merge($right, $p)), array_column($right, 'id'));
        if (count($right) !== $rightCount || count($wrong) !== 4 - $rightCount) {
            return null;
        }

        $options = array_map(fn ($o) => (int) $o['id'], array_merge($right, $wrong));
        shuffle($options);

        return [
            'type' => self::PEERS, 'item_id' => (int) $item['id'],
            'century' => $century,
            'options' => $options,
            'right' => array_map(fn ($o) => (int) $o['id'], $right),
            'answer' => null,
        ];
    }

    /** У экспоната с картинкой варианты тоже по возможности с картинками. */
    private function preferImages(array $item, int $count, callable $accept, callable $fits, array $avoid = []): array
    {
        $picker = $this->picker;
        $picked = $item['image']
            ? $picker->nearest($item, $count, fn ($c) => $c['image'] && $accept($c), $fits, $avoid)
            : [];
        if (count($picked) < $count) {
            $picked = array_merge($picked, $picker->nearest($item, $count - count($picked), $accept,
                fn ($c, $p) => $fits($c, array_merge($picked, $p)), array_merge($avoid, array_column($picked, 'id'))));
        }

        return $picked;
    }

    /**
     * Три экспоната того же вида с общим признаком и этот — лишний. Признак —
     * тот, которого у лишнего точно нет: другой автор, век вне века троих,
     * стиль не из той же «матрёшки». Автор лишнего ни с кем из троих не
     * совпадает, чтобы второго ответа не было.
     */
    private function odd(array $item): ?array
    {
        $picker = $this->picker;
        $kind = $item['kind'];
        $same = fn ($c) => $c['kind'] === $kind && !$picker->sameAuthor($c, $item) && !$picker->sameTitle($c, $item);
        $variants = [];

        // Общий автор: у кого из этого вида три и больше работ.
        $byAuthor = [];
        foreach ($picker->pool() as $c) {
            if ($same($c) && $picker->hasAuthor($c)) {
                $byAuthor[implode('|', $picker->authorKeys($c['author']))][] = $c;
            }
        }
        foreach ($byAuthor as $group) {
            if (count($group) >= 3) {
                usort($group, fn ($a, $b) => $picker->distance($item, $a) <=> $picker->distance($item, $b));
                $trio = array_slice($group, 0, 3);
                $variants[] = ['trio' => $trio, 'label' => 'Остальные — работы автора: '.$this->shortestAuthor($trio)];
            }
        }

        // Общий век — соседний с веком экспоната.
        $own = $picker::century((int) $item['year']);
        foreach ([$own - 1, $own + 1] as $century) {
            if ($century < 10 || $century > 20 || !$picker->outsideCentury($item, $century)) {
                continue;
            }
            $trio = $picker->nearest($item, 3, fn ($c) => $same($c) && $picker->centuryOf($c) === $century,
                fn ($c, $p) => !$this->anySameTitle($c, $p));
            if (count($trio) === 3) {
                $variants[] = ['trio' => $trio, 'label' => 'Остальные — '.self::roman($century).' век'];
            }
        }

        // Общий стиль — у экспоната свой стиль, не из той же «матрёшки».
        if ($item['style_group'] ?? null) {
            foreach (array_keys($this->styleYears[$kind] ?? []) as $group) {
                if ($picker->stylesConflict($kind, $group, $item['style_group'])) {
                    continue;
                }
                $trio = $picker->nearest($item, 3, fn ($c) => $same($c) && ($c['style_group'] ?? null) === $group,
                    fn ($c, $p) => !$this->anySameTitle($c, $p));
                if (count($trio) === 3) {
                    $word = $kind === 'literature' ? 'направление' : 'стиль';
                    $variants[] = ['trio' => $trio, 'label' => "Остальные — {$word}: {$group}", 'near' => abs(($this->styleYears[$kind][$group] ?? 0) - $item['year'])];
                }
            }
        }

        if ($variants === []) {
            return null;
        }
        $variant = $variants[array_rand($variants)];
        $options = array_merge([(int) $item['id']], array_map(fn ($o) => (int) $o['id'], $variant['trio']));
        shuffle($options);

        return ['type' => self::ODD, 'item_id' => (int) $item['id'], 'options' => $options, 'label' => $variant['label'], 'answer' => null];
    }

    private function shortestAuthor(array $items): string
    {
        $names = array_map(fn ($i) => trim(preg_replace('/\s*\(.*?\)/u', '', $i['author'])), $items);
        usort($names, fn ($a, $b) => mb_strlen($a) <=> mb_strlen($b));

        return $names[0];
    }

    /*
    |--------------------------------------------------------------------------
    | «Соответствие как в ЕГЭ»
    |--------------------------------------------------------------------------
    */

    /**
     * 4 экспоната (строки) и 6 характеристик: авторы ('author') или факты
     * ('fact'), две лишние. Строки — из $ids, если не набралось без спорных
     * пар — из $fallback.
     *
     * @return array{mode: string, rows: int[], options: int[]}|null
     */
    public function match(array $ids, array $fallback, string $mode, int $size = 4, int $extra = 2): ?array
    {
        $picker = $this->picker;
        $first = array_values(array_filter(array_map(fn ($id) => $picker->get((int) $id), array_unique($ids))));
        $more = array_values(array_filter(array_map(fn ($id) => $picker->get((int) $id), array_diff(array_unique($fallback), $ids))));
        shuffle($first);
        shuffle($more);

        $ok = $mode === 'author'
            ? fn ($c) => $picker->hasAuthor($c)
            : fn ($c) => true;
        $clash = function (array $c, array $others) use ($picker, $mode) {
            foreach ($others as $o) {
                if ($picker->sameTitle($c, $o) || ($mode === 'author' && $picker->sameAuthor($c, $o))
                    || ($mode === 'fact' && $picker->norm($c['fact']) === $picker->norm($o['fact']))) {
                    return true;
                }
            }

            return false;
        };

        $rows = [];
        foreach (array_merge($first, $more) as $c) {
            if ($ok($c) && !$clash($c, $rows)) {
                $rows[] = $c;
            }
            if (count($rows) === $size) {
                break;
            }
        }
        if (count($rows) < $size) {
            return null;
        }

        $extras = [];
        foreach ($rows as $row) {
            if (count($extras) >= $extra) {
                break;
            }
            $found = $picker->nearest($row, 1, fn ($c) => $ok($c) && !$clash($c, array_merge($rows, $extras)),
                null, array_merge(array_column($rows, 'id'), array_column($extras, 'id')));
            $extras = array_merge($extras, $found);
        }
        if (count($extras) < $extra) {
            return null;
        }

        $options = array_map(fn ($o) => (int) $o['id'], array_merge($rows, $extras));
        shuffle($options);

        return ['mode' => $mode, 'rows' => array_map(fn ($o) => (int) $o['id'], $rows), 'options' => $options];
    }

    private function anySameTitle(array $c, array $others): bool
    {
        foreach ($others as $o) {
            if ($this->picker->sameTitle($c, $o)) {
                return true;
            }
        }

        return false;
    }
}
