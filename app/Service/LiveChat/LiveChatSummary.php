<?php

namespace App\Service\LiveChat;

use App\Models\ChatEmotion;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatPoll;
use App\Models\ChatPollVote;
use App\Models\ChatReward;
use App\Models\CourseSession;
use App\Models\Homework;
use App\Models\Lesson;
use App\Models\User;
use Carbon\Carbon;

/**
 * Итоги урока — карточка, которую админ отправляет в чат (обычно в конце
 * эфира). Блоки: главная эмоция, герои урока, что дальше; плюс личная
 * строка — её каждый ученик видит свою (считается при показе, в карточке
 * не хранится). Публично — только то, что интересно ученику (29.11.2026):
 * цифры урока (онлайн, минуты, сообщения), средний «пон», «жаркий момент»
 * по часам, вопросы без ответа — аналитика команды, она во вкладке
 * «📊 Итоги» (`LiveChatRoom::stats`). Корм — в пьедестале героев.
 */
class LiveChatSummary
{
    public const BLOCKS = ['emotion', 'heroes', 'next', 'me'];

    public function __construct(private LiveChatService $chat)
    {
    }

    /** Все блоки (для предпросмотра в пульте). Пустые — null. */
    public function build(Lesson $lesson): array
    {
        $msgs = ChatMessage::where('lesson_id', $lesson->id)->whereNull('deleted_at')->whereNull('card')
            ->get(['id', 'user_id', 'author_name', 'is_question', 'answered_at', 'thread_id', 'created_at']);
        $team = $this->teamIds($msgs->pluck('user_id'));
        $students = $msgs->reject(fn ($m) => isset($team[$m->user_id]));

        return [
            'emotion' => $this->emotion($lesson),
            'heroes' => $this->heroes($lesson, $students),
            'next' => $this->next($lesson),
        ];
    }

    /** Отправить в чат: выбранные блоки + пара слов от преподавателя. */
    public function send(Lesson $lesson, User $by, array $blocks, ?string $note): ChatMessage
    {
        $blocks = array_values(array_intersect(self::BLOCKS, $blocks));
        $data = array_intersect_key($this->build($lesson), array_flip($blocks));
        $note = trim((string) $note) ?: null;
        $card = ['type' => 'summary', 'blocks' => $data, 'note' => $note, 'me' => in_array('me', $blocks, true)];

        return $this->chat->mutate($this->chat->chatFor($lesson), fn ($v) => ChatMessage::create([
            'lesson_id' => $lesson->id,
            'user_id' => $by->id,
            'author_name' => $this->chat->teamName($by),
            'author_badge' => $this->chat->teamBadge($by),
            'body' => $note ?? 'Итоги урока',
            'card' => $card,
            'version' => $v,
        ]));
    }

    /**
     * Личная строка ученика: верные ответы, корм, «пон». Число сообщений
     * не показываем — подталкивает спамить ради цифры.
     */
    public function personal(int $lessonId, User $u): array
    {
        $votes = ChatPollVote::whereIn('poll_id', ChatPoll::where('lesson_id', $lessonId)->pluck('id'))
            ->where('user_id', $u->id)->whereNotNull('choice')->get(['choice']); // только «Пон / Не пон»

        return [
            'answers' => ChatReward::where('lesson_id', $lessonId)->where('user_id', $u->id)->count(),
            'corm' => (int) ChatReward::where('lesson_id', $lessonId)->where('user_id', $u->id)->sum('corm'),
            'yes' => $votes->where('choice', true)->count(),
            'votes' => $votes->count(),
        ];
    }

    // ── Блоки ─────────────────────────────────────────────────────────

    private function emotion(Lesson $lesson): ?array
    {
        $byCode = ChatEmotion::where('lesson_id', $lesson->id)->whereNull('withdrawn_at')->withCount('supports')->get()
            ->groupBy('code')->map(fn ($g) => $g->count() + $g->sum('supports_count'))->sortDesc();
        if ($byCode->isEmpty()) {
            return null;
        }
        $code = $byCode->keys()->first();
        $info = collect(app(LiveChatRoom::class)->emotionCatalog())->firstWhere('code', $code);

        return ['code' => $code, 'e' => $info['e'] ?? '❔', 'label' => $info['label'] ?? $code, 'img' => $info['img'] ?? null, 'c' => (int) $byCode->first()];
    }

    /**
     * Герои: пьедестал по корму, первый верный ответ, самый любопытный, душа
     * чата. Один человек — одна награда: иначе самый активный забирает всё,
     * а смысл — отметить побольше людей. Пьедестал раздаётся первым; первый
     * верный ответ — только если это не призёр (заменить некем — неправда);
     * любопытный и душа — лучший из ещё не отмеченных.
     */
    private function heroes(Lesson $lesson, $students): ?array
    {
        $names = $students->sortBy('id')->groupBy('user_id')->map(fn ($g) => $g->last()->author_name);
        $name = fn ($uid) => $names[$uid] ?? ChatMessage::where('lesson_id', $lesson->id)->where('user_id', $uid)->latest('id')->value('author_name');
        $taken = [];

        $rewards = ChatReward::where('lesson_id', $lesson->id)->orderBy('message_id')->get(['user_id', 'corm', 'message_id']);
        $podium = $rewards->groupBy('user_id')->map(fn ($g) => (int) $g->sum('corm'))->sortDesc()->take(3);
        $top = [];
        foreach ($podium as $uid => $c) {
            $top[] = ['n' => $name($uid), 'c' => $c];
            $taken[$uid] = true;
        }
        $first = $rewards->first();
        $first = $first && ! isset($taken[$first->user_id]) ? $first->user_id : null;
        if ($first) {
            $taken[$first] = true;
        }

        $curious = $students->whereNull('thread_id')->where('is_question', true)->groupBy('user_id')->map->count()->sortDesc();
        $cUid = $curious->keys()->first(fn ($uid) => ! isset($taken[$uid]));
        if ($cUid) {
            $taken[$cUid] = true;
        }

        // «Душа чата» — больше всего реакций на свои сообщения (свои реакции не в счёт).
        $byMsg = $students->pluck('user_id', 'id');
        $soul = [];
        if ($byMsg->isNotEmpty()) {
            foreach (ChatMessageReaction::whereIn('message_id', $byMsg->keys())->get(['message_id', 'user_id']) as $r) {
                $author = $byMsg[$r->message_id];
                if ((int) $r->user_id !== (int) $author) {
                    $soul[$author] = ($soul[$author] ?? 0) + 1;
                }
            }
        }
        arsort($soul);
        $sUid = collect($soul)->filter(fn ($c, $uid) => $c >= 2 && ! isset($taken[$uid]))->keys()->first();

        $out = [
            'top' => $top,
            'first' => $first ? ['n' => $name($first)] : null,
            'curious' => $cUid ? ['n' => $name($cUid), 'c' => $curious[$cUid]] : null,
            'soul' => $sUid ? ['n' => $name($sUid), 'c' => $soul[$sUid]] : null,
        ];

        return array_filter($out) ? $out : null;
    }

    private function next(Lesson $lesson): ?array
    {
        $hw = Homework::where('lesson_id', $lesson->id)->orderBy('id')->first();
        $session = $lesson->courseSession;
        $nextLesson = null;
        if ($session && $session->date) {
            $date = Carbon::parse($session->date)->toDateString();
            $next = CourseSession::visible()->where('course_id', $session->course_id)
                ->where(fn ($q) => $q->where('date', '>', $date)
                    ->orWhere(fn ($q) => $q->where('date', $date)->where('start_time', '>', $session->start_time)))
                ->orderBy('date')->orderBy('start_time')->first();
            if ($next) {
                $nextLesson = ['ts' => Carbon::parse(Carbon::parse($next->date)->toDateString().' '.($next->start_time ?: '00:00'))->timestamp];
            }
        }
        $out = [
            'hw' => $hw ? ['title' => $hw->title, 'due' => $hw->due_at?->timestamp, 'url' => route('student.submissions.create', $hw)] : null,
            'lesson' => $nextLesson,
        ];

        return $hw || $nextLesson ? $out : null;
    }

    /** @return array<int, true> id пользователей команды среди авторов */
    private function teamIds($uids): array
    {
        return User::whereIn('id', $uids->unique()->filter(fn ($id) => $id < LiveChatService::GUEST_BASE))
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_MENTOR])->pluck('id')->flip()->map(fn () => true)->all();
    }
}
