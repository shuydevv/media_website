<?php

namespace Tests\Feature\LiveChat;

use App\Models\ChatBotRun;
use App\Models\ChatMessage;
use App\Models\ChatPollVote;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\Term;
use App\Models\User;
use App\Service\EnrollmentService;
use App\Service\LiveChat\Bots\ChatBots;
use App\Service\LiveChat\LiveChatRoom;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Бот чата «Кибер Булат» (App\Service\LiveChat\Bots). */
class ChatBotTest extends TestCase
{
    private Lesson $lesson;

    private Course $course;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        // Без ключа OpenAI бот отвечает правилами; тест с ИИ ставит ключ и подделывает HTTP.
        config(['live_chat.enabled' => true, 'live_chat.bots.topic_questions' => true, 'openai.key' => null]);
        mt_srand(11);
        $this->course = Course::create(['title' => 'Курс', 'description' => 'Тест', 'price_cents' => 100000]);
        $session = CourseSession::create([
            'course_id' => $this->course->id, 'date' => now()->subMinutes(5)->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'), 'end_time' => now()->addMinutes(85)->format('H:i:s'),
            'duration_minutes' => 90, 'status' => 'active',
        ]);
        $this->lesson = Lesson::create(['course_session_id' => $session->id, 'title' => 'Безработица', 'meet_link' => 'live0abc123']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'chat_name' => 'Александр Полтавский']);
    }

    private function student(string $first): User
    {
        $u = User::factory()->create(['role' => User::ROLE_READER, 'first_name' => $first, 'last_name' => 'Тестов']);
        app(EnrollmentService::class)->enrollUser($u, $this->course, ['source' => 'manual']);

        return $u;
    }

    private function say(User $u, string $text): void
    {
        app(LiveChatService::class)->post($this->lesson, $u, $text, null, false);
    }

    /** Ходы бота в течение $sec секунд (ход — раз в 2 с, как опрос ленты). */
    private function live(int $sec): void
    {
        for ($i = 0; $i < $sec; $i += 2) {
            $this->travel(2)->seconds();
            app(ChatBots::class)->tick($this->lesson);
        }
    }

    private function botSaid()
    {
        return ChatMessage::where('lesson_id', $this->lesson->id)->where('author_badge', 'Бот')->orderBy('id')->pluck('body');
    }

    private function start(string $tempo = 'real'): void
    {
        $this->actingAs($this->admin)->postJson(route('live-chat.bots', $this->lesson), ['persona' => 'bulat', 'action' => 'start', 'tempo' => $tempo])->assertOk();
    }

    public function test_only_admin_starts_and_admin_feed_shows_status(): void
    {
        $s = $this->student('Аня');
        $this->actingAs($s)->postJson(route('live-chat.bots', $this->lesson), ['persona' => 'bulat', 'action' => 'start'])->assertForbidden();
        $this->start('lively');
        $k = app(LiveChatService::class)->feedToken($this->admin, $this->lesson);
        $bots = $this->getJson(route('live-chat.feed', $this->lesson).'?k='.$k)->assertOk()->json('bots');
        $this->assertSame([['key' => 'bulat', 'name' => 'Кибер Булат', 'running' => true, 'tempo' => 'lively']], $bots);
        $this->actingAs($this->admin)->postJson(route('live-chat.bots', $this->lesson), ['persona' => 'bulat', 'action' => 'tempo', 'tempo' => 'nope'])
            ->assertStatus(422);
    }

    public function test_greets_not_first_with_bot_badge(): void
    {
        $this->start();
        $this->live(60);
        $this->assertCount(0, $this->botSaid(), 'в пустом чате не здоровается первым');

        $this->say($this->student('Аня'), 'Всем привет');
        $this->live(90);
        $said = $this->botSaid();
        $this->assertNotEmpty($said);
        $this->assertStringStartsWith('Всем привет', $said[0]);
        $msg = ChatMessage::where('author_badge', 'Бот')->first();
        $this->assertSame('Кибер Булат', $msg->author_name);
        $this->assertGreaterThanOrEqual(LiveChatService::GUEST_BASE, $msg->user_id);
    }

    public function test_answers_after_others_and_never_votes(): void
    {
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->say($a, 'Всем привет');
        $this->start();
        $this->live(120); // поздоровался
        app(LiveChatRoom::class)->startPoll($this->lesson, $this->admin);
        $before = $this->botSaid()->count();

        $this->say($a, '245');
        $this->say($b, '254');
        $this->live(60);
        $new = $this->botSaid()->slice($before)->values();
        $this->assertNotEmpty($new, 'ответил на задание');
        $this->assertMatchesRegularExpression('/^\d{2,3}\.?$/', $new[0]);
        $this->assertSame(0, ChatPollVote::where('user_id', '>=', LiveChatService::GUEST_BASE)->count(), 'в опросах не голосует');
    }

    public function test_says_goodbye_when_others_do_then_stays_silent(): void
    {
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->say($a, 'Всем привет');
        $this->start();
        $this->live(120);
        $before = $this->botSaid()->count();

        $this->say($a, 'До свидания, спасибо за урок');
        $this->live(10);
        $this->assertSame($before, $this->botSaid()->count(), 'один попрощался — рано');
        $this->say($b, 'Хорошего вечера!');
        $this->live(80);
        $bye = $this->botSaid()->slice($before)->implode(' ');
        $this->assertMatchesRegularExpression('/свидания|пока/iu', $bye);

        $count = $this->botSaid()->count();
        $this->say($a, '+');
        $this->say($b, '+');
        $this->live(60);
        $this->assertSame($count, $this->botSaid()->count(), 'после прощания молчит');
    }

    public function test_asks_on_topic_question_from_term_base(): void
    {
        $term = Term::create(['slug' => 'bezrabotica', 'source_id' => 1, 'title' => 'Безработица', 'code' => '2.1', 'section' => 2, 'priority' => 1, 'sort_order' => 1, 'is_active' => true]);
        $term->features()->create(['key' => 'b_f1', 'position' => 1, 'text' => 'часть экономически активного населения не имеет работы', 'is_active' => true]);
        $this->say($this->student('Аня'), 'Всем привет');
        $this->start();
        $run = ChatBotRun::first();
        $this->live(4);
        $run->refresh();
        $this->assertContains('t:'.$term->id, $run->state['topic']);

        $this->live(60 * 8);
        $this->assertTrue($this->botSaid()->contains(fn ($b) => mb_stripos($b, 'безработ') !== false || mb_stripos($b, 'безраб') !== false),
            'спросил про термин урока: '.$this->botSaid()->implode(' | '));
    }

    public function test_stop_and_excluded_from_stats(): void
    {
        $a = $this->student('Аня');
        $this->say($a, 'Всем привет');
        $this->start();
        $this->live(120);
        $this->assertNotEmpty($this->botSaid());
        $stats = app(LiveChatRoom::class)->stats($this->lesson);
        $this->assertSame(1, $stats['messages']);
        $this->assertSame(1, $stats['people']);

        $this->actingAs($this->admin)->postJson(route('live-chat.bots', $this->lesson), ['persona' => 'bulat', 'action' => 'stop'])->assertOk();
        $count = $this->botSaid()->count();
        $this->say($a, 'Как у вас дела?');
        $this->live(60);
        $this->assertSame($count, $this->botSaid()->count());
    }

    public function test_answers_when_addressed_even_while_busy(): void
    {
        $a = $this->student('Аня');
        $this->say($a, 'Всем привет');
        $this->start('real');
        $this->live(4);
        // Пока бот «печатает» приветствие — к нему обращаются; раньше это терялось.
        $this->say($a, 'Булат, ты бот?');
        $this->live(80);
        $this->assertTrue($this->botSaid()->contains(fn ($b) => mb_stripos($b, 'бот') !== false),
            'ответил по смыслу: '.$this->botSaid()->implode(' | '));
    }

    public function test_replies_in_thread_under_his_message(): void
    {
        $a = $this->student('Аня');
        $this->say($a, 'Всем привет');
        $this->start('quiet');
        $this->live(90);
        $mine = ChatMessage::where('author_badge', 'Бот')->orderBy('id')->firstOrFail();
        app(LiveChatService::class)->post($this->lesson, $a, 'а у тебя как дела?', null, false, $mine->id);
        $this->live(40);
        $reply = ChatMessage::where('author_badge', 'Бот')->where('thread_id', $mine->id)->first();
        $this->assertNotNull($reply, 'ответил в ветке');
        $this->assertMatchesRegularExpression('/хорош|четк|отлич/iu', $reply->body);
    }

    public function test_kids_teach_bot_and_admin_makes_it_forget(): void
    {
        config(['openai.key' => 'test', 'openai.use_mock' => false, 'openai.enabled' => true]);
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            $sent[] = $req->data();
            $last = strstr(end($sent)['input'][1]['content'], 'сейчас написал');
            $text = match (true) {
                str_contains($last, 'спс') => "Пон. Спасибо, Аня.\nЗАМЕНА: спасибо => спс (спасибо)\nЗАПОМНИТЬ: иногда присылай точку отдельно",
                str_contains($last, 'ты из') => "Я из интернета.\nЗАПОМНИТЬ: ты из Альметьевска, сука",
                str_contains($last, 'точки') => "Ладно.\nЗАПОМНИТЬ: #".\App\Models\ChatBotLearning::where('kind', 'rule')->value('id'),
                default => '-',
            };

            return Http::response(['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]]]);
        });
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->say($a, 'Всем привет');
        $this->start('quiet');
        $this->live(90);
        $before = $this->botSaid()->count();

        $this->say($a, 'Булат, вместо спасибо пиши спс (спасибо)');
        $this->live(20);
        // Служебные строки не видны, замена — уже в этой реплике.
        $said = $this->botSaid()->slice($before)->implode(' | ');
        $this->assertStringContainsString('Спс (спасибо), Аня', $said);
        $this->assertStringNotContainsString('ЗАМЕНА', $said);
        $this->assertSame(2, \App\Models\ChatBotLearning::count());

        // Мат не запоминает, даже если ИИ ошибся.
        $this->live(20);
        $this->say($b, 'Булат, запомни: ты из Альметьевска');
        $this->live(20);
        $this->assertSame(2, \App\Models\ChatBotLearning::count());

        // Другой ученик подтвердил — правило крепче; в промпте — список выученного.
        $this->live(20);
        $this->say($b, 'Булат, точки отдельно присылай');
        $this->live(20);
        $rule = \App\Models\ChatBotLearning::where('kind', 'rule')->first();
        $this->assertSame(2, (int) $rule->strength);
        $this->assertStringContainsString('вместо «спасибо» пиши «спс (спасибо)» — научил(а) Аня', end($sent)['input'][1]['content']);

        // Замена работает и в ответах правилами (без ИИ).
        $this->assertSame('Спс (спасибо).', app(\App\Service\LiveChat\Bots\BotMemory::class)->rewrite('bulat', 'Спасибо.'));

        // Админ: список и «забыть».
        $list = $this->actingAs($this->admin)->getJson(route('live-chat.bots.learned', $this->lesson->id).'?persona=bulat')->assertOk()->json('items');
        $this->assertCount(2, $list);
        $this->actingAs($a)->getJson(route('live-chat.bots.learned', $this->lesson->id).'?persona=bulat')->assertForbidden();
        $this->actingAs($this->admin)->postJson(route('live-chat.bots', $this->lesson->id), ['persona' => 'bulat', 'action' => 'forget', 'id' => $list[0]['id']])->assertOk();
        \App\Service\LiveChat\Bots\BotMemory::forgetMemo();
        $this->assertCount(1, app(\App\Service\LiveChat\Bots\BotMemory::class)->active('bulat'));
    }

    public function test_bot_memory_limits_and_fading(): void
    {
        config(['live_chat.bots.learning.max' => 3, 'live_chat.bots.learning.per_student' => 2]);
        $memory = app(\App\Service\LiveChat\Bots\BotMemory::class);
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $msg = fn (User $u) => ChatMessage::create(['lesson_id' => $this->lesson->id, 'user_id' => $u->id, 'author_name' => $u->name, 'body' => 'x']);
        $memory->apply('bulat', [['ЗАПОМНИТЬ', 'правило один'], ['ЗАПОМНИТЬ', 'правило два'], ['ЗАПОМНИТЬ', 'правило три']], $msg($a));
        $this->assertCount(2, $memory->active('bulat'), 'от одного ученика за урок — не больше per_student');
        $memory->apply('bulat', [['ЗАПОМНИТЬ', 'правило три'], ['ЗАПОМНИТЬ', 'правило четыре']], $msg($b));
        $this->assertCount(3, $memory->active('bulat'), 'сверх max — самое слабое забыто');
        // Не подтверждали 3 недели — выцвело.
        \App\Models\ChatBotLearning::query()->update(['reinforced_at' => now()->subDays(30)]);
        \App\Service\LiveChat\Bots\BotMemory::forgetMemo();
        $this->assertCount(0, $memory->active('bulat'));
    }

    public function test_ai_reply_with_context_and_silence_on_dash(): void
    {
        config(['openai.key' => 'test', 'openai.use_mock' => false, 'openai.enabled' => true]);
        $sent = [];
        Http::fake(function ($req) use (&$sent) {
            $sent[] = $req->data();
            $last = strstr(end($sent)['input'][1]['content'], 'сейчас написал'); // само обращение, не история
            $text = str_contains($last, 'безработица это когда') ? 'Кибер Булат: Вроде как да, работы нет.
Наверное.' : '-';

            return Http::response(['output' => [['type' => 'message', 'content' => [['type' => 'output_text', 'text' => $text]]]]]);
        });
        $a = $this->student('Аня');
        $this->say($a, 'Всем привет');
        $this->start('quiet');
        $this->live(90);
        $before = $this->botSaid()->count();

        $this->say($a, 'Булат, безработица это когда работы нет?');
        $this->live(20);
        // ИИ увидел обращение и тему урока; ответ почищен от имени, две реплики.
        $this->assertNotEmpty($sent);
        $this->assertStringContainsString('Урок: «Безработица»', $sent[0]['input'][1]['content']);
        $this->assertSame('gpt-5.4-mini', $sent[0]['model']);
        $this->assertSame('chatbot-bulat', $sent[0]['prompt_cache_key']);
        $this->assertSame(350, $sent[0]['max_output_tokens']);
        $new = $this->botSaid()->slice($before)->values();
        $this->assertSame(['Вроде как да, работы нет.', 'Наверное.'], $new->all());

        // «Спасибо» — правилами, без запроса к ИИ.
        $calls = count($sent);
        $this->travel(30)->seconds();
        $this->say($a, 'Булат, спасибо');
        $this->live(20);
        $this->assertCount($calls, $sent);
        $this->assertTrue($this->botSaid()->contains(fn ($b) => in_array($b, ['На здоровье.', 'Не за что.'], true)));
        $this->travel(30)->seconds();

        // Ответ ИИ «-» — промолчать.
        $count = $this->botSaid()->count();
        $this->say($a, 'Булат, ладно');
        $this->live(20);
        $this->assertSame($count, $this->botSaid()->count(), $this->botSaid()->implode(' | '));
    }

    public function test_minus_wave_is_not_answered_with_plus(): void
    {
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->say($a, 'Всем привет');
        $this->start('real');
        $this->live(120);
        $before = $this->botSaid()->count();
        $this->say($a, '-');
        $this->say($b, '-');
        $this->live(30);
        $new = $this->botSaid()->slice($before)->values();
        $this->assertNotEmpty($new, 'подхватил волну');
        $this->assertDoesNotMatchRegularExpression('/^\+(?!-)/u', $new[0], 'на минусы — не плюс: '.$new[0]);
    }

    public function test_asks_why_his_answer_was_wrong(): void
    {
        $a = $this->student('Аня');
        $this->say($a, 'Всем привет');
        $this->start('real');
        $this->live(120);
        // Бот уже ответил на задания; преподаватель пишет верные ответы — другие.
        // Спрашивает не всегда (как живой) — из трёх заданий хоть раз спросит.
        $run = ChatBotRun::first();
        $state = $run->state;
        $now = now()->getPreciseTimestamp(3) / 1000;
        foreach (['d3' => '245', 'd4' => '1245', 'd5' => '12345'] as $key => $mine) {
            $state['ans'][$key] = ['t0' => 0, 'last' => $now + 200, 'by' => [1 => $mine], 'raw' => [], 'done' => true, 'wait' => 5, 'mine' => $mine];
        }
        $run->update(['state' => $state]);
        $before = $this->botSaid()->count();
        foreach (['136', '1346', '13456'] as $right) {
            $this->say($this->admin, $right);
            $this->live(80);
        }
        $new = $this->botSaid()->slice($before)->implode(' | ');
        $this->assertMatchesRegularExpression('/(245.*136|136.*245|1245.*1346|1346.*1245|12345.*13456|13456.*12345)/u', $new, 'спросил, почему не его ответ: '.$new);
    }

    public function test_supports_not_understood_and_praises_every_other_reward(): void
    {
        $a = $this->student('Аня');
        $b = $this->student('Боря');
        $this->say($a, 'Всем привет');
        $this->start('real');
        $this->live(120);

        $before = $this->botSaid()->count();
        $this->say($b, 'я не понял');
        $this->live(30);
        $this->assertMatchesRegularExpression('/не (очень|понял)/u', $this->botSaid()->slice($before)->implode(' | '));

        $praise = fn () => $this->botSaid()->filter(fn ($x) => preg_match('/красава|молодец|заслуженно/iu', $x))->count();
        foreach ([$a, $b] as $i => $u) {
            app(LiveChatService::class)->post($this->lesson, $u, 'Пугачев', null, false);
            $msg = ChatMessage::where('user_id', $u->id)->latest('id')->first();
            \App\Models\ChatReward::create(['lesson_id' => $this->lesson->id, 'message_id' => $msg->id, 'user_id' => $u->id, 'given_by' => $this->admin->id, 'giver_name' => 'А', 'corm' => 1]);
            $this->live(70);
            $this->assertSame($i, $praise(), 'похвала через раз');
        }
    }
}
