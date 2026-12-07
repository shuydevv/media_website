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
        config(['live_chat.enabled' => true, 'live_chat.bots.topic_questions' => true]);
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
}
