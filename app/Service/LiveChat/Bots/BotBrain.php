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

    public function __construct(private OpenAIService $ai)
    {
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
            (string) file_get_contents($path),
            $this->context($lesson, $target, $botId, $p['name']),
            (string) config('live_chat.bots.ai.model'),
            (int) config('live_chat.bots.ai.timeout', 25),
            (int) config('live_chat.bots.ai.max_tokens', 200),
            'chatbot-'.$persona,
            ['bot' => $persona, 'lesson' => $lesson->id],
        );

        return $raw === null ? null : self::clean($raw, $p['name']);
    }

    /** Что видит ИИ: тема, последние сообщения ленты (и ветки, если в ветке), обращение. */
    public function context(Lesson $lesson, ChatMessage $target, int $botId, string $botName): string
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
        $out[] = '';
        $out[] = 'Тебе ('.$botName.') сейчас написал(а) '.$this->who($target, $botId).': «'.$this->short($target->body, 400).'»';
        $out[] = 'Твой ответ:';

        return implode("\n", $out);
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
            if ($l === '' || $l === '-') {
                continue;
            }
            if (mb_strlen($l) > 160) {
                $cut = mb_substr($l, 0, 160);
                $l = rtrim(mb_substr($cut, 0, (int) (mb_strrpos($cut, ' ') ?: 160)), ' ,').'.';
            }
            $lines[] = $l;
            if (count($lines) === 2) {
                break;
            }
        }

        return $lines;
    }
}
