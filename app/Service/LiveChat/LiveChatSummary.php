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
use App\Models\LessonView;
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

    /** Сколько секунд эфира нужно, чтобы урок вошёл в серию (`streak`). */
    public const STREAK_MIN_SECONDS = 300;

    /** «Общительный» — от стольких сообщений (меньше — не номинация). */
    public const CHATTY_MIN = 5;

    public function __construct(private LiveChatService $chat)
    {
    }

    /** Все блоки (для предпросмотра в пульте). Пустые — null. */
    public function build(Lesson $lesson): array
    {
        $msgs = ChatMessage::where('lesson_id', $lesson->id)->whereNull('deleted_at')->whereNull('card')
            ->get(['id', 'user_id', 'author_name', 'body', 'is_question', 'answered_at', 'thread_id', 'created_at']);
        $team = $this->teamIds($msgs->pluck('user_id'));
        // Боты чата (плашка «Бот») — не ученики: в героях их нет.
        $bots = array_flip(\App\Service\LiveChat\Bots\ChatBots::ids($lesson->id));
        $students = $msgs->reject(fn ($m) => isset($team[$m->user_id]) || isset($bots[$m->user_id]));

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
     * Личная строка ученика: верные ответы, корм (за ответы + за просмотр
     * эфира), «пон», ответы на его вопросы, серия эфиров подряд. Число
     * сообщений не показываем — подталкивает спамить ради цифры.
     */
    public function personal(int $lessonId, User $u): array
    {
        $votes = ChatPollVote::whereIn('poll_id', ChatPoll::where('lesson_id', $lessonId)->pluck('id'))
            ->where('user_id', $u->id)->whereNotNull('choice')->get(['choice']); // только «Пон / Не пон»

        // Вопрос отвечен — отметка «✓ Есть ответ» или ответ команды в его ветке.
        $questions = ChatMessage::where('lesson_id', $lessonId)->where('user_id', $u->id)
            ->whereNull('thread_id')->whereNull('deleted_at')->where('is_question', true)->get(['id', 'answered_at']);
        $replies = $questions->isEmpty() ? collect() : ChatMessage::whereIn('thread_id', $questions->pluck('id'))
            ->whereNull('deleted_at')->get(['thread_id', 'user_id']);
        $team = $this->teamIds($replies->pluck('user_id'));
        $replied = $replies->filter(fn ($r) => isset($team[$r->user_id]))->pluck('thread_id')->flip();
        $qa = $questions->filter(fn ($q) => $q->answered_at || isset($replied[$q->id]))->count();

        return [
            'answers' => ChatReward::where('lesson_id', $lessonId)->where('user_id', $u->id)->count(),
            'corm' => (int) ChatReward::where('lesson_id', $lessonId)->where('user_id', $u->id)->sum('corm'),
            'watch' => (int) LessonView::where(['lesson_id' => $lessonId, 'user_id' => $u->id, 'kind' => LessonView::KIND_LIVE])->value('live_corm'),
            'yes' => $votes->where('choice', true)->count(),
            'votes' => $votes->count(),
            'qa' => $qa,
            'streak' => $this->streak($lessonId, $u),
        ];
    }

    /**
     * Сколько эфиров курса подряд ученик был — считая этот, назад по
     * расписанию (уроки с эфиром, meet_link). «Был» — смотрел эфир хотя бы
     * STREAK_MIN_SECONDS (live_corm_seconds копится только пока эфир идёт)
     * или писал в чат урока. Данные о просмотре эфира — с 01.12.2026, о чате —
     * с 28.11.2026: более ранние уроки серию обрывают.
     */
    private function streak(int $lessonId, User $u): int
    {
        $session = Lesson::with('courseSession')->find($lessonId)?->courseSession;
        if (! $session || ! $session->date) {
            return 0;
        }
        $date = Carbon::parse($session->date)->toDateString();
        $ids = Lesson::query()->whereNotNull('meet_link')->where('meet_link', '!=', '')
            ->join('course_sessions', 'course_sessions.id', '=', 'lessons.course_session_id')
            ->where('course_sessions.course_id', $session->course_id)
            ->where(fn ($q) => $q->where('course_sessions.date', '<', $date)
                ->orWhere(fn ($q) => $q->where('course_sessions.date', $date)->where('course_sessions.start_time', '<=', $session->start_time)))
            ->orderByDesc('course_sessions.date')->orderByDesc('course_sessions.start_time')
            ->limit(50)->pluck('lessons.id');
        if ($ids->isEmpty()) {
            return 0;
        }
        $was = LessonView::whereIn('lesson_id', $ids)->where(['user_id' => $u->id, 'kind' => LessonView::KIND_LIVE])
            ->where('live_corm_seconds', '>=', self::STREAK_MIN_SECONDS)->pluck('lesson_id')
            ->merge(ChatMessage::whereIn('lesson_id', $ids)->where('user_id', $u->id)->whereNull('card')->distinct()->pluck('lesson_id'))
            ->flip();
        $n = 0;
        foreach ($ids as $id) {
            if (! isset($was[$id])) {
                break;
            }
            $n++;
        }

        return $n;
    }

    // ── Блоки ─────────────────────────────────────────────────────────

    private function emotion(Lesson $lesson): ?array
    {
        $bots = \App\Service\LiveChat\Bots\ChatBots::ids($lesson->id);
        $byCode = ChatEmotion::where('lesson_id', $lesson->id)->whereNull('withdrawn_at')
            ->withCount(['supports' => fn ($q) => $q->whereNotIn('user_id', $bots)])->get()
            ->groupBy('code')->map(fn ($g) => $g->count() + $g->sum('supports_count'))->sortDesc();
        if ($byCode->isEmpty()) {
            return null;
        }
        $code = $byCode->keys()->first();
        $info = collect(app(LiveChatRoom::class)->emotionCatalog())->firstWhere('code', $code);

        return ['code' => $code, 'e' => $info['e'] ?? '❔', 'label' => $info['label'] ?? $code, 'img' => $info['img'] ?? null, 'c' => (int) $byCode->first()];
    }

    /**
     * Герои: пьедестал по корму, первый верный ответ, ранняя пташка, самый
     * любопытный, общительный, душа чата, сообщение урока. Каждая номинация —
     * настоящему лидеру, даже если у него уже есть другая (решение 02.12.2026:
     * отдать «любопытного» второму с 3 вопросами, когда у лидера 10, —
     * несправедливо). Номинации одного человека браузер собирает в одну строку
     * (по `uid`). Ничья — у того, кто начал раньше (первое сообщение урока).
     */
    private function heroes(Lesson $lesson, $students): ?array
    {
        $names = $students->sortBy('id')->groupBy('user_id')->map(fn ($g) => $g->last()->author_name);
        $name = fn ($uid) => $names[$uid] ?? ChatMessage::where('lesson_id', $lesson->id)->where('user_id', $uid)->latest('id')->value('author_name');
        $who = fn ($uid, array $extra = []) => ['uid' => (int) $uid, 'n' => $name($uid)] + $extra;

        $rewards = ChatReward::where('lesson_id', $lesson->id)->orderBy('message_id')->get(['user_id', 'corm', 'message_id']);
        $podium = $rewards->groupBy('user_id')->map(fn ($g) => (int) $g->sum('corm'))->sortDesc()->take(3);
        $top = [];
        foreach ($podium as $uid => $c) {
            $top[] = $who($uid, ['c' => $c]);
        }
        $first = $rewards->first()?->user_id;

        // «Ранняя пташка» — первым написал до начала урока по расписанию.
        $start = $lesson->courseSession?->date ? $lesson->courseSession->startDateTime() : null;
        $early = $start ? $students->where('created_at', '<', $start)->sortBy('id')->first() : null;
        $bird = $early?->user_id;

        $curious = $students->whereNull('thread_id')->where('is_question', true)->groupBy('user_id')->map->count()->sortDesc();
        $cUid = $curious->keys()->first();

        // «Общительный» — больше всех сообщений (с ответами в ветках).
        $chatty = $students->groupBy('user_id')->map->count()->sortDesc();
        $chUid = $chatty->keys()->first(fn ($uid) => $chatty[$uid] >= self::CHATTY_MIN);

        // Реакции на сообщения учеников (свои реакции не в счёт).
        $byMsg = $students->pluck('user_id', 'id');
        $botIds = \App\Service\LiveChat\Bots\ChatBots::ids($lesson->id); // реакции бота — не в счёт
        $perMsg = [];
        if ($byMsg->isNotEmpty()) {
            foreach (ChatMessageReaction::whereIn('message_id', $byMsg->keys())->get(['message_id', 'user_id']) as $r) {
                if ((int) $r->user_id !== (int) $byMsg[$r->message_id] && ! in_array((int) $r->user_id, $botIds, true)) {
                    $perMsg[$r->message_id] = ($perMsg[$r->message_id] ?? 0) + 1;
                }
            }
        }

        // «Сообщение урока» — больше всего реакций, цитатой (отдельно от
        // номинаций человека: это про сообщение).
        $msg = null;
        $roots = $students->whereNull('thread_id')->keyBy('id');
        $best = collect($perMsg)->filter(fn ($c, $id) => $c >= 2 && $roots->has($id))
            ->sortKeys()->sortDesc()->keys()->first();
        if ($best) {
            $m = $roots[$best];
            $msg = $who($m->user_id, ['id' => (int) $m->id, 'text' => \Illuminate\Support\Str::limit($m->body, 140), 'c' => $perMsg[$best]]);
        }

        // «Душа чата» — больше всего реакций на свои сообщения. Порядок — как у
        // остальных: при ничьей тот, кто начал писать раньше.
        $soul = $students->groupBy('user_id')->map(fn ($g) => $g->sum(fn ($m) => $perMsg[$m->id] ?? 0))
            ->filter(fn ($c) => $c >= 2)->sortDesc();
        $sUid = $soul->keys()->first();

        $out = [
            'top' => $top,
            'first' => $first ? $who($first) : null,
            'bird' => $bird ? $who($bird, ['ts' => $early->created_at->timestamp]) : null,
            'curious' => $cUid ? $who($cUid, ['c' => $curious[$cUid]]) : null,
            'chatty' => $chUid ? $who($chUid, ['c' => $chatty[$chUid]]) : null,
            'soul' => $sUid ? $who($sUid, ['c' => $soul[$sUid]]) : null,
            'msg' => $msg,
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
