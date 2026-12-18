<?php

namespace App\Service\LiveChat\Bots;

use App\Models\ChatBotRun;
use App\Models\ChatEmotion;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\Lesson;
use App\Models\User;
use App\Service\LiveChat\ChatRefused;
use App\Service\LiveChat\LiveChatRoom;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Support\Collection;

/**
 * Один ход бота: что нового в чате, память бота ($state) и очередь
 * отложенных действий. Бот «печатает» как человек — каждое действие уходит
 * в очередь со временем, а выполняется на одном из следующих ходов.
 */
class BotTick
{
    /** Память бота между ходами (сохраняется в chat_bot_runs.state). */
    public array $state;

    public readonly float $now;

    /** @var Collection<int, ChatMessage> новые сообщения в общей ленте (кроме своих) */
    public Collection $fresh;

    public function __construct(
        public readonly ChatBotRun $run,
        public readonly Lesson $lesson,
        public readonly User $bot,
        public readonly array $tempo,
        public readonly string $chatState,
        private LiveChatService $chat,
    ) {
        $this->state = $run->state ?? [];
        $this->now = now()->getPreciseTimestamp(3) / 1000;
    }

    public function botId(): int
    {
        return (int) $this->bot->id;
    }

    /** Секунд с запуска бота на уроке. */
    public function age(): float
    {
        return $this->now - (float) ($this->state['born'] ?? $this->now);
    }

    public function canWrite(): bool
    {
        return \App\Service\LiveChat\ChatState::canWrite($this->chatState);
    }

    // ── Что нового ──────────────────────────────────────────────────

    /** Читает ленту после того, что уже видел. Первый ход — только запоминает место. */
    public function readFresh(): void
    {
        $last = $this->state['last'] ?? null;
        $q = ChatMessage::where('lesson_id', $this->lesson->id)->whereNull('deleted_at');
        if ($last === null) {
            // До запуска бота: сколько учеников уже писали за 15 минут (для «не первым»).
            $this->state['before'] = (clone $q)->whereNull('card')->where('user_id', '!=', $this->botId())
                ->where('created_at', '>', now()->subMinutes(15))->distinct()->count('user_id');
            $this->state['last'] = (int) (clone $q)->max('id');
            $this->fresh = collect();

            return;
        }
        $this->fresh = $q->where('id', '>', $last)->whereNull('card')->orderBy('id')->limit(200)->get();
        if ($this->fresh->isNotEmpty()) {
            $this->state['last'] = (int) $this->fresh->max('id');
        }
        $this->fresh = $this->fresh->reject(fn ($m) => (int) $m->user_id === $this->botId())->values();
    }

    public function isTeam(ChatMessage $m): bool
    {
        static $cache = [];
        $id = (int) $m->user_id;
        if ($id >= LiveChatService::GUEST_BASE) {
            return false;
        }

        return $cache[$id] ??= (bool) (($u = User::find($id)) && LiveChatService::isTeam($u));
    }

    /** Эмоции учеников на экране, которые бот ещё не видел. */
    public function freshEmotions(): Collection
    {
        $seen = $this->state['emoSeen'] ?? [];
        $list = ChatEmotion::where('lesson_id', $this->lesson->id)->where('ends_at', '>', now())->whereNull('withdrawn_at')
            ->where('user_id', '!=', $this->botId())->whereNotIn('id', $seen)->get(['id', 'code', 'user_id']);
        $this->state['emoSeen'] = array_slice(array_merge($seen, $list->pluck('id')->all()), -40);

        return $list;
    }

    /**
     * Реакции других на свежие сообщения: [message_id => [type_id => сколько]].
     * Только за последние 10 минут — старое бот не лайкает.
     */
    public function recentReactions(): array
    {
        $ids = ChatMessage::where('lesson_id', $this->lesson->id)->whereNull('deleted_at')->whereNull('card')
            ->where('created_at', '>', now()->subMinutes(10))->where('user_id', '!=', $this->botId())->pluck('id');
        if ($ids->isEmpty()) {
            return [];
        }
        $out = [];
        foreach (ChatMessageReaction::whereIn('message_id', $ids)->get(['message_id', 'user_id', 'reaction_type_id']) as $r) {
            if ((int) $r->user_id === $this->botId()) {
                $out[$r->message_id]['mine'] = true;

                continue;
            }
            $out[$r->message_id][$r->reaction_type_id] = ($out[$r->message_id][$r->reaction_type_id] ?? 0) + 1;
        }

        return $out;
    }

    // ── Очередь ─────────────────────────────────────────────────────

    /**
     * Написать сообщения подряд — как человек: первое через $after секунд,
     * каждое следующее — через время на «набор» (бот печатает ~5 символов в секунду).
     */
    public function say(array $lines, float $after, bool $counts = true, ?int $thread = null, ?int $replyTo = null): float
    {
        $at = $this->now + $after;
        foreach (array_values(array_filter($lines, fn ($l) => trim((string) $l) !== '')) as $i => $line) {
            if ($i > 0) {
                $at += min(25, 1.5 + mb_strlen($line) / 5) * (0.7 + mt_rand(0, 60) / 100);
            }
            $this->push(['k' => 'say', 'text' => $line, 'at' => $at, 'c' => $counts && $i === 0, 't' => $thread, 'r' => $replyTo]);
        }
        $this->state['busyUntil'] = max($this->state['busyUntil'] ?? 0, $at);

        return $at;
    }

    /**
     * Ответ на обращение: через ИИ (задача BotAiReply в очереди), если он
     * включён и лимит урока не выбран; иначе — $fallback правилами.
     * Пока ИИ думает, бот «занят» и по желанию не болтает.
     */
    public function answer(ChatMessage $to, array $fallback, bool $maybe = false, bool $useAi = true): void
    {
        $thread = $to->thread_id ? (int) $to->thread_id : null;
        $replyTo = $thread ? (int) $to->id : null;
        $ai = config('live_chat.bots.ai');
        if ($useAi && ($ai['enabled'] ?? false) && config('openai.key') && ($this->state['aiN'] ?? 0) < ($ai['per_lesson'] ?? 0)) {
            $this->state['aiN'] = ($this->state['aiN'] ?? 0) + 1;
            $this->state['busyUntil'] = max($this->state['busyUntil'] ?? 0, $this->now + 12);
            \App\Jobs\LiveChat\BotAiReply::dispatch((int) $this->run->id, (int) $to->id, $thread, $replyTo, $maybe ? [] : $fallback, $this->now);

            return;
        }
        if ($fallback && ! $maybe) {
            $this->say($fallback, self::between(4, 10), false, $thread, $replyTo);
        }
    }

    /** Сообщение — ответ боту: цитата его сообщения или ветка под его сообщением. */
    public function isToBot(ChatMessage $m): bool
    {
        $id = $m->reply_to_id ?: $m->thread_id;
        if (! $id) {
            return false;
        }
        if (in_array((int) $id, $this->state['mine'] ?? [], true)) {
            return true;
        }

        // Ответы ИИ пишет задача в очереди — их нет в state['mine'], смотрим в базе.
        return ChatMessage::whereKey($id)->where('user_id', $this->botId())->exists();
    }

    public function react(int $messageId, int $typeId, float $after): void
    {
        $this->push(['k' => 'react', 'm' => $messageId, 'type' => $typeId, 'at' => $this->now + $after]);
    }

    public function support(int $emotionId, float $after): void
    {
        $this->push(['k' => 'support', 'e' => $emotionId, 'at' => $this->now + $after]);
    }

    /** Что-то ещё ждёт отправки (бот «печатает»). */
    public function busy(): bool
    {
        return ($this->state['busyUntil'] ?? 0) > $this->now;
    }

    private function push(array $item): void
    {
        $this->state['out'][] = $item;
        usort($this->state['out'], fn ($a, $b) => $a['at'] <=> $b['at']);
    }

    /** Выполнить всё, чему пришло время. */
    public function flush(): void
    {
        $keep = [];
        foreach ($this->state['out'] ?? [] as $item) {
            if ($item['at'] > $this->now) {
                $keep[] = $item;

                continue;
            }
            if (! $this->canWrite()) {
                continue; // чат закрылся — несказанное пропадает
            }
            try {
                $this->execute($item);
            } catch (ChatRefused $e) {
                // «Не так быстро» — ждём, как человек; остальное (тишина, мьют) — молчим.
                if ($e->reason === 'slow' && ($item['tries'] ?? 0) < 3) {
                    $item['at'] = $this->now + max(2, (int) ($e->extra['wait'] ?? 5)) + 1;
                    $item['tries'] = ($item['tries'] ?? 0) + 1;
                    $keep[] = $item;
                }
            }
        }
        $this->state['out'] = $keep;
    }

    private function execute(array $item): void
    {
        if ($item['k'] === 'say') {
            // Слова, которым его переучили ребята («спасибо» → «спс (спасибо)»), — и в репликах правил.
            $text = app(BotMemory::class)->rewrite($this->run->persona, $item['text']);
            $res = $this->chat->post($this->lesson, $this->bot, $text, $item['r'] ?? null, false, $item['t'] ?? null);
            $this->state['mine'] = array_slice(array_merge($this->state['mine'] ?? [], [(int) $res['message']->id]), -30);
            $this->state['lastSaid'] = $this->now;
            if ($item['c']) {
                $this->state['sent'] = ($this->state['sent'] ?? 0) + 1;
            }

            return;
        }
        if ($item['k'] === 'react') {
            $msg = ChatMessage::where('lesson_id', $this->lesson->id)->find($item['m']);
            $has = $msg && ChatMessageReaction::where(['message_id' => $msg->id, 'user_id' => $this->botId()])->exists();
            if ($msg && ! $has) {
                $this->chat->toggleReaction($this->lesson, $msg, $this->bot, (int) $item['type']);
            }

            return;
        }
        if ($item['k'] === 'support') {
            app(LiveChatRoom::class)->supportEmotion($this->lesson, $this->bot, (int) $item['e']);
        }
    }

    // ── Темп ────────────────────────────────────────────────────────

    /**
     * Можно ли сказать ещё что-то «по желанию»: не чаще gap секунд и не больше
     * target сообщений за 70 минут (с запасом в начале). Приветствие и
     * прощание идут мимо этой проверки.
     */
    public function mayTalk(): bool
    {
        if ($this->busy()) {
            return false;
        }
        if ($this->now - ($this->state['lastSaid'] ?? 0) < $this->tempo['gap']) {
            return false;
        }
        $allowed = $this->tempo['target'] * $this->age() / 4200 + 3;

        return ($this->state['sent'] ?? 0) < $allowed;
    }

    /** Случайность с вероятностью $p. */
    public static function chance(float $p): bool
    {
        return mt_rand(0, 9999) < $p * 10000;
    }

    public static function between(float $a, float $b): float
    {
        return $a + mt_rand(0, 1000) / 1000 * ($b - $a);
    }

    /** Случайный элемент; у пары [текст, вес] — с весом. */
    public static function pick(array $items)
    {
        if ($items && is_array(reset($items)) && isset(reset($items)[1]) && is_numeric(reset($items)[1])) {
            $sum = array_sum(array_column($items, 1));
            $r = mt_rand(0, max(0, (int) ($sum * 1000) - 1)) / 1000;
            foreach ($items as [$v, $w]) {
                if (($r -= $w) < 0) {
                    return $v;
                }
            }

            return end($items)[0];
        }

        return $items[array_rand($items)];
    }
}
