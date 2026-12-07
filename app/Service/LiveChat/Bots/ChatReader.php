<?php

namespace App\Service\LiveChat\Bots;

/**
 * «Что это за сообщение» — для ботов чата. Чистые функции без базы.
 *
 * Обучать сеть тут не на чем: у нас тысячи коротких реплик, а распознать надо
 * немного вещей (привет, ответ на задание, волна «+», смех, прощание) — правила
 * по живому чату (Kinescope_chats_*.txt) делают это надёжнее.
 */
class ChatReader
{
    public const GREETING = 'greeting';

    public const HOW_ARE_YOU = 'how';

    public const FAREWELL = 'bye';

    public const ANSWER = 'answer';

    public const PLUS = 'plus';

    public const MINUS = 'minus';      // «-», «--»: не понял

    public const PLUS_MINUS = 'pm';    // «+-»: более-менее

    public const LOST = 'lost';        // «не понял», «непонятно» словами

    public const READY = 'ready';

    public const LAUGH = 'laugh';

    public const YES = 'yes';

    public const QUESTION = 'question';

    public const OTHER = 'other';

    /** Нормальный вид: строчные, ё → е, без лишних пробелов. */
    public static function norm(string $text): string
    {
        $t = mb_strtolower(trim($text));
        $t = str_replace('ё', 'е', $t);

        return preg_replace('/\s+/u', ' ', $t);
    }

    public static function kind(string $text): string
    {
        $t = self::norm($text);
        if ($t === '') {
            return self::OTHER;
        }
        if (self::answer($text) !== null) {
            return self::ANSWER;
        }
        // «-» — не понял: раньше шёл в одну волну с «+», и бот отвечал на минусы
        // «+ вроде понятно» — сбивало преподавателя.
        if (preg_match('/^-+[.!]?$/u', $t)) {
            return self::MINUS;
        }
        if (preg_match('/^(\+-|-\+|\+ ?- ?понятно)[.!]?$/u', $t)) {
            return self::PLUS_MINUS;
        }
        if (preg_match('/^(\+|\+\+-?|\+{3,})[.!]?$/u', $t) || preg_match('/^\+ ?(вроде )?(все )?понятно/u', $t)) {
            return self::PLUS;
        }
        if (mb_strlen($t) <= 40 && preg_match('/(не понял|не поняла|не понятно|непонятно|не пон(?!\p{L})|не очень понятно|ничего не понял|я запутал)/u', $t)) {
            return self::LOST;
        }
        if ($t === '1' || $t === '1.') {
            return self::READY;
        }
        if (preg_match('/(до свидани|досвидани|до сведани|до следующ|хорошего вечера|хорошего дня|спасибо за урок|спасибо большое за урок|всем пока|пока всем|до завтра|спокойной ночи)/u', $t)
            || preg_match('/^(пока|всем пока|бб|пока-пока)[.!)]*$/u', $t)) {
            return self::FAREWELL;
        }
        if (preg_match('/(как (у вас |у тебя |у всех )?(дела|настроение)|как ты|как вы\??$|что делаете)/u', $t)) {
            return self::HOW_ARE_YOU;
        }
        if (preg_match('/^(всем )?(привет|приветик|приветствую|здравствуйте|здарова|здорова|хай|добрый (вечер|день))(?!\p{L})/u', $t)) {
            return self::GREETING;
        }
        if (preg_match('/(ха){2,}|(ах){2,}|хах|ахах|лол|ору|😂|🤣|😆/u', $t)) {
            return self::LAUGH;
        }
        if (preg_match('/^(да|ага|угу|yes|конечно|да да)[.!]*$/u', $t)) {
            return self::YES;
        }
        if (str_contains($t, '?')) {
            return self::QUESTION;
        }

        return self::OTHER;
    }

    /**
     * Ответ на задание: [ключ задания, ответ]. Ключ — «форма» ответа, чтобы
     * ответы на одно задание сложились вместе: цифры одинаковой длины,
     * «3+» по номеру строки, соответствия «А-3, Б-4».
     *
     * @return array{0: string, 1: string}|null
     */
    public static function answer(string $text): ?array
    {
        $t = trim($text);
        $t = rtrim($t, '. ');
        // «3) 245», «№6 13131» — номер задания впереди
        $num = null;
        if (preg_match('/^(?:№\s*)?(\d{1,2})[).:]\s*(.+)$/u', $t, $m)) {
            $num = $m[1];
            $t = trim($m[2]);
        }
        if (preg_match('/^\d{2,9}$/', $t) || ($num !== null && preg_match('/^\d{1,9}$/', $t))) {
            return [($num !== null ? 'n'.$num : 'd'.strlen($t)), $t];
        }
        // «3+», «7-» — разбор «верно/неверно» по строкам
        if ($num === null && preg_match('/^(\d{1,2})\s*([+-])$/u', $t, $m)) {
            return ['pm'.$m[1], $m[1].$m[2]];
        }
        // «А-3, Б-4, В-2» / «А) 4 Б) 3»
        if (preg_match_all('/([абвгде])\s*[-–)]\s*(\d)/iu', $t, $mm, PREG_SET_ORDER) && count($mm) >= 2
            && mb_strlen(preg_replace('/[абвгде\d\s,.;)\-–]/iu', '', $t)) === 0) {
            $out = [];
            foreach ($mm as $p) {
                $out[] = mb_strtoupper($p[1]).'-'.$p[2];
            }

            return ['m'.count($out), implode(', ', $out)];
        }

        return null;
    }

    /** Цифровой ответ, где порядок не важен («245» = «524»): ключ для подсчёта голосов. */
    public static function vote(string $answer): string
    {
        if (preg_match('/^\d+$/', $answer) && strlen($answer) <= 6 && count(array_unique(str_split($answer))) === strlen($answer)) {
            $d = str_split($answer);
            sort($d);

            return implode('', $d);
        }

        return $answer;
    }

    /**
     * Короткий ответ словом («Пугачев», «Смоленск») — 1–3 слова без вопроса.
     * Служебные слова не в счёт — их боту повторять незачем.
     */
    public static function word(string $text): ?string
    {
        $t = trim(rtrim(trim($text), '.!'));
        if ($t === '' || mb_strlen($t) > 40 || str_contains($t, '?') || ! preg_match('/^[\p{L}\d\- ]+$/u', $t)) {
            return null;
        }
        $words = preg_split('/\s+/u', $t);
        if (count($words) > 3 || mb_strlen($words[0]) < 3) {
            return null;
        }
        $n = self::norm($t);
        $stop = ['понятно', 'понял', 'поняла', 'хорошо', 'спасибо', 'привет', 'здравствуйте', 'круто', 'супер', 'норм', 'нормально',
            'отлично', 'жесть', 'капец', 'ясно', 'ладно', 'окей', 'давайте', 'погнали', 'тоже', 'конечно', 'вроде', 'наверное', 'точно',
            'согласен', 'согласна', 'нет', 'неа', 'нету', 'ага', 'угу', 'норм', 'реально', 'правда', 'прикольно', 'класс', 'есть', 'тут', 'здесь', 'все', 'всё', 'пока', 'кто', 'что', 'где', 'зачем', 'почему'];
        if (in_array($n, $stop, true) || in_array($words[0], ['не', 'а', 'и', 'ну'], true)) {
            return null;
        }

        return $t;
    }

    /**
     * Обращаются к боту: его имя в тексте («Булат», «Булату», «@Кибер Булат»,
     * «бот»). Имя — целым словом с падежным окончанием: «ботаник» — не он.
     */
    public static function mentions(string $text, array $names): bool
    {
        $t = self::norm($text);
        foreach ($names as $n) {
            if ($n !== '' && preg_match('/(^|[^\p{L}])'.preg_quote(self::norm($n), '/').'(а|у|ом|е|ик|ика|ику|иком|чик|ище)?(?!\p{L})/u', $t)) {
                return true;
            }
        }

        return false;
    }

    public const I_BOT = 'bot';

    public const I_ANSWER = 'answer';

    public const I_HERE = 'here';

    public const I_THANKS = 'thanks';

    public const I_ASK = 'ask';

    /**
     * О чём сообщение, обращённое к боту, — для ответа правилами (когда ИИ
     * недоступен): HOW_ARE_YOU, GREETING, FAREWELL, LAUGH или I_*; OTHER — прочее.
     */
    public static function intent(string $text, array $names = ['булат', 'кибер булат', 'кибербулат', 'кибер', 'бот']): string
    {
        $t = self::norm($text);
        if (preg_match('/((ты|вы)\s+(что\s+|же\s+|правда\s+|реально\s+)?(бот|робот|нейросеть|нейронка|ии|ai|ия|программа|живой|настоящий)|это\s+бот|ботик|кто\s+тебя\s+(сделал|создал|написал))/u', $t)) {
            return self::I_BOT;
        }
        // Имя бота в обращении («Булат, зачем…») — не часть вопроса.
        foreach ($names as $n) {
            $text = preg_replace('/(^|[^\p{L}])@?'.preg_quote(self::norm($n), '/').'(а|у|ом|ик)?(?!\p{L})[,!.]?/iu', '$1', $text);
        }
        $text = trim($text);
        $t = self::norm($text);
        $kind = self::kind($text);
        if (in_array($kind, [self::HOW_ARE_YOU, self::GREETING, self::FAREWELL, self::LAUGH], true)) {
            return $kind;
        }
        if (preg_match('/((какой|какие|че|чё|что|шо)\s+(у\s+тебя\s+)?(ответ|ответил|написал|выбрал|получилось|вышло|поставил)|ответ\s+какой|сколько\s+получилось|как\s+решил)/u', $t)) {
            return self::I_ANSWER;
        }
        // «ты тут?» — всё сообщение, а не «…битва была где?»
        if (preg_match('/^(а\s+)?(ты\s+)?(тут|здесь|где|с\s+нами)[?!.]*$|^(а\s+)?ты\s+(тут|здесь|где|с\s+нами)[?!.]*$/u', trim($t, ' ,'))) {
            return self::I_HERE;
        }
        if (preg_match('/(спасибо|спс|благодар|сенкс)/u', $t)) {
            return self::I_THANKS;
        }
        if (str_contains($t, '?') || preg_match('/^(а\s+)?(кто|что|как|зачем|почему|где|когда|сколько|какой|какая|какое|ты|вы)(?!\p{L})/u', $t)) {
            return self::I_ASK;
        }

        return self::OTHER;
    }

    /** Сообщение обращено к собеседнику: вопрос или «ты/тебе/твой…». */
    public static function toYou(string $text): bool
    {
        $t = self::norm($text);

        return str_contains($t, '?')
            || (bool) preg_match('/(?<!\p{L})(ты|тебе|тебя|тобой|твой|твоя|твое|твои|сам|согласен)(?!\p{L})/u', $t);
    }

    /** Слова для поиска по базам: от 4 букв, нормальный вид. */
    public static function words(string $text): array
    {
        preg_match_all('/\p{L}{4,}/u', self::norm($text), $m);

        return array_values(array_unique($m[0]));
    }
}
