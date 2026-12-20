<?php

namespace App\Service\LiveChat\Bots;

use App\Models\ChatMessage;
use App\Models\Lesson;
use App\Service\OpenAIService;

/**
 * Ответ бота через ИИ, когда к нему обратились. Правилами разговор не
 * поддержать: они видят только «тип» сообщения, а не смысл, — отсюда
 * «А?» на любой вопрос (жалоба автора 07.12.2026).
 *
 * ИИ получает манеру персонажа (resources/ai/bots/<бот>.md), тему урока,
 * последние сообщения чата и само обращение. Ответ чистится clean():
 * коротко, без имени в начале, без мата; «-» — промолчать.
 */
class BotBrain
{
    /** Корни мата — такое бот не пишет, даже если ИИ ошибётся. */
    private const BAD = '/(?<!\p{L})(х[уy][йяеёюи]|пизд|бля|еба|ебл|ёба|еб[ауи]|сук[аи]|муда|пидор|залуп|шлюх|гандон)/iu';

    public function __construct(private OpenAIService $ai, private BotMemory $memory)
    {
    }

    public static function isBad(string $s): bool
    {
        return (bool) preg_match(self::BAD, $s);
    }

    /**
     * Реплики в ответ на сообщение $messageId. null — ИИ не ответил (сбой,
     * выключен): отвечать правилами. [] — ИИ решил промолчать.
     */
    public function reply(string $persona, Lesson $lesson, int $messageId, int $botId): ?array
    {
        $p = config('live_chat.bots.personas.'.$persona);
        $path = base_path($p['prompt'] ?? '');
        $target = ChatMessage::where('lesson_id', $lesson->id)->find($messageId);
        if (! $target || empty($p['prompt']) || ! is_file($path)) {
            return null;
        }
        $raw = $this->ai->shortText(
            // {exam} — экзамен курса урока: ученикам ОГЭ бот не говорит про ЕГЭ.
            str_replace('{exam}', \App\Support\Exam::label(\App\Support\Exam::ofCourse($lesson->courseSession?->course)), (string) file_get_contents($path)),
            $this->context($lesson, $target, $botId, $p['name'], self::calmMove((string) $target->body) ?? self::move($p['moves'] ?? null), $persona),
            (string) config('live_chat.bots.ai.model'),
            (int) config('live_chat.bots.ai.timeout', 25),
            (int) config('live_chat.bots.ai.max_tokens', 200),
            'chatbot-'.$persona,
            ['bot' => $persona, 'lesson' => $lesson->id],
        );

        if ($raw === null) {
            return null;
        }
        // Чему его сейчас учат — служебные строки ответа (BotMemory).
        [$raw, $ops] = BotMemory::extract($raw);
        if ($ops) {
            $this->memory->apply($persona, $ops, $target);
        }

        return self::clean($raw, $p['name']);
    }

    /** Что видит ИИ: тема, последние сообщения ленты (и ветки, если в ветке), обращение. */
    public function context(Lesson $lesson, ChatMessage $target, int $botId, string $botName, ?string $move = null, ?string $persona = null): string
    {
        $n = (int) config('live_chat.bots.ai.context', 25);
        $live = fn () => ChatMessage::where('lesson_id', $lesson->id)->whereNull('deleted_at')->whereNull('card')->where('id', '<=', $target->id);
        $feed = $live()->whereNull('thread_id')->orderByDesc('id')->limit($n)->get()->reverse();
        $line = fn (ChatMessage $m) => $this->who($m, $botId).': '.$this->short($m->body);

        $out = ['Урок: «'.$lesson->title.'».', '', 'Последние сообщения в чате (сверху старые):'];
        foreach ($feed as $m) {
            $out[] = $line($m);
        }
        if ($target->thread_id) {
            $thread = $live()->where('thread_id', $target->thread_id)->orderByDesc('id')->limit(12)->get()->reverse();
            $root = ChatMessage::find($target->thread_id);
            $out[] = '';
            $out[] = 'Ветка ответов под сообщением «'.($root ? $this->who($root, $botId).': '.$this->short($root->body) : '…').'»:';
            foreach ($thread as $m) {
                $out[] = $line($m);
            }
        }
        // Свои реплики за весь урок — чтобы не повторял одни и те же заготовки
        // («С чего бы это», «Кто его знает (Секрет)» по пять раз, 08.12.2026).
        $own = ChatMessage::where('lesson_id', $lesson->id)->where('user_id', $botId)->whereNull('deleted_at')
            ->where('id', '<', $target->id)->orderByDesc('id')->limit((int) config('live_chat.bots.ai.own_lines', 15))
            ->pluck('body')->reverse();
        if ($own->isNotEmpty()) {
            $out[] = '';
            $out[] = 'Что ты уже писал за этот урок (НЕ повторяй эти фразы, обороты и концовки — придумай по-новому):';
            foreach ($own as $b) {
                $out[] = '- '.$this->short($b, 120);
            }
        }
        if ($persona) {
            $out[] = '';
            $out[] = $this->memory->promptBlock($persona);
        }
        if ($move) {
            $out[] = '';
            $out[] = 'Приём для этого ответа: '.$move;
        }
        $out[] = '';
        $out[] = 'Тебе ('.$botName.') сейчас написал(а) '.$this->who($target, $botId).': «'.$this->short($target->body, 400).'»';
        $out[] = 'Твой ответ:';

        return implode("\n", $out);
    }

    /**
     * Вера, нынешняя политика, обучение — без случайного треш-приёма: прогон
     * 18.12.2026 показал, что приём перебивает запрет шутить в промпте.
     */
    public static function calmMove(string $text): ?string
    {
        $t = mb_strtolower($text);
        if (preg_match('/(?<!\p{L})(мусульман|ислам|христиан|православн|католи|иуде|иудаи|евре|буддис|атеис|религи|вер[аыуе](?!\p{L})|веришь|веру[ею]|бог(?!ат)|аллах|коран|библи|мечет|церк|намаз|рамадан|постишься|халяль|харам|свинин|крести|крещ)/u', $t)) {
            return 'без приёма и без шуток, сравнений и ухода в сторону. Спокойно и уважительно, по правилу «Вера»; вопрос по истории — просто верный ответ по сути.';
        }
        if (preg_match('/(?<!\p{L})(сво(?!\p{L})|путин|зеленск|трамп|байден|навальн|украин|хохл|политик|войн[аеуы]|мобилизац|нато(?!\p{L})|крым(?!ск)|донбас|за кого ты|ты за кого)/u', $t)) {
            return 'без приёма и без шуток, сравнений и ухода в сторону. Про нынешнее — по правилу «Политика»: ты за мир, сторон не занимаешь; вопрос про прошлое по уроку — просто верный ответ по сути.';
        }
        if (preg_match('/(?<!\p{L})(запомни|вместо|научись|отвыкай|забудь|перестань|(?:всегда|теперь|больше не) (?:пиши|говори|отвечай))/u', $t)) {
            return 'тебя, похоже, учат — раздел «ТЕБЯ ОБУЧАЮТ РЕБЯТА». Коротко согласись или откажись. Просят одно слово писать иначе — служебная строка именно «ЗАМЕНА: слово => как писать» (точно как просили, вместе со скобками).';
        }

        return null;
    }

    /**
     * Случайный приём из файла персонажа: строки «вес|текст», # — комментарий.
     * Без файла — null (ИИ отвечает как обычно).
     */
    public static function move(?string $file): ?string
    {
        $path = ! $file ? '' : (is_file($file) ? $file : base_path($file));
        if ($path === '' || ! is_file($path)) {
            return null;
        }
        $moves = [];
        $total = 0;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $l) {
            $l = trim($l);
            if ($l === '' || str_starts_with($l, '#')) {
                continue;
            }
            [$w, $text] = str_contains($l, '|') ? explode('|', $l, 2) : [1, $l];
            $w = max(1, (int) $w);
            $moves[] = [$total += $w, trim($text)];
        }
        if (! $moves) {
            return null;
        }
        $r = mt_rand(1, $total);
        foreach ($moves as [$edge, $text]) {
            if ($r <= $edge) {
                return $text;
            }
        }

        return null;
    }

    private function who(ChatMessage $m, int $botId): string
    {
        if ((int) $m->user_id === $botId) {
            return 'Ты';
        }
        $badge = $m->author_badge && $m->author_badge !== 'Бот' && $m->author_badge !== 'Гость' ? ' ('.mb_strtolower($m->author_badge).')' : '';

        return trim((string) $m->author_name).$badge;
    }

    private function short(?string $s, int $max = 200): string
    {
        $s = preg_replace('/\s+/u', ' ', trim((string) $s));

        return mb_strlen($s) > $max ? mb_substr($s, 0, $max).'…' : $s;
    }

    /**
     * Длинную реплику — по концу последнего целого предложения, а не на
     * полуслове («…Отправил русских в.», 08.12.2026). Нет такого — по слову.
     */
    public static function cut(string $l, int $max): string
    {
        $part = mb_substr($l, 0, $max);
        if (preg_match_all('/[.!?…)](?=\s)/u', $part.' ', $m, PREG_OFFSET_CAPTURE)) {
            $end = end($m[0]);
            $len = mb_strlen(substr($part.' ', 0, $end[1] + strlen($end[0])));
            if ($len >= 40) {
                return rtrim(mb_substr($part, 0, $len));
            }
        }

        return rtrim(mb_substr($part, 0, (int) (mb_strrpos($part, ' ') ?: $max)), ' ,').'.';
    }

    /**
     * Ответ ИИ → реплики для чата. [] — промолчать; null — ответ негодный
     * (мат) — пусть отвечают правила.
     */
    public static function clean(string $raw, string $botName = ''): ?array
    {
        $raw = str_replace(['**', '`'], '', trim($raw));
        if (preg_match('/^[-—–.]?$/u', $raw)) {
            return [];
        }
        if (preg_match(self::BAD, $raw)) {
            return null;
        }
        $lines = [];
        foreach (preg_split('/\n+/u', $raw) as $l) {
            $l = trim($l);
            // «Кибер Булат: …», «- …», кавычки вокруг всей реплики
            $l = preg_replace('/^(кибер\s*булат|булат|ты|бот)\s*:\s*/iu', '', $l);
            if ($botName !== '') {
                $l = preg_replace('/^'.preg_quote($botName, '/').'\s*:\s*/iu', '', $l);
            }
            $l = preg_replace('/^[-•*]\s+/u', '', $l);
            $l = trim($l, " \t\"«»“”");
            $l = str_replace(['—', '–'], '-', $l);
            $l = preg_replace('/([.!?…])\)\./u', '$1)', $l); // «(Шучу.).»
            if ($l === '' || $l === '-') {
                continue;
            }
            if (mb_strlen($l) > 240) {
                $l = self::cut($l, 240);
            }
            $lines[] = $l;
            if (count($lines) === 2) {
                break;
            }
        }

        return $lines;
    }
}
