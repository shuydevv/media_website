<?php

namespace App\Service\LiveChat\Bots;

use App\Models\ChatBotRun;
use App\Models\ChatGuest;
use App\Models\Lesson;
use App\Service\LiveChat\ChatRefused;
use App\Service\LiveChat\LiveChatService;

/**
 * Боты чата трансляции: запуск/остановка/темп (пульт админа) и ход бота.
 *
 * Бот в чате — гость с плашкой «Бот» (chat_guests.bot): виртуальный id,
 * без акулы и корма, в итогах урока и статистике не считается.
 *
 * Отдельного процесса на сервере нет: ход делает опрос ленты (раз в 2 с у
 * каждого зрителя). Кто первым спросил после next_tick_at — захватывает ход
 * условным UPDATE (второй получит 0 строк). Нет зрителей — бот и не нужен.
 */
class ChatBots
{
    public function __construct(private LiveChatService $chat)
    {
    }

    /** Боты урока для пульта админа. */
    public function status(Lesson $lesson): array
    {
        $runs = ChatBotRun::where('lesson_id', $lesson->id)->get()->keyBy('persona');
        $out = [];
        foreach (config('live_chat.bots.personas') as $key => $p) {
            $r = $runs->get($key);
            $out[] = ['key' => $key, 'name' => $p['name'], 'running' => (bool) $r?->running, 'tempo' => $r?->tempo ?? 'normal'];
        }

        return $out;
    }

    /** @throws ChatRefused */
    public function start(Lesson $lesson, string $persona, string $tempo): void
    {
        $p = $this->persona($persona);
        $this->assertTempo($tempo);
        $guest = ChatGuest::firstOrCreate(['lesson_id' => $lesson->id, 'bot' => $persona], ['name' => $p['name']]);
        $run = ChatBotRun::firstOrNew(['lesson_id' => $lesson->id, 'persona' => $persona]);
        if (! $run->running) {
            // Новый запуск — с чистой памятью: бот не отвечает на старое.
            $run->state = ['born' => now()->getPreciseTimestamp(3) / 1000];
            $run->started_at = now();
        }
        $run->fill(['guest_id' => $guest->id, 'tempo' => $tempo, 'running' => true, 'next_tick_at' => now(), 'stopped_at' => null])->save();
    }

    public function stop(Lesson $lesson, string $persona): void
    {
        ChatBotRun::where(['lesson_id' => $lesson->id, 'persona' => $persona])
            ->update(['running' => false, 'stopped_at' => now()]);
    }

    /** @throws ChatRefused */
    public function setTempo(Lesson $lesson, string $persona, string $tempo): void
    {
        $this->assertTempo($tempo);
        ChatBotRun::where(['lesson_id' => $lesson->id, 'persona' => $persona])->update(['tempo' => $tempo]);
    }

    /** Id ботов урока в чате (GUEST_BASE + id гостя) — чтобы исключать их из итогов. */
    public static function ids(int $lessonId): array
    {
        return ChatGuest::where('lesson_id', $lessonId)->whereNotNull('bot')->pluck('id')
            ->map(fn ($id) => LiveChatService::GUEST_BASE + (int) $id)->all();
    }

    /** Ход ботов урока, если пришло время. Вызывается из опроса ленты. */
    public function tick(Lesson $lesson): void
    {
        $due = ChatBotRun::where('lesson_id', $lesson->id)->where('running', true)
            ->where('next_tick_at', '<=', now())->pluck('id');
        foreach ($due as $id) {
            $claimed = ChatBotRun::whereKey($id)->where('running', true)->where('next_tick_at', '<=', now())
                ->update(['next_tick_at' => now()->addSeconds((int) config('live_chat.bots.tick', 2))]);
            if ($claimed) {
                $this->runTick($lesson, ChatBotRun::find($id));
            }
        }
    }

    private function runTick(Lesson $lesson, ChatBotRun $run): void
    {
        $guest = ChatGuest::find($run->guest_id);
        $persona = config('live_chat.bots.personas.'.$run->persona);
        $tempo = config('live_chat.bots.tempos.'.$run->tempo);
        if (! $guest || ! $persona || ! $tempo) {
            $run->update(['running' => false, 'stopped_at' => now()]);

            return;
        }
        $state = $this->chat->state($lesson, $this->chat->chatFor($lesson))['state'];
        $t = new BotTick($run, $lesson, LiveChatService::guestUser($guest), $tempo, $state, $this->chat);
        $t->readFresh();
        if ($t->canWrite()) {
            app($persona['class'])->act($t);
            $t->flush();
        }
        // Не затирать «остановлен», если админ нажал «стоп» во время хода.
        ChatBotRun::whereKey($run->id)->update(['state' => json_encode($t->state, JSON_UNESCAPED_UNICODE)]);
    }

    /** @throws ChatRefused */
    private function persona(string $key): array
    {
        $p = config('live_chat.bots.personas.'.$key);
        if (! $p) {
            throw new ChatRefused('bot', 'Такого бота нет');
        }

        return $p;
    }

    /** @throws ChatRefused */
    private function assertTempo(string $tempo): void
    {
        if (! config('live_chat.bots.tempos.'.$tempo)) {
            throw new ChatRefused('tempo', 'Такого темпа нет');
        }
    }
}
