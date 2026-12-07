<?php

namespace App\Service\LiveChat\Bots\Bulat;

use App\Service\LiveChat\Bots\BotTick;

/**
 * Как пишет Булат — по 3692 его сообщениям в чатах Kinescope (сен–ноя 2026),
 * описание — bulat_style/style_profile.md в папке проекта. Смысл задаёт
 * BulatPersona, здесь — только манера: его устойчивые ошибки, уточнения в
 * скобках («типа(о)», «Крч (Короче)»), заглавная и точка в конце (так он пишет
 * с середины октября), опечатка с исправлением следующим сообщением,
 * мысль, разрезанная на два сообщения.
 */
class BulatStyle
{
    /** Его устойчивые написания: [что, как он пишет, вероятность]. */
    private const SWAPS = [
        ['ничего', 'не чего', 0.8],
        ['сначала', 'с начало', 0.8],
        ['тем более', 'темболее', 0.7],
        ['вкратце', 'в кратце', 0.9],
        ['в общем', 'вобщем', 0.7],
        ['вряд ли', 'врят ли', 0.5],
        ['попробовать', 'попробывать', 0.6],
        ['из-за', 'из за', 0.8],
        ['что-то', 'что то', 0.6],
        ['что-нибудь', 'что нибудь', 0.7],
        ['почему', 'зачем', 0.5],
        ['сейчас', 'щас', 0.3],
        ['только', 'ток', 0.25],
        ['сколько', 'скок', 0.25],
        ['короче', 'крч', 0.4],
        ['типа', 'типо', 0.45],
    ];

    /** Уточнение в скобках — его фирменная черта. Не больше одного на сообщение. */
    private const BRACKETS = [
        'типа' => ['типа(о)', 'типа (о)'],
        'типо' => ['типо(а)', 'Типо(а)'],
        'крч' => ['Крч (Короче)', 'крч (короче)'],
        'короче' => ['Короче (Крч)', 'короче(крч)'],
        'всмысле' => ['Всм (Всмысле)'],
        'круто' => ['круто (супер)', 'Круто(Супер)'],
        'хорошо' => ['хорошо (отлично)'],
        'учитель' => ['учитель(репетитор)'],
        'учителя' => ['учителя(репетитора)'],
        'извините' => ['извини(те)'],
    ];

    /**
     * Текст → сообщения в его манере. $raw — готовая фраза из его же
     * сообщений: только точка/заглавная, без ошибок и разрезания.
     *
     * @return string[]
     */
    public function apply(string $text, bool $raw = false): array
    {
        $text = trim($text);
        if ($text === '') {
            return [];
        }
        if ($raw) {
            return [$text];
        }
        foreach (self::SWAPS as [$from, $to, $p]) {
            $text = preg_replace_callback('/(?<!\p{L})'.preg_quote($from, '/').'(?!\p{L})/iu',
                fn ($m) => BotTick::chance($p) ? $this->sameCase($m[0], $to) : $m[0], $text);
        }
        if (BotTick::chance(0.3)) {
            foreach (self::BRACKETS as $word => $variants) {
                $n = 0;
                $text = preg_replace_callback('/(?<!\p{L})'.preg_quote($word, '/').'(?![\p{L}(])/iu',
                    function ($m) use ($variants, &$n) {
                        return $n++ ? $m[0] : BotTick::pick($variants);
                    }, $text, 1);
                if ($n) {
                    break;
                }
            }
        }

        $parts = $this->split($text);
        $out = [];
        foreach ($parts as $i => $part) {
            $part = $this->commas($part);
            if ($i === 0 && BotTick::chance(0.85)) {
                $part = $this->upperFirst($part);
            }
            if (preg_match('/[\p{L}\d)]$/u', $part) && BotTick::chance(0.7)) {
                $part .= '.';
            }
            $out[] = $part;
        }

        // Опечатка — и исправленное слово следующим сообщением («тоьчнее» → «точнее»).
        if (BotTick::chance(0.07)) {
            $last = count($out) - 1;
            [$typo, $word] = $this->typo($out[$last]);
            if ($word !== null) {
                $out[$last] = $typo;
                $out[] = BotTick::chance(0.6) ? $word.'.' : $word;
            }
        }

        return $out;
    }

    /**
     * Готовые реплики (правила, ответ ИИ) — иногда с его промахом: опечатка и
     * исправленное слово следом («тоьчнее» → «точнее») или слово не дописал и
     * хвост вдогонку («Александ» → «р»).
     *
     * @param  string[]  $lines
     * @return string[]
     */
    public function slip(array $lines, float $p = 0.06): array
    {
        if (! $lines || ! BotTick::chance($p)) {
            return $lines;
        }
        $last = count($lines) - 1;
        if (BotTick::chance(0.5)) {
            [$typo, $word] = $this->typo($lines[$last]);
            if ($word !== null) {
                $lines[$last] = $typo;
                $lines[] = BotTick::chance(0.6) ? $word.'.' : $word;
            }

            return $lines;
        }
        // хвост: последнее длинное слово оборвано, конец (с точкой) — следующим сообщением
        if (preg_match('/^(.*\p{L}{4,})(\p{L}{1,3}[.?!]*)$/u', $lines[$last], $m) && mb_strlen($m[1]) >= 10) {
            $lines[$last] = $m[1];
            $lines[] = $m[2];
        }

        return $lines;
    }

    /** Длинную мысль иногда шлёт двумя сообщениями: «Иван» / «четвертый». */
    private function split(string $text): array
    {
        if (mb_strlen($text) < 35 || ! BotTick::chance(0.3) || str_contains($text, '?')) {
            return [$text];
        }
        if (preg_match('/^(.{12,}?)(?:, | и | а )(.{8,})$/u', $text, $m)) {
            return [$m[1], $m[2]];
        }

        return [$text];
    }

    /** Запятые ставит через раз. */
    private function commas(string $s): string
    {
        return preg_replace_callback('/, /u', fn () => BotTick::chance(0.35) ? ' ' : ', ', $s);
    }

    /** @return array{0: string, 1: ?string} */
    private function typo(string $s): array
    {
        preg_match_all('/\p{L}{6,}/u', $s, $m);
        if (! $m[0]) {
            return [$s, null];
        }
        $word = BotTick::pick($m[0]);
        $chars = mb_str_split($word);
        $i = mt_rand(1, count($chars) - 3);
        [$chars[$i], $chars[$i + 1]] = [$chars[$i + 1], $chars[$i]];
        $bad = implode('', $chars);
        if ($bad === $word) {
            return [$s, null];
        }
        $pos = mb_strpos($s, $word);

        return [mb_substr($s, 0, $pos).$bad.mb_substr($s, $pos + mb_strlen($word)), mb_strtolower($word)];
    }

    private function sameCase(string $orig, string $to): string
    {
        return mb_substr($orig, 0, 1) !== mb_strtolower(mb_substr($orig, 0, 1)) ? $this->upperFirst($to) : $to;
    }

    public function upperFirst(string $s): string
    {
        return mb_strtoupper(mb_substr($s, 0, 1)).mb_substr($s, 1);
    }
}
