<?php

namespace App\Service\LiveChat\Clips;

use App\Models\ChatClip;
use App\Models\ChatClipPledge;
use App\Models\ChatClipRound;
use App\Models\ChatMessage;
use App\Models\ChatPoll;
use App\Models\Lesson;
use App\Models\LessonChat;
use App\Models\User;
use App\Service\FishFoodService;
use App\Service\LiveChat\ChatRefused;
use App\Service\LiveChat\ChatState;
use App\Service\LiveChat\LiveChatService;
use App\Service\LiveChat\ReplayClock;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * «Тикток» на эфире: ученик выбирает категорию, ролик из неё выпадает
 * случайный (pick — сразу, чтобы браузеры успели его скачать), остальные
 * скидываются кормом; набрали config('live_chat.clips.goal') — ролик минуту
 * идёт у всех отдельным слоем без звука. Не набрали — корм возвращается.
 *
 * Корм списывается сразу при взносе. Все изменения — через
 * LiveChatService::mutate(): строка чата заблокирована, поэтому взносы одного
 * урока идут строго по очереди — лишнего не спишется, вернётся один раз.
 *
 * Сроки проверяет tick() (опрос ленты) и, если чат уже никто не открывает, —
 * команда live-chat:settle-clips.
 */
class ChatClips
{
    private array $cfg;

    public function __construct(private LiveChatService $chat, private FishFoodService $fish)
    {
        $this->cfg = config('live_chat.clips');
    }

    // ── Ученик ────────────────────────────────────────────────────────

    /** Категории, из которых есть что показать: название, число роликов, несколько обложек. */
    public function library(): array
    {
        return ChatClip::available()->orderBy('category')->orderByDesc('id')->get()->groupBy('category')
            ->map(fn (Collection $clips, $cat) => [
                't' => (string) $cat,
                'n' => $clips->count(),
                'posters' => $clips->map->poster()->filter()->take(3)->values()->all(),
            ])->values()->all();
    }

    /** Предложить ролик из категории: сообщение-карточка в чат и первый корм от автора. @throws ChatRefused */
    public function propose(Lesson $lesson, User $u, string $category): void
    {
        $this->assertStudent($u);
        if ($this->chat->activeMute($u, $lesson)) {
            throw new ChatRefused('muted', 'Вы не можете писать в этом чате');
        }

        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($lesson, $u, $category) {
            $this->assertCanStart($lesson, $row);
            $clip = $this->pick($lesson, $category);
            $round = $this->createRound($lesson, $u, $clip, $v, 'Предлагаю включить: '.$clip->category, [
                'goal' => $this->cfg['goal'],
                'status' => ChatClipRound::COLLECTING,
                'collect_until' => now()->addSeconds($this->cfg['collect_seconds']),
            ]);
            $this->charge($round, $u);
            $this->startIfCollected($round);
        });
    }

    /** Поддержать: −1 корм. @throws ChatRefused */
    public function support(Lesson $lesson, User $u, int $roundId): void
    {
        $this->assertStudent($u);
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($lesson, $u, $roundId) {
            $round = $this->collecting($lesson, $roundId);
            $this->assertOpen($lesson, $row);
            if ($reason = $this->blocked($lesson, $row)) {
                throw new ChatRefused('paused', $reason);
            }
            // paused_at ещё стоит — срок сбора продлит ближайший tick()
            if (! $round->paused_at && $round->collect_until->isPast()) {
                throw new ChatRefused('gone', 'Время сбора вышло');
            }
            if ($round->pledges()->where('user_id', $u->id)->sum('corm') >= $this->cfg['per_student']) {
                throw new ChatRefused('limit', 'От одного ученика — не больше '.$this->cfg['per_student'].' корма');
            }
            $this->charge($round, $u);
            $this->startIfCollected($round);
            $this->touchMessage($round, $v);
        });
    }

    // ── Преподаватель ─────────────────────────────────────────────────

    /** Докинуть недостающее — ни с кого не списывается. @throws ChatRefused */
    public function topUp(Lesson $lesson, User $admin, int $roundId): void
    {
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($lesson, $admin, $roundId) {
            $round = $this->collecting($lesson, $roundId);
            $this->assertOpen($lesson, $row);
            $round->pledges()->create([
                'user_id' => $admin->id, 'name' => $this->chat->teamName($admin),
                'corm' => max(1, $round->goal - $this->collected($round)), 'is_team' => true,
            ]);
            $this->startIfCollected($round);
            $this->touchMessage($round, $v);
        });
    }

    /** Включить случайный ролик категории сразу, без сбора. @throws ChatRefused */
    public function playNow(Lesson $lesson, User $admin, string $category): void
    {
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($lesson, $admin, $category) {
            $this->assertOpen($lesson, $row);
            if ($this->current($lesson)) {
                throw new ChatRefused('busy', 'Сначала закончите текущий сбор или показ');
            }
            $clip = $this->pick($lesson, $category);
            $this->createRound($lesson, $admin, $clip, $v, 'Включаю: '.$clip->category, ['goal' => 0, 'status' => ChatClipRound::SHOWN] + $this->showTimes());
        });
    }

    /**
     * Отменить сбор или убрать ролик с экрана. Корм возвращается, если шёл
     * сбор или показ длился меньше refund_show_seconds.
     *
     * @throws ChatRefused
     */
    public function stop(Lesson $lesson, int $roundId): void
    {
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v) use ($lesson, $roundId) {
            $round = ChatClipRound::where('lesson_id', $lesson->id)->find($roundId);
            if ($round && $round->status === ChatClipRound::COLLECTING) {
                $this->finish($round, ChatClipRound::CANCELLED);
            } elseif ($round && $round->isShowing()) {
                $refund = now()->lt($round->starts_at->copy()->addSeconds($this->cfg['refund_show_seconds']));
                $round->update(['ends_at' => now()]);
                if ($refund) {
                    $this->refund($round);
                }
            } else {
                throw new ChatRefused('gone', 'Уже закончилось');
            }
            $this->touchMessage($round, $v);
        });
    }

    /** Ролики на этом уроке: выключить (сбор отменяется, корм возвращается) или включить. */
    public function setOff(Lesson $lesson, bool $off): void
    {
        if ($off && ($round = $this->current($lesson))) {
            $this->stopQuietly($lesson, $round);
        }
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($off) {
            $row->clips_off = $off;
        });
    }

    /** Админ удалил сообщение-карточку — вместе с ним закрывается сбор или показ. */
    public function messageDeleted(Lesson $lesson, ChatMessage $msg): void
    {
        $round = ChatClipRound::where('message_id', $msg->id)->first();
        if ($round && ($round->status === ChatClipRound::COLLECTING || $round->isShowing())) {
            $this->stopQuietly($lesson, $round);
        }
    }

    private function stopQuietly(Lesson $lesson, ChatClipRound $round): void
    {
        try {
            $this->stop($lesson, $round->id);
        } catch (ChatRefused) {
            // закончился сам, пока останавливали
        }
    }

    // ── Ход времени ───────────────────────────────────────────────────

    /**
     * Закрыть просроченный сбор, поставить на паузу на время тишины и
     * опроса, снять с паузы. Зовётся на каждый опрос ленты: когда сбора нет —
     * это один запрос по индексу.
     */
    public function tick(Lesson $lesson): void
    {
        $round = ChatClipRound::where('lesson_id', $lesson->id)->where('status', ChatClipRound::COLLECTING)->first();
        if (! $round || ! $this->step($lesson, $round, $this->chat->chatFor($lesson))) {
            return;
        }
        $this->chat->mutate($this->chat->chatFor($lesson), function ($v, LessonChat $row) use ($lesson, $round) {
            // под блокировкой — заново: соседний опрос мог успеть раньше
            $fresh = ChatClipRound::find($round->id);
            $step = $fresh ? $this->step($lesson, $fresh, $row) : null;
            if (! $step) {
                return;
            }
            if ($step === 'fail') {
                $this->finish($fresh, ChatClipRound::FAILED);
            } elseif ($step === 'pause') {
                $fresh->update(['paused_at' => now()]);
            } else {
                $fresh->update([
                    'collect_until' => $fresh->collect_until->copy()->addSeconds(max(0, now()->timestamp - $fresh->paused_at->timestamp)),
                    'paused_at' => null,
                ]);
            }
            $this->touchMessage($fresh, $v);
        });
    }

    private function step(Lesson $lesson, ChatClipRound $round, LessonChat $chat): ?string
    {
        if ($round->status !== ChatClipRound::COLLECTING) {
            return null;
        }
        if (! ChatState::canWrite($this->chat->state($lesson, $chat)['state'])) {
            return 'fail';
        }
        if ($this->blocked($lesson, $chat)) {
            return $round->paused_at ? null : 'pause';
        }
        if ($round->paused_at) {
            return 'resume';
        }

        return $round->collect_until->isPast() ? 'fail' : null;
    }

    // ── Для браузера ──────────────────────────────────────────────────

    /**
     * Что сейчас с роликами. Время — «сколько секунд осталось / прошло», а не
     * часы: часы у учеников врут, а ролик должен идти у всех с одного места.
     */
    public function snapshot(Lesson $lesson, LessonChat $chat): array
    {
        $round = $this->current($lesson);
        $next = $round ? null : $this->nextAt($lesson);

        return [
            'off' => (bool) $chat->clips_off,
            'wait' => $next ? max(0, $next->timestamp - now()->timestamp) : 0,
            'round' => $round ? ['id' => $round->id, 'mid' => $round->message_id] + $this->roundOut($round) : null,
        ];
    }

    /**
     * Карточки роликов: id сообщения → данные.
     *
     * @param  int[]  $messageIds
     */
    public function cards(array $messageIds, User $viewer): array
    {
        $rounds = $messageIds ? ChatClipRound::whereIn('message_id', $messageIds)->with(['clip', 'pledges'])->get() : new Collection();

        return $rounds->mapWithKeys(fn (ChatClipRound $r) => [$r->message_id => [
            'type' => 'clip', 'id' => $r->id,
            'mine' => (int) $r->pledges->where('user_id', $viewer->id)->where('is_team', false)->sum('corm'),
        ] + $this->roundOut($r)])->all();
    }

    private function roundOut(ChatClipRound $r): array
    {
        $now = now()->timestamp;
        $showing = $r->isShowing();

        return [
            's' => $r->status === ChatClipRound::SHOWN && ! $showing ? 'done' : $r->status,
            'cat' => $r->category,
            'clip' => $r->clip?->toClient(),
            'goal' => $r->goal,
            'c' => (int) $r->pledges->sum('corm'),
            'names' => $r->pledges->pluck('name')->unique()->values()->all(),
            'back' => $r->pledges->whereNotNull('refunded_at')->isNotEmpty(),
            'paused' => $r->paused_at !== null,
            'left' => $r->status === ChatClipRound::COLLECTING
                ? max(0, $r->collect_until->timestamp - ($r->paused_at?->timestamp ?? $now)) : 0,
            // секунда показа; отрицательная — ещё не начался (чтобы узнать успели все)
            'pos' => $showing ? $now - $r->starts_at->timestamp : null,
            'dur' => $this->cfg['show_seconds'],
        ];
    }

    /** Ролики для записи урока: всё с секундами записи, как у сообщений. */
    public function replay(Lesson $lesson, ReplayClock $clock): array
    {
        return ChatClipRound::where('lesson_id', $lesson->id)->whereNotNull('ends_at')->orderBy('id')->with(['clip', 'pledges'])->get()
            ->filter(fn (ChatClipRound $r) => $r->clip !== null)
            ->map(fn (ChatClipRound $r) => [
                'id' => $r->id,
                'mid' => $r->message_id,
                'clip' => $r->clip->toClient(),
                'goal' => $r->goal,
                's' => $r->status,
                't' => $clock->offset($r->created_at->timestamp),
                'tStart' => $r->starts_at ? $clock->offset($r->starts_at->timestamp) : null,
                'tEnd' => $clock->offset($r->ends_at->timestamp),
                'dur' => $this->cfg['show_seconds'],
                'sup' => $r->pledges->map(fn (ChatClipPledge $p) => [$clock->offset($p->created_at->timestamp), $p->name, $p->corm])->values()->all(),
            ])->values()->all();
    }

    // ── Служебное ─────────────────────────────────────────────────────

    /** Идёт сбор или показ. */
    private function current(Lesson $lesson): ?ChatClipRound
    {
        return ChatClipRound::where('lesson_id', $lesson->id)
            ->where(fn ($q) => $q->where('status', ChatClipRound::COLLECTING)
                ->orWhere(fn ($q) => $q->where('status', ChatClipRound::SHOWN)->where('ends_at', '>', now())))
            ->with(['clip', 'pledges'])->orderByDesc('id')->first();
    }

    /** Когда можно предложить следующий: после показа пауза длиннее, чем после неудачи. */
    private function nextAt(Lesson $lesson): ?Carbon
    {
        $last = ChatClipRound::where('lesson_id', $lesson->id)->whereNotNull('ends_at')->orderByDesc('id')->first();
        if (! $last) {
            return null;
        }
        $at = $last->ends_at->copy()->addSeconds($last->status === ChatClipRound::SHOWN ? $this->cfg['cooldown'] : $this->cfg['fail_cooldown']);

        return $at->isFuture() ? $at : null;
    }

    /** Почему сейчас нельзя (тишина, опрос) — словами; null — можно. В перерыв можно. */
    private function blocked(Lesson $lesson, LessonChat $chat): ?string
    {
        if ($chat->quiet_until?->isFuture()) {
            return 'Недоступно во время тишины';
        }
        $poll = ChatPoll::where('lesson_id', $lesson->id)->orderByDesc('id')->first();

        return $poll && $poll->isActive() ? 'Сначала закончится опрос' : null;
    }

    /** @throws ChatRefused */
    private function assertStudent(User $u): void
    {
        if ($u->is_demo) {
            throw new ChatRefused('demo', 'В демо-режиме это недоступно');
        }
        if (LiveChatService::isTeam($u) || LiveChatService::isGuest($u)) {
            throw new ChatRefused('clip', 'Скидываются кормом только ученики');
        }
    }

    /** @throws ChatRefused */
    private function assertOpen(Lesson $lesson, LessonChat $chat): void
    {
        if (! ChatState::canWrite($this->chat->state($lesson, $chat)['state'])) {
            throw new ChatRefused('closed', 'Чат закрыт');
        }
    }

    /** @throws ChatRefused */
    private function assertCanStart(Lesson $lesson, LessonChat $chat): void
    {
        $this->assertOpen($lesson, $chat);
        if ($chat->clips_off) {
            throw new ChatRefused('off', 'На этом уроке ролики выключены');
        }
        if ($reason = $this->blocked($lesson, $chat)) {
            throw new ChatRefused('paused', $reason);
        }
        if ($current = $this->current($lesson)) {
            throw new ChatRefused('busy', $current->status === ChatClipRound::COLLECTING ? 'Уже собираем на другой ролик' : 'Ролик уже идёт');
        }
        if ($next = $this->nextAt($lesson)) {
            $s = max(1, $next->timestamp - now()->timestamp);
            throw new ChatRefused('cooldown', 'Следующий ролик можно предложить через '.intdiv($s, 60).':'.str_pad((string) ($s % 60), 2, '0', STR_PAD_LEFT));
        }
    }

    /**
     * Случайный ролик категории. Сначала — те, которых на этом уроке ещё не
     * было; показали все — любой, кроме последнего показанного.
     *
     * @throws ChatRefused
     */
    private function pick(Lesson $lesson, string $category): ChatClip
    {
        $clips = ChatClip::available()->where('category', $category)->get();
        if ($clips->isEmpty()) {
            throw new ChatRefused('clip', 'В этой категории пока нет роликов');
        }
        $shown = ChatClipRound::where('lesson_id', $lesson->id)->where('status', ChatClipRound::SHOWN)
            ->whereIn('clip_id', $clips->modelKeys())->orderBy('id')->pluck('clip_id');
        $fresh = $clips->whereNotIn('id', $shown->all());
        if ($fresh->isEmpty()) {
            $fresh = $clips->where('id', '!=', $shown->last());
        }

        return ($fresh->isEmpty() ? $clips : $fresh)->random();
    }

    /** @throws ChatRefused */
    private function collecting(Lesson $lesson, int $roundId): ChatClipRound
    {
        return ChatClipRound::where('lesson_id', $lesson->id)->where('status', ChatClipRound::COLLECTING)->find($roundId)
            ?? throw new ChatRefused('gone', 'Сбор уже закончился');
    }

    private function createRound(Lesson $lesson, User $u, ChatClip $clip, int $v, string $text, array $fields): ChatClipRound
    {
        $name = $this->chat->displayName($u);
        $msg = ChatMessage::create([
            'lesson_id' => $lesson->id,
            'user_id' => $u->id,
            'author_name' => $name,
            'author_badge' => LiveChatService::isTeam($u) ? $this->chat->teamBadge($u) : null,
            'body' => $text,
            'is_question' => false,
            'version' => $v,
        ]);
        $msg->forceFill(['card' => ['type' => 'clip']])->save();

        return ChatClipRound::create($fields + [
            'lesson_id' => $lesson->id, 'clip_id' => $clip->id, 'category' => $clip->category, 'message_id' => $msg->id,
            'user_id' => $u->id, 'author_name' => $name,
        ]);
    }

    private function collected(ChatClipRound $round): int
    {
        return (int) $round->pledges()->sum('corm');
    }

    /** Списать 1 корм и записать взнос. @throws ChatRefused */
    private function charge(ChatClipRound $round, User $u): void
    {
        if (! $this->fish->spendOnClip($u, 1)) {
            throw new ChatRefused('corm', 'Не хватает корма');
        }
        $round->pledges()->create(['user_id' => $u->id, 'name' => $this->chat->displayName($u), 'corm' => 1]);
    }

    private function startIfCollected(ChatClipRound $round): void
    {
        if ($this->collected($round) >= $round->goal) {
            $round->update(['status' => ChatClipRound::SHOWN, 'paused_at' => null] + $this->showTimes());
        }
    }

    /** Показ — через lead_seconds: за это время о нём узнают все (опрос раз в 2 с). */
    private function showTimes(): array
    {
        $start = now()->addSeconds($this->cfg['lead_seconds']);

        return ['starts_at' => $start, 'ends_at' => $start->copy()->addSeconds($this->cfg['show_seconds'])];
    }

    private function finish(ChatClipRound $round, string $status): void
    {
        $round->update(['status' => $status, 'ends_at' => now(), 'paused_at' => null]);
        $this->refund($round);
    }

    private function refund(ChatClipRound $round): void
    {
        $rows = $round->pledges()->where('is_team', false)->whereNull('refunded_at')->get();
        foreach ($rows->groupBy('user_id') as $userId => $mine) {
            if ($user = User::find($userId)) {
                $this->fish->refundClip($user, (int) $mine->sum('corm'));
            }
        }
        ChatClipPledge::whereIn('id', $rows->pluck('id'))->update(['refunded_at' => now()]);
    }

    private function touchMessage(ChatClipRound $round, int $v): void
    {
        ChatMessage::whereKey($round->message_id)->update(['version' => $v]);
    }
}
