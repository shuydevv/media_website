<?php

namespace Tests\Feature\LiveChat;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\LessonChat;
use App\Models\User;
use App\Service\EnrollmentService;
use App\Service\LiveChat\LiveChatService;
use Tests\TestCase;

/** Чат трансляции, шаг 2: эмоции, «Пон / Не пон», перерыв, тишина, онлайн, гости. */
class LiveChatRoomTest extends TestCase
{
    private Lesson $lesson;

    private Course $course;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['live_chat.enabled' => true]);
        $this->course = Course::create(['title' => 'Курс', 'description' => 'Тест', 'price_cents' => 100000]);
        $session = CourseSession::create([
            'course_id' => $this->course->id, 'date' => now()->subMinutes(5)->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'), 'end_time' => now()->addMinutes(85)->format('H:i:s'),
            'duration_minutes' => 90, 'status' => 'active',
        ]);
        $this->lesson = Lesson::create(['course_session_id' => $session->id, 'title' => 'Урок', 'meet_link' => 'live0abc123']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'chat_name' => 'Александр Полтавский']);
    }

    /** Ученик курса; $fed — сколько скормил акуле (уровень: 120 → 3-й, 400 → 4-й). */
    private function student(string $first, int $fed = 0): User
    {
        $u = User::factory()->create(['role' => User::ROLE_READER, 'first_name' => $first, 'last_name' => 'Тестов', 'fish_total_fed' => $fed]);
        app(EnrollmentService::class)->enrollUser($u, $this->course, ['source' => 'manual']);

        return $u;
    }

    private function feed(User $u, int $v = 0, bool $presence = false): array
    {
        $k = app(LiveChatService::class)->feedToken($u, $this->lesson);

        return $this->getJson(route('live-chat.feed', $this->lesson).'?k='.$k.'&v='.$v.($presence ? '&p=1' : ''))->assertOk()->json();
    }

    private function as(User $u, string $method, string $route, array $data = [], array $params = [])
    {
        return $this->actingAs($u)->json($method, route($route, array_merge([$this->lesson], $params)), $data);
    }

    public function test_emotions_level_support_limit_and_cooldown(): void
    {
        $low = $this->student('Миша', 0);
        $this->as($low, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertStatus(422)->assertJsonPath('error', 'level');

        $a = $this->student('Аня', 120);
        $b = $this->student('Боря', 120);
        $c = $this->student('Вика', 120);
        $d = $this->student('Гоша', 120);
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();
        // та же эмоция уже висит — это поддержка, а не новая
        $this->as($b, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();
        $emo = $this->feed($low)['emo'];
        $this->assertCount(1, $emo);
        $this->assertSame(1, $emo[0]['c']);
        $this->assertSame(['Боря Т.'], $emo[0]['names']);

        $this->as($c, 'POST', 'live-chat.emotion', ['code' => 'slow'])->assertOk();
        $this->as($d, 'POST', 'live-chat.emotion', ['code' => 'imba'])->assertOk();
        $this->as($b, 'POST', 'live-chat.emotion', ['code' => 'lol'])->assertStatus(422)->assertJsonPath('message', 'Максимум эмоций на экране');

        // через минуту эмоции исчезли, но у Ани ещё не прошло 5 минут
        $this->travel(61)->seconds();
        $this->assertSame([], $this->feed($low)['emo']);
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'lol'])->assertStatus(422)->assertJsonPath('error', 'cooldown');
        $this->travel(5)->minutes();
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'lol'])->assertOk();
    }

    public function test_withdraw_emotion_and_unsupport(): void
    {
        $a = $this->student('Аня', 120);
        $b = $this->student('Боря', 120);
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();
        $id = $this->feed($a)['emo'][0]['id'];

        // поддержал и передумал
        $this->as($b, 'POST', 'live-chat.support', [], ['emotion' => $id])->assertOk();
        $this->assertSame(1, $this->feed($a)['emo'][0]['c']);
        // пока поддержка есть — автор не убирает, и чужую эмоцию не убрать
        $this->as($a, 'DELETE', 'live-chat.withdraw', [], ['emotion' => $id])->assertStatus(422)->assertJsonPath('error', 'supported');
        $this->as($b, 'DELETE', 'live-chat.withdraw', [], ['emotion' => $id])->assertStatus(422)->assertJsonPath('error', 'forbidden');
        $this->as($b, 'DELETE', 'live-chat.unsupport', [], ['emotion' => $id])->assertOk();
        $this->assertSame(0, $this->feed($a)['emo'][0]['c']);

        // теперь автор убирает: эмоции нет, в итогах нет, а пауза осталась
        $this->as($a, 'DELETE', 'live-chat.withdraw', [], ['emotion' => $id])->assertOk();
        $this->assertSame([], $this->feed($b)['emo']);
        $this->assertSame([], app(\App\Service\LiveChat\LiveChatRoom::class)->stats($this->lesson)['emotions']->all());
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'lol'])->assertStatus(422)->assertJsonPath('error', 'cooldown');
    }

    public function test_reward_for_answer_gives_one_corm_once_and_can_be_taken_back(): void
    {
        $a = $this->student('Аня', 0);
        $a->forceFill(['fish_corm_balance' => 5])->save();
        $mentor = User::factory()->create(['role' => User::ROLE_MENTOR]);
        $this->as($a, 'POST', 'live-chat.send', ['text' => '135'])->assertOk();
        $msg = \App\Models\ChatMessage::where('user_id', $a->id)->firstOrFail();

        $this->as($this->admin, 'POST', 'live-chat.reward', [], ['message' => $msg->id])->assertOk();
        // двое одному ответу корм не дают
        $this->as($mentor, 'POST', 'live-chat.reward', [], ['message' => $msg->id])->assertStatus(422)->assertJsonPath('error', 'rewarded');
        // ученику — нельзя
        $this->as($a, 'POST', 'live-chat.reward', [], ['message' => $msg->id])->assertForbidden();
        $this->assertSame(6, $a->fresh()->fish_corm_balance);

        $fd = collect($this->feed($a)['msgs'])->firstWhere('id', $msg->id)['fd'];
        $this->assertSame(1, $fd['c']);
        $this->assertSame('Александр Полтавский', $fd['by']);

        // промахнулись — куратор забирает
        $this->as($mentor, 'DELETE', 'live-chat.unreward', [], ['message' => $msg->id])->assertOk();
        $this->assertSame(5, $a->fresh()->fish_corm_balance);
        $this->assertArrayNotHasKey('fd', collect($this->feed($a)['msgs'])->firstWhere('id', $msg->id));

        // сообщение команды — без корма
        $this->as($mentor, 'POST', 'live-chat.send', ['text' => 'Верно!'])->assertOk();
        $own = \App\Models\ChatMessage::where('user_id', $mentor->id)->firstOrFail();
        $this->as($this->admin, 'POST', 'live-chat.reward', [], ['message' => $own->id])->assertStatus(422)->assertJsonPath('error', 'team');
    }

    public function test_summary_card_with_personal_line_for_each_student(): void
    {
        $a = $this->student('Аня', 0);
        $b = $this->student('Боря', 0);
        $this->as($a, 'POST', 'live-chat.send', ['text' => '135'])->assertOk();
        $this->as($b, 'POST', 'live-chat.send', ['text' => 'А почему так?', 'question' => true])->assertOk();
        $msg = \App\Models\ChatMessage::where('user_id', $a->id)->firstOrFail();
        $this->as($this->admin, 'POST', 'live-chat.reward', [], ['message' => $msg->id])->assertOk();
        // Аня спросила больше всех и уже на пьедестале — «любопытный» всё равно
        // её: второму с меньшим числом не передаём (решение 02.12.2026).
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'А это?', 'question' => true])->assertOk();
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'А то?', 'question' => true])->assertOk();

        $preview = $this->as($this->admin, 'GET', 'live-chat.summary')->assertOk()->json('blocks');
        $this->assertSame(['emotion', 'heroes', 'next'], array_keys($preview));
        $this->assertSame('Аня Т.', $preview['heroes']['top'][0]['n']);
        $this->assertSame(['uid' => $a->id, 'n' => 'Аня Т.'], $preview['heroes']['first']);
        $this->assertSame(['uid' => $a->id, 'n' => 'Аня Т.', 'c' => 2], $preview['heroes']['curious']);
        $this->as($a, 'GET', 'live-chat.summary')->assertForbidden();
        // Вопросы без ответа — списком только команде, во вкладке «Итоги».
        $this->assertCount(3, app(\App\Service\LiveChat\LiveChatRoom::class)->stats($this->lesson)['open']);

        $this->as($this->admin, 'POST', 'live-chat.summary.send', ['blocks' => ['general', 'heroes', 'me'], 'note' => 'Молодцы!'])->assertOk();
        $card = collect($this->feed($a)['msgs'])->firstWhere('text', 'Молодцы!')['card'];
        $this->assertSame(['heroes'], array_keys($card['blocks'])); // старый блок «general» больше не принимается
        $this->assertSame(['answers' => 1, 'corm' => 1, 'watch' => 0, 'yes' => 0, 'votes' => 0, 'qa' => 0, 'streak' => 1], $card['mine']);
        $this->assertSame(0, collect($this->feed($b)['msgs'])->firstWhere('text', 'Молодцы!')['card']['mine']['answers']);
        // у команды личной строки нет
        $this->assertArrayNotHasKey('mine', collect($this->feed($this->admin)['msgs'])->firstWhere('text', 'Молодцы!')['card']);
    }

    public function test_summary_new_heroes_and_personal_extras(): void
    {
        $a = $this->student('Аня', 0);
        $b = $this->student('Боря', 0);
        $c = $this->student('Вика', 0);
        $say = function (User $u, string $text, array $extra = []) {
            $this->travel(20)->seconds(); // не попасть в медленный режим
            $this->as($u, 'POST', 'live-chat.send', ['text' => $text] + $extra)->assertOk();

            return \App\Models\ChatMessage::where('user_id', $u->id)->latest('id')->first();
        };

        // Вика пишет до начала урока (чат открыт за 15 минут) — ранняя пташка.
        $this->travelTo(now()->subMinutes(10));
        $say($c, 'Всем привет!');
        $this->travelBack();

        // Боря — общительный (5 сообщений), Аня — вопрос, на который ответили в ветке.
        foreach (range(1, 5) as $i) {
            $say($b, 'Сообщение '.$i);
        }
        $q = $say($a, 'А как это?', ['question' => true]);
        $this->travel(20)->seconds();
        $this->as($this->admin, 'POST', 'live-chat.send', ['text' => 'Вот так', 'thread' => $q->id, 'reply_to' => $q->id])->assertOk();

        // Сообщение урока — Анин вопрос, две реакции не от автора.
        $heart = \App\Models\ChatReactionType::where('noto_code', '2764_fe0f')->value('id');
        $this->as($b, 'POST', 'live-chat.react', ['reaction' => $heart], ['message' => $q->id])->assertOk();
        $this->as($c, 'POST', 'live-chat.react', ['reaction' => $heart], ['message' => $q->id])->assertOk();

        $h = $this->as($this->admin, 'GET', 'live-chat.summary')->assertOk()->json('blocks.heroes');
        $this->assertSame('Вика Т.', $h['bird']['n']);
        $this->assertSame(['uid' => $b->id, 'n' => 'Боря Т.', 'c' => 5], $h['chatty']);
        $this->assertSame(['uid' => $a->id, 'n' => 'Аня Т.', 'id' => $q->id, 'text' => 'А как это?', 'c' => 2], $h['msg']);
        // Аня лидирует сразу в двух — получает обе (в карточке — одной строкой).
        $this->assertSame('Аня Т.', $h['curious']['n']);
        $this->assertSame(['uid' => $a->id, 'n' => 'Аня Т.', 'c' => 2], $h['soul']);

        // Прошлый эфир курса Аня смотрела — серия 2; за этот эфир 3 корма за просмотр.
        $prev = CourseSession::create([
            'course_id' => $this->course->id, 'date' => now()->subDays(3)->toDateString(), 'start_time' => '18:00:00',
            'end_time' => '19:30:00', 'duration_minutes' => 90, 'status' => 'active',
        ]);
        $old = Lesson::create(['course_session_id' => $prev->id, 'title' => 'Прошлый', 'meet_link' => 'live0old']);
        \App\Models\LessonView::create(['user_id' => $a->id, 'lesson_id' => $old->id, 'kind' => 'live', 'live_corm_seconds' => 1800, 'live_corm' => 3]);
        \App\Models\LessonView::create(['user_id' => $a->id, 'lesson_id' => $this->lesson->id, 'kind' => 'live', 'live_corm_seconds' => 1900, 'live_corm' => 3]);

        $mine = app(\App\Service\LiveChat\LiveChatSummary::class)->personal($this->lesson->id, $a);
        $this->assertSame(['watch' => 3, 'qa' => 1, 'streak' => 2], array_intersect_key($mine, array_flip(['watch', 'qa', 'streak'])));
        // Боря на прошлом эфире не был — серия 1.
        $this->assertSame(1, app(\App\Service\LiveChat\LiveChatSummary::class)->personal($this->lesson->id, $b)['streak']);
    }

    public function test_admin_sets_one_status_for_lesson_or_forever(): void
    {
        $a = $this->student('Аня', 0);
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'привет'])->assertOk();
        $this->as($this->admin, 'POST', 'live-chat.status', ['text' => 'Отличник', 'color' => 'green'], ['user' => $a->id])->assertOk();
        $this->as($a, 'POST', 'live-chat.status', ['text' => 'Я сам'], ['user' => $a->id])->assertForbidden();
        $this->assertSame(['t' => 'Отличник', 'c' => 'green', 'f' => false], $this->feed($a)['msgs'][0]['st']);
        // поменять — навсегда; статус один
        $this->as($this->admin, 'POST', 'live-chat.status', ['text' => 'Легенда чата', 'color' => 'pink', 'forever' => true], ['user' => $a->id])->assertOk();
        $this->assertSame(1, \App\Models\ChatStatus::count());
        $this->assertSame('Легенда чата', $this->feed($a)['msgs'][0]['st']['t']);
        $this->as($this->admin, 'DELETE', 'live-chat.status.remove', [], ['user' => $a->id])->assertOk();
        $this->assertArrayNotHasKey('st', $this->feed($a)['msgs'][0]);
    }

    public function test_poll_understand_votes_names_and_hides_emotions(): void
    {
        $a = $this->student('Аня', 120);
        $b = $this->student('Боря');
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();

        $this->as($b, 'POST', 'live-chat.poll.start')->assertForbidden();
        $this->as($this->admin, 'POST', 'live-chat.poll.start')->assertOk();
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'imba'])->assertStatus(422)->assertJsonPath('error', 'poll');

        $this->as($a, 'POST', 'live-chat.vote', ['choice' => true])->assertOk();
        $this->as($b, 'POST', 'live-chat.vote', ['choice' => false])->assertOk();
        $this->as($b, 'POST', 'live-chat.vote', ['choice' => true])->assertStatus(422)->assertJsonPath('error', 'voted');

        $f = $this->feed($b);
        $this->assertSame([], $f['emo']); // опрос важнее эмоций
        $this->assertTrue($f['poll']['active']);
        $this->assertSame([1, 1, false], [$f['poll']['yes'], $f['poll']['no'], $f['poll']['mine']]);
        $this->assertSame(['Боря Т.'], $f['poll']['noNames']);

        $this->as($this->admin, 'DELETE', 'live-chat.poll.close')->assertOk();
        $this->assertFalse($this->feed($b)['poll']['active']);
        $this->travel(20)->seconds();
        $this->assertNull($this->feed($b)['poll']);
    }

    public function test_custom_poll_options_votes_and_not_in_understanding(): void
    {
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->as($this->admin, 'POST', 'live-chat.poll.start', ['options' => ['Только один']])->assertStatus(422);
        $this->as($this->admin, 'POST', 'live-chat.poll.start', ['options' => ['Да', 'Нет', 'Не знаю'], 'question' => 'Было сложно?'])->assertOk();

        $this->as($a, 'POST', 'live-chat.vote', ['option' => 2])->assertOk();
        $this->as($b, 'POST', 'live-chat.vote', ['option' => 3])->assertStatus(422)->assertJsonPath('error', 'option');
        $this->as($b, 'POST', 'live-chat.vote', ['option' => 0])->assertOk();

        $p = $this->feed($a)['poll'];
        $this->assertSame(['custom', 'Было сложно?', 2], [$p['kind'], $p['q'], $p['my']]);
        $this->assertSame([1, 0, 1], array_column($p['opts'], 'c'));
        $this->assertSame(['Аня Т.'], $p['opts'][2]['names']);
        $this->assertNull($p['mine']);

        // «пон / не пон» в отчёте и итогах — без своих опросов
        $this->actingAs($this->admin)->get(route('admin.user.show', $a))->assertOk()->assertDontSee('«пон / не пон»', false);
    }

    public function test_admin_ends_lesson_closes_chat_now(): void
    {
        $a = $this->student('Аня');
        $signals = app(\App\Service\LiveChat\LiveSignals::class);
        $signals->start($this->lesson); // эфир идёт, сигнала конца нет
        $this->as($a, 'POST', 'live-chat.close')->assertForbidden();

        $this->as($this->admin, 'POST', 'live-chat.close')->assertOk();
        $this->assertSame('closed', $this->feed($a)['state']['s']);
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'привет'])->assertStatus(422)->assertJsonPath('error', 'closed');

        // эфир пошёл снова — чат открыт, как после обычного конца эфира
        $signals->start($this->lesson);
        $this->assertSame('open', $this->feed($a)['state']['s']);
    }

    public function test_replay_has_emotions_and_poll_results_on_video_time(): void
    {
        $signals = app(\App\Service\LiveChat\LiveSignals::class);
        $signals->start($this->lesson);
        $a = $this->student('Аня', 120);
        $b = $this->student('Боря', 120);
        $this->travel(30)->seconds();
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();
        $this->travel(5)->seconds();
        $this->as($b, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk(); // поддержка
        $this->travel(60)->seconds();
        $this->as($this->admin, 'POST', 'live-chat.poll.start')->assertOk();
        $this->as($a, 'POST', 'live-chat.vote', ['choice' => true])->assertOk();
        $this->as($b, 'POST', 'live-chat.vote', ['choice' => false])->assertOk();
        $this->as($this->admin, 'DELETE', 'live-chat.poll.close')->assertOk();
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'спасибо'])->assertOk();
        $this->as($this->admin, 'POST', 'live-chat.close')->assertOk();

        $k = app(LiveChatService::class)->feedToken($a, $this->lesson);
        $r = $this->getJson(route('live-chat.replay', $this->lesson).'?k='.$k)->assertOk()->json();
        $this->assertCount(1, $r['emos']);
        $this->assertSame(30, $r['emos'][0]['t']);
        $this->assertSame([[35, 'Боря Т.']], $r['emos'][0]['sup']);
        $this->assertCount(1, $r['polls']);
        $this->assertSame(95, $r['polls'][0]['t']);
        $this->assertSame([1, 1], [$r['polls'][0]['yes'], $r['polls'][0]['no']]);
        $this->assertNull($r['polls'][0]['my']); // в записи — только итог
    }

    public function test_break_quiet_online_and_stats(): void
    {
        $a = $this->student('Аня');
        $this->as($this->admin, 'POST', 'live-chat.quiet', ['minutes' => 5])->assertOk();
        $this->as($this->admin, 'POST', 'live-chat.break', ['minutes' => 10])->assertOk();
        $this->as($a, 'POST', 'live-chat.quiet', ['minutes' => 5])->assertForbidden();

        $this->as($a, 'POST', 'live-chat.send', ['text' => 'привет'])->assertStatus(422)->assertJsonPath('error', 'quiet');
        $q = $this->as($a, 'POST', 'live-chat.send', ['text' => 'А это будет на ЕГЭ?', 'question' => true])->assertOk()->json('msg');
        $t = $this->as($this->admin, 'POST', 'live-chat.send', ['text' => 'Тишина, работаем'])->assertOk()->json('msg');
        // в тишине ученик отвечает в ветке вопроса, но не под обычным сообщением
        $b = $this->student('Боря');
        $this->as($b, 'POST', 'live-chat.send', ['text' => 'Будет, 100%', 'thread' => $q['id']])->assertOk();
        $this->as($b, 'POST', 'live-chat.send', ['text' => 'ок', 'thread' => $t['id']])->assertStatus(422)->assertJsonPath('error', 'quiet');

        $room = $this->feed($a, 0, true)['room'];
        $this->assertNotNull($room['quietUntil']);
        $this->assertNotNull($room['breakUntil']);
        $this->assertSame(1, $this->feed($this->admin)['online']);
        $this->assertArrayNotHasKey('online', $this->feed($a));

        $this->as($this->admin, 'POST', 'live-chat.quiet', ['minutes' => 0])->assertOk();
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'привет'])->assertOk();

        $k = fn ($u) => app(LiveChatService::class)->feedToken($u, $this->lesson);
        $this->getJson(route('live-chat.stats', $this->lesson).'?k='.$k($a))->assertForbidden();
        $stats = $this->getJson(route('live-chat.stats', $this->lesson).'?k='.$k($this->admin))->assertOk()->json();
        $this->assertSame(1, $stats['questions']);
        $this->assertSame(['name' => 'Аня Т.', 'c' => 2], $stats['top'][0]); // дальше — Боря с ответом в ветке
    }

    public function test_student_report_shows_chat_activity(): void
    {
        $a = $this->student('Аня', 120);
        $this->as($a, 'POST', 'live-chat.send', ['text' => 'А почему 4?', 'question' => true])->assertOk();
        $this->as($a, 'POST', 'live-chat.emotion', ['code' => 'brain'])->assertOk();
        $this->as($this->admin, 'POST', 'live-chat.poll.start')->assertOk();
        $this->as($a, 'POST', 'live-chat.vote', ['choice' => false])->assertOk();

        $this->actingAs($this->admin)->get(route('admin.user.show', $a))->assertOk()
            ->assertSee('чат: 1 сообщ., 1 вопр., 1 эмоц.')
            ->assertSee('«пон / не пон»: 0 / 1', false);
    }

    public function test_emoji_in_name_from_level_four(): void
    {
        $low = $this->student('Аня', 120);
        $high = $this->student('Боря', 400);
        $this->as($low, 'POST', 'live-chat.name', ['name' => 'Аня 🦈'])->assertOk()->assertJsonPath('name', 'Аня');
        $this->as($high, 'POST', 'live-chat.name', ['name' => 'Боря 🦈'])->assertOk()->assertJsonPath('name', 'Боря 🦈');
    }

    public function test_guest_link_page_writes_as_guest_and_can_be_muted(): void
    {
        $this->actingAs($this->admin)->post(route('admin.lessons.guest-link', $this->lesson))->assertRedirect();
        $token = LessonChat::where('lesson_id', $this->lesson->id)->value('guest_token');
        $this->assertNotNull($token);

        auth()->logout();
        $this->get('/live/'.$token)->assertOk()->assertSee('data-live-chat', false)->assertSee('Гость');
        $this->get('/live/wrongtoken123456789')->assertNotFound();

        $this->postJson('/live/'.$token.'/name', ['name' => 'Мама Ани 🌸'])->assertOk()->assertJsonPath('name', 'Мама Ани');
        $msg = $this->postJson('/live/'.$token.'/messages', ['text' => 'Здравствуйте, я на пробном'])->assertOk()->json('msg');
        $this->assertSame('Гость', $msg['b']);
        $this->assertGreaterThanOrEqual(LiveChatService::GUEST_BASE, $msg['uid']);
        $this->assertDatabaseMissing('users', ['first_name' => 'Мама Ани']);

        $seen = collect($this->feed($this->admin)['msgs'])->firstWhere('id', $msg['id']);
        $this->assertSame('Гость по ссылке, не зарегистрирован', $seen['real']);

        $this->as($this->admin, 'POST', 'live-chat.mute', ['duration' => 'lesson'], [$msg['uid']])->assertOk();
        auth()->logout();
        $this->postJson('/live/'.$token.'/messages', ['text' => 'ещё'])->assertStatus(422)->assertJsonPath('error', 'muted');
    }
}
