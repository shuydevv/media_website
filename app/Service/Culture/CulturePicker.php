<?php

namespace App\Service\Culture;

/**
 * Подбор неверных вариантов в тренажёре культуры. Чистая логика без БД:
 * экспонат — массив {id, hall, kind, title, author, year, year_from, year_to,
 * city, style_group, genre, fact, image: bool, level}.
 *
 * Варианты похожие, но не спорные (как PersonPicker):
 *  - ближе всего — тот же вид и тот же зал, потом соседний; другой вид — в
 *    крайнем случае. Иначе конструктивизм рядом с Десятинной церковью
 *    угадывается без знаний;
 *  - не ставятся вместе работы одного автора (по фамилии: «Растрелли» —
 *    и отец, и сын), одинаковые названия и стили-«матрёшки» (реализм и
 *    критический реализм, CONFLICTS из styles.json).
 */
class CulturePicker
{
    // Авторы, которых нельзя спрашивать: коллектив, заказчик, «при князе…».
    private const NOT_AUTHOR = [
        '/^неизвестн/u', '/^при /u', '/^декрет/u', '/^под редакцией/u', '/^основал/u', '/^византийск/u',
        '/^псковские/u', '/^посольский приказ/u', '/^купец /u', '/^князь /u',
    ];

    /** @var array<int, array> */
    private array $byId = [];

    /**
     * @param array[] $pool все экспонаты
     * @param array[] $conflicts пары [[вид, стиль], [вид, стиль]], которые не ставятся вместе
     */
    public function __construct(private array $pool, private array $conflicts = [])
    {
        foreach ($pool as $item) {
            $this->byId[(int) $item['id']] = $item;
        }
    }

    public function pool(): array
    {
        return $this->pool;
    }

    public function get(int $id): ?array
    {
        return $this->byId[$id] ?? null;
    }

    /*
    |--------------------------------------------------------------------------
    | Признаки экспоната
    |--------------------------------------------------------------------------
    */

    /** Есть ли у экспоната настоящий автор, которого можно спросить. */
    public function hasAuthor(array $item): bool
    {
        $author = $this->norm((string) ($item['author'] ?? ''));
        // author_asked = false — автора нет в банке ЕГЭ (config culture.unasked_authors):
        // ни в вопрос, ни в неверные варианты он не идёт.
        if ($author === '' || ($item['author_asked'] ?? true) === false) {
            return false;
        }
        foreach (self::NOT_AUTHOR as $pattern) {
            if (preg_match($pattern, $author)) {
                return false;
            }
        }

        return $this->authorKeys($item['author']) !== [];
    }

    /**
     * Фамилии авторов (основа в 5 букв): «Василий Баженов, Матвей Казаков» →
     * [бажен, казак]. По ним два варианта считаются одним автором.
     *
     * @return string[]
     */
    public function authorKeys(?string $author): array
    {
        $text = $this->norm(preg_replace('/\(.*?\)/u', '', (string) $author));
        $text = preg_replace('/\bи др\.?/u', '', $text);
        $keys = [];
        foreach (preg_split('/,|\sи\s/u', $text) as $part) {
            $words = preg_split('/\s+/u', trim($part), -1, PREG_SPLIT_NO_EMPTY);
            if ($words === []) {
                continue;
            }
            $last = end($words);
            if (mb_strlen($last) >= 3) {
                $keys[] = mb_substr($last, 0, 5);
            }
        }

        return array_values(array_unique($keys));
    }

    public function sameAuthor(array $a, array $b): bool
    {
        return array_intersect($this->authorKeys($a['author'] ?? ''), $this->authorKeys($b['author'] ?? '')) !== [];
    }

    /** Век по году: 1701–1800 — XVIII. */
    public static function century(int $year): int
    {
        return intdiv($year - 1, 100) + 1;
    }

    /**
     * Век, если экспонат целиком в одном веке и на границе нет спорного года
     * («1900» одни считают XIX веком, другие — XX) и нет второй даты
     * («1735, 1802» — Самсон и его новая отливка). null — век не спрашиваем.
     */
    public function centuryOf(array $item): ?int
    {
        if (str_contains((string) ($item['date_label'] ?? ''), ',')) {
            return null;
        }
        $from = (int) $item['year_from'];
        $to = (int) $item['year_to'];
        $isCenturySpan = $from % 100 === 1 && $to === $from + 99;
        if (!$isCenturySpan && ($from % 100 === 0 || $to % 100 === 0)) {
            return null;
        }
        $century = self::century($from);

        return $century === self::century($to) ? $century : null;
    }

    /** Экспонат точно вне века $century: дальше чем на $margin лет от его границ. */
    public function outsideCentury(array $item, int $century, int $margin = 10): bool
    {
        $start = ($century - 1) * 100 + 1;
        $end = $century * 100;

        return (int) $item['year_to'] < $start - $margin || (int) $item['year_from'] > $end + $margin;
    }

    public function stylesConflict(string $kind, ?string $a, ?string $b): bool
    {
        if ($a === null || $b === null) {
            return false;
        }
        if ($a === $b) {
            return true;
        }
        foreach ($this->conflicts as $pair) {
            $set = array_map(fn ($p) => $p[0].'|'.$p[1], $pair);
            if (in_array($kind.'|'.$a, $set, true) && in_array($kind.'|'.$b, $set, true)) {
                return true;
            }
        }

        return false;
    }

    /*
    |--------------------------------------------------------------------------
    | Подбор
    |--------------------------------------------------------------------------
    */

    /**
     * $count экспонатов, ближайших к $target: тот же вид → тот же зал →
     * соседний. Внутри одного расстояния — случайно.
     *
     * @param callable(array): bool $accept годится ли кандидат сам по себе
     * @param callable(array, array[]): bool $fits не спорит ли с уже выбранными
     * @return array[]
     */
    public function nearest(array $target, int $count, callable $accept, ?callable $fits = null, array $avoid = []): array
    {
        $avoid = array_flip(array_map('intval', $avoid));
        $tiers = [];
        foreach ($this->pool as $candidate) {
            $id = (int) $candidate['id'];
            if ($id === (int) $target['id'] || isset($avoid[$id]) || !$accept($candidate)) {
                continue;
            }
            $tiers[$this->distance($target, $candidate)][] = $candidate;
        }
        ksort($tiers);

        $picked = [];
        foreach ($tiers as $tier) {
            shuffle($tier);
            foreach ($tier as $candidate) {
                if (count($picked) >= $count) {
                    break 2;
                }
                if ($fits && !$fits($candidate, $picked)) {
                    continue;
                }
                $picked[] = $candidate;
            }
        }

        return $picked;
    }

    /** 0 — тот же вид и зал; +2 за каждый зал; другой вид — +20. */
    public function distance(array $a, array $b): int
    {
        return abs((int) $a['hall'] - (int) $b['hall']) * 2 + ($a['kind'] === $b['kind'] ? 0 : 20);
    }

    /** Названия совпадают без кавычек и регистра. */
    public function sameTitle(array $a, array $b): bool
    {
        return $this->titleKey($a['title']) === $this->titleKey($b['title']);
    }

    public function titleKey(string $title): string
    {
        return trim(preg_replace('/[«»"„“]/u', '', $this->norm($title)));
    }

    public function norm(string $text): string
    {
        return trim(preg_replace('/\s+/u', ' ', str_replace('ё', 'е', mb_strtolower($text))));
    }
}
