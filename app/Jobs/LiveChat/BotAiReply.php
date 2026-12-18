<?php

namespace App\Jobs\LiveChat;

use App\Models\ChatBotRun;
use App\Models\ChatGuest;
use App\Models\Lesson;
use App\Service\LiveChat\Bots\BotBrain;
use App\Service\LiveChat\Bots\BotMemory;
use App\Service\LiveChat\ChatRefused;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Ответ бота чата на обращение к нему — через ИИ (BotBrain), в очереди: в
 * опросе ленты ждать ИИ нельзя, он держал бы запрос зрителя.
 *
 * Первый запуск ($lines === null) спрашивает ИИ; сбой — пишет $fallback
 * (ответ правилами). Пауза «на набор»: ответ пришёл быстрее, чем человек
 * напечатал бы, — откладывает себя уже с готовым текстом. Вторую реплику —
 * так же, отдельной задачей. Память бота (chat_bot_runs.state) не трогает:
 * её пишет только ход бота, иначе затёрли бы друг друга.
 */
class BotAiReply implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(
        public int $runId,
        public int $messageId,
        public ?int $threadId,
        public ?int $replyTo,
        public array $fallback,
        public float $askedAt,
        public ?array $lines = null,
    ) {
        $this->onQueue('default');
    }

    public function handle(LiveChatService $chat, BotBrain $brain): void
    {
        $run = ChatBotRun::find($this->runId);
        $lesson = $run ? Lesson::find($run->lesson_id) : null;
        $guest = $run ? ChatGuest::find($run->guest_id) : null;
        if (! $run || ! $run->running || ! $lesson || ! $guest) {
            return;
        }
        $bot = LiveChatService::guestUser($guest);
        $lines = $this->lines;
        if ($lines === null) {
            $lines = $brain->reply($run->persona, $lesson, $this->messageId, (int) $bot->id) ?? $this->fallback;
            if (! $lines) {
                return; // ИИ решил, что сообщение не ему
            }
            $style = config('live_chat.bots.personas.'.$run->persona.'.style');
            if ($style && method_exists($style, 'slip')) {
                $lines = app($style)->slip($lines);
            }
            $wait = $this->askedAt + self::typing($lines[0]) - self::now();
            if ($wait > 1) {
                self::dispatch($this->runId, $this->messageId, $this->threadId, $this->replyTo, [], $this->askedAt, $lines)
                    ->delay(now()->addMilliseconds((int) ($wait * 1000)));

                return;
            }
        }
        $first = array_shift($lines);
        try {
            $chat->post($lesson, $bot, app(BotMemory::class)->rewrite($run->persona, $first), $this->replyTo, false, $this->threadId);
        } catch (ChatRefused) {
            return; // чат закрыт, тишина, «не так быстро» — молчит
        }
        if ($lines) {
            self::dispatch($this->runId, $this->messageId, $this->threadId, $this->replyTo, [], self::now(), $lines)
                ->delay(now()->addMilliseconds((int) (self::typing($lines[0]) * 1000)));
        }
    }

    /** Секунд «на набор»: прочитать + напечатать ~5 символов в секунду. */
    public static function typing(string $line): float
    {
        return min(20, 3 + mb_strlen($line) / 5);
    }

    private static function now(): float
    {
        return now()->getPreciseTimestamp(3) / 1000;
    }
}
