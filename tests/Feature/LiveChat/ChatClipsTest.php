<?php

namespace Tests\Feature\LiveChat;

use App\Jobs\LiveChat\CompressClip;
use App\Models\ChatClip;
use App\Models\ChatClipRound;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\LessonChat;
use App\Models\LessonLiveSegment;
use App\Models\User;
use App\Service\EnrollmentService;
use App\Service\LiveChat\Clips\ClipCompressor;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** «Тикток»: сбор корма, показ, возврат, паузы, запись, загрузка в админке. */
class ChatClipsTest extends TestCase
{
    private Lesson $lesson;

    private Course $course;

    private User $admin;

    private ChatClip $clip;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(15, 0));
        config(['live_chat.enabled' => true, 'live_chat.clips.goal' => 4, 'live_chat.clips.per_student' => 2]);
        $this->course = Course::create(['title' => 'Курс', 'description' => 'Тест', 'price_cents' => 100000]);
        $session = CourseSession::create([
            'course_id' => $this->course->id, 'date' => now()->toDateString(),
            'start_time' => '14:55:00', 'end_time' => '16:25:00', 'duration_minutes' => 90, 'status' => 'active',
        ]);
        $this->lesson = Lesson::create(['course_session_id' => $session->id, 'title' => 'Урок', 'meet_link' => 'live0abc123']);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'chat_name' => 'Преподаватель']);
        $this->clip = ChatClip::create(['title' => 'Мойка ковров', 'category' => 'Ковры', 'status' => 'ready', 'file_path' => 'chat-clips/a.mp4', 'poster_path' => 'chat-clips/a.webp']);
    }

    private function student(string $first, int $corm): User
    {
        $u = User::factory()->create(['role' => User::ROLE_READER, 'first_name' => $first, 'last_name' => 'Тестов', 'fish_corm_balance' => $corm]);
        app(EnrollmentService::class)->enrollUser($u, $this->course, ['source' => 'manual']);

        return $u;
    }

    private function feed(User $u, int $v = 0): array
    {
        return $this->getJson(route('live-chat.feed', $this->lesson).'?k='.app(LiveChatService::class)->feedToken($u, $this->lesson).'&v='.$v)->assertOk()->json();
    }

    private function callAs(User $u, string $method, string $route, array $data = [], ?int $round = null)
    {
        return $this->actingAs($u)->json($method, route($route, array_filter([$this->lesson->id, $round])), $data);
    }

    private function propose(User $u)
    {
        return $this->callAs($u, 'POST', 'live-chat.clips', ['cat' => 'Ковры']);
    }

    private function support(User $u)
    {
        return $this->callAs($u, 'POST', 'live-chat.clips.support', [], ChatClipRound::max('id'));
    }

    private function corm(User $u): int
    {
        return (int) $u->fresh()->fish_corm_balance;
    }

    public function test_collecting_starts_the_clip_for_everyone(): void
    {
        $a = $this->student('Аня', 5);
        $b = $this->student('Боря', 5);
        $poor = $this->student('Вика', 0);

        $this->propose($poor)->assertStatus(422)->assertJsonPath('error', 'corm');
        $this->assertSame(0, ChatClipRound::count());
        $this->assertSame(5, $this->corm($a));

        $this->propose($a)->assertOk();
        $feed = $this->feed($b);
        $this->assertSame('clip', $feed['msgs'][0]['card']['type']);
        $this->assertSame(1, $feed['msgs'][0]['card']['c']);
        $this->assertSame(5, $feed['me']['corm']);
        $this->assertSame('collecting', $feed['clips']['round']['s']);

        $this->propose($b)->assertStatus(422)->assertJsonPath('error', 'busy');
        $this->support($poor)->assertStatus(422)->assertJsonPath('error', 'corm');
        $this->support($b)->assertOk();
        $this->support($b)->assertOk();
        $this->support($b)->assertStatus(422)->assertJsonPath('error', 'limit');
        $this->assertSame(3, $this->corm($b));
        $this->support($a)->assertOk(); // 4 из 4

        $round = $this->feed($poor)['clips']['round'];
        $this->assertSame('shown', $round['s']);
        $this->assertSame(-5, $round['pos']);
        $this->support($a)->assertStatus(422)->assertJsonPath('error', 'gone');
        $this->assertSame(3, $this->corm($a));

        $this->travel(66)->seconds();
        $after = $this->feed($poor);
        $this->assertNull($after['clips']['round']);
        $this->assertSame('done', $after['msgs'][0]['card']['s']);
        $this->propose($a)->assertStatus(422)->assertJsonPath('error', 'cooldown');
        $this->travel(601)->seconds();
        $this->propose($a)->assertOk();
    }

    public function test_failed_collection_returns_corm_once(): void
    {
        $a = $this->student('Аня', 5);
        $b = $this->student('Боря', 5);
        $this->propose($a)->assertOk();
        $this->support($b)->assertOk();
        $v = $this->feed($a)['v'];
        $this->travel(181)->seconds();
        $this->support($b)->assertStatus(422);
        $feed = $this->feed($a, $v);
        $this->assertSame('failed', $feed['msgs'][0]['card']['s']);
        $this->feed($b);
        $this->artisan('live-chat:settle-clips')->assertOk();
        $this->assertSame([5, 5], [$this->corm($a), $this->corm($b)]);
    }

    public function test_scheduler_returns_corm_when_nobody_opens_the_chat(): void
    {
        $a = $this->student('Аня', 5);
        $this->propose($a)->assertOk();
        $this->travel(10)->hours();
        $this->artisan('live-chat:settle-clips')->assertOk();
        $this->assertSame(5, $this->corm($a));
    }

    public function test_admin_tops_up_stops_and_switches_off(): void
    {
        $a = $this->student('Аня', 5);
        $this->propose($a)->assertOk();
        $id = ChatClipRound::max('id');
        $this->callAs($a, 'POST', 'live-chat.clips.topup', [], $id)->assertForbidden();
        $this->callAs($a, 'DELETE', 'live-chat.clips.stop', [], $id)->assertForbidden();
        $this->callAs($this->admin, 'POST', 'live-chat.clips.topup', [], $id)->assertOk();
        $this->assertSame('shown', $this->feed($a)['clips']['round']['s']);
        $this->assertSame(4, $this->corm($a));

        // убрали в первые секунды — корм ученикам вернулся
        $this->travel(10)->seconds();
        $this->callAs($this->admin, 'DELETE', 'live-chat.clips.stop', [], $id)->assertOk();
        $this->assertSame(5, $this->corm($a));
        $this->assertSame(0, $this->corm($this->admin));

        $this->callAs($this->admin, 'POST', 'live-chat.clips.toggle', ['off' => true])->assertOk();
        $this->travel(700)->seconds();
        $this->propose($a)->assertStatus(422)->assertJsonPath('error', 'off');
        // админ включает и без сбора
        $this->propose($this->admin)->assertOk();
        $this->assertSame(0, $this->feed($a)['clips']['round']['goal']);
        // после 15 секунд показа возвращать нечего и поздно
        $this->travel(30)->seconds();
        $this->callAs($this->admin, 'DELETE', 'live-chat.clips.stop', [], ChatClipRound::max('id'))->assertOk();
        $this->assertSame(5, $this->corm($a));
    }

    public function test_quiet_pauses_collection_and_deleting_card_refunds(): void
    {
        $a = $this->student('Аня', 5);
        $b = $this->student('Боря', 5);
        $this->propose($a)->assertOk();
        $this->travel(100)->seconds();
        $this->callAs($this->admin, 'POST', 'live-chat.quiet', ['minutes' => 5])->assertOk();
        $this->assertTrue($this->feed($a)['clips']['round']['paused']);
        $this->support($b)->assertStatus(422)->assertJsonPath('error', 'paused');
        $this->travel(301)->seconds();
        $round = $this->feed($a)['clips']['round'];
        $this->assertFalse($round['paused']);
        $this->assertSame(80, $round['left']);
        $this->support($b)->assertOk();

        $mid = ChatClipRound::first()->message_id;
        $this->actingAs($this->admin)->deleteJson(route('live-chat.delete', [$this->lesson, $mid]))->assertOk();
        $this->assertSame('cancelled', ChatClipRound::first()->status);
        $this->assertSame([5, 5], [$this->corm($a), $this->corm($b)]);
    }

    public function test_available_during_break_but_not_during_quiet(): void
    {
        $a = $this->student('Аня', 5);
        $b = $this->student('Боря', 5);
        $this->callAs($this->admin, 'POST', 'live-chat.quiet', ['minutes' => 5])->assertOk();
        $this->propose($a)->assertStatus(422)->assertJsonPath('message', 'Недоступно во время тишины');
        $this->callAs($this->admin, 'POST', 'live-chat.quiet', ['minutes' => 0])->assertOk();

        $this->callAs($this->admin, 'POST', 'live-chat.break', ['minutes' => 5])->assertOk();
        $this->propose($a)->assertOk();
        $this->assertFalse($this->feed($a)['clips']['round']['paused']);
        $this->support($b)->assertOk();
        $this->assertSame(2, $this->feed($a)['clips']['round']['c']);
    }

    public function test_guest_and_outsider_cannot_pledge_and_replay_has_the_clip(): void
    {
        $a = $this->student('Аня', 5);
        $outsider = User::factory()->create(['role' => User::ROLE_READER, 'fish_corm_balance' => 9]);
        LessonLiveSegment::create(['lesson_id' => $this->lesson->id, 'started_at' => now()->subSeconds(100)]);
        $this->propose($a)->assertOk();
        $this->assertNotSame(200, $this->support($outsider)->status());
        $this->assertSame(9, $this->corm($outsider));
        $this->travel(20)->seconds();
        $this->callAs($this->admin, 'POST', 'live-chat.clips.topup', [], ChatClipRound::max('id'))->assertOk();
        $this->travel(2)->minutes();

        $k = app(LiveChatService::class)->feedToken($a, $this->lesson);
        $replay = $this->getJson(route('live-chat.replay', $this->lesson).'?k='.$k)->assertOk()->json();
        $r = $replay['clips'][0];
        $this->assertSame('Ковры', $replay['msgs'][0]['card']['cat']);
        $this->assertSame([100, 125, 185], [$r['t'], $r['tStart'], $r['tEnd']]);
        $this->assertSame([[100, 'Аня Т.', 1], [120, 'Преподаватель', 3]], $r['sup']);
        $this->assertSame($r['mid'], $replay['msgs'][0]['id']);
    }

    public function test_library_shows_only_ready_and_active(): void
    {
        ChatClip::create(['title' => 'Сжимается', 'category' => 'Машины']);
        ChatClip::create(['title' => 'Без категории', 'status' => 'ready']);
        ChatClip::create(['title' => 'Выключен', 'category' => 'Ковры', 'status' => 'ready', 'is_active' => false]);
        $this->callAs($this->student('Аня', 0), 'GET', 'live-chat.clips')->assertOk()->assertJsonCount(1, 'cats')
            ->assertJsonPath('cats.0.t', 'Ковры')->assertJsonPath('cats.0.n', 1)->assertJsonCount(1, 'cats.0.posters');
        $this->callAs($this->student('Боря', 3), 'POST', 'live-chat.clips', ['cat' => 'Машины'])->assertStatus(422)->assertJsonPath('error', 'clip');
    }

    public function test_random_clip_of_category_without_repeats_in_lesson(): void
    {
        $ids = [$this->clip->id];
        foreach (['a', 'b'] as $n) {
            $ids[] = ChatClip::create(['title' => $n, 'category' => 'Ковры', 'status' => 'ready', 'file_path' => $n])->id;
        }
        ChatClip::create(['title' => 'Чужой', 'category' => 'Машины', 'status' => 'ready', 'file_path' => 'c']);
        for ($i = 0; $i < 7; $i++) {
            $this->callAs($this->admin, 'POST', 'live-chat.clips', ['cat' => 'Ковры'])->assertOk();
            $this->travel(66)->seconds();
        }
        $got = ChatClipRound::orderBy('id')->pluck('clip_id')->all();
        $this->assertEqualsCanonicalizing($ids, array_slice($got, 0, 3)); // сначала все новые
        $this->assertEmpty(array_diff($got, $ids));
        for ($i = 1; $i < 7; $i++) {
            $this->assertNotSame($got[$i - 1], $got[$i]);
        }
    }

    public function test_import_adds_prepared_clips_once(): void
    {
        Storage::fake('public');
        $this->artisan('live-chat:import-clips')->assertSuccessful();
        $this->artisan('live-chat:import-clips')->assertSuccessful();
        $clips = ChatClip::where('id', '!=', $this->clip->id)->get();
        $this->assertCount(42, $clips);
        $this->assertCount(6, $clips->groupBy('category'));
        foreach ($clips as $c) {
            Storage::disk('public')->assertExists([$c->file_path, $c->poster_path]);
        }
    }

    public function test_admin_renames_category(): void
    {
        $this->actingAs($this->student('Аня', 0))->patch(route('admin.chat-clips.category'), ['from' => 'Ковры', 'to' => 'Чистка ковров']);
        $this->assertSame('Ковры', $this->clip->fresh()->category);
        $this->actingAs($this->admin)->patch(route('admin.chat-clips.category'), ['from' => 'Ковры', 'to' => 'Чистка ковров'])->assertRedirect();
        $this->assertSame('Чистка ковров', $this->clip->fresh()->category);
        $this->get(route('admin.chat-clips.index'))->assertOk()->assertSee('роликов: 1');
    }

    public function test_admin_uploads_in_chunks(): void
    {
        Storage::fake('local');
        Queue::fake();
        $send = fn (User $u, int $i, string $bytes) => $this->actingAs($u)->post(route('admin.chat-clips.upload'), [
            'upload' => str_repeat('ab12', 6), 'index' => $i, 'total' => 2, 'name' => 'Сабвей.mp4', 'category' => 'Игры',
            'chunk' => UploadedFile::fake()->createWithContent('chunk', $bytes),
        ], ['Accept' => 'application/json']);
        $this->assertNotSame(200, $send($this->student('Аня', 0), 0, 'x')->status());
        $send($this->admin, 0, 'first-')->assertOk();
        $send($this->admin, 1, 'second')->assertOk();
        $clip = ChatClip::where('title', 'Сабвей')->firstOrFail();
        $this->assertSame('first-second', Storage::disk('local')->get($clip->source_path));
        $this->assertSame('processing', $clip->status);
        Queue::assertPushed(CompressClip::class, 1);

        $this->get(route('admin.chat-clips.index'))->assertOk()->assertSee('Сабвей')->assertSee('Сжимается');
        LessonChat::firstOrCreate(['lesson_id' => $this->lesson->id]);
        ChatClipRound::create(['lesson_id' => $this->lesson->id, 'clip_id' => $clip->id, 'user_id' => 1, 'author_name' => 'А', 'goal' => 1, 'status' => 'failed']);
        $this->delete(route('admin.chat-clips.destroy', $clip))->assertRedirect();
        $this->assertNotNull($clip->fresh());
    }

    public function test_compressor_makes_small_silent_mp4_and_keeps_proportions(): void
    {
        $bin = ClipCompressor::ffmpeg();
        if (! $bin) {
            $this->markTestSkipped('нет ffmpeg');
        }
        Storage::fake('local');
        Storage::fake('public');
        Storage::disk('local')->makeDirectory('clip-uploads');
        (new Process([$bin, '-v', 'error', '-f', 'lavfi', '-i', 'testsrc=s=640x360:d=2', '-f', 'lavfi', '-i', 'sine=d=2', '-shortest', '-f', 'mp4', Storage::disk('local')->path('clip-uploads/a.part')]))->mustRun();
        $clip = ChatClip::create(['title' => 'Тест', 'source_path' => 'clip-uploads/a.part']);
        CompressClip::dispatchSync($clip->id);
        $clip->refresh();
        $this->assertSame('ready', $clip->status, (string) $clip->error);
        Storage::disk('public')->assertExists([$clip->file_path, $clip->poster_path]);
        $this->assertEqualsWithDelta(2.0, $clip->duration, 0.2);
        $p = new Process([$bin, '-i', Storage::disk('public')->path($clip->file_path)]);
        $p->run();
        $this->assertStringContainsString('640x360', $p->getErrorOutput());
        $this->assertEqualsWithDelta(16 / 9, $clip->toClient()['r'], 0.001);
        $this->assertStringNotContainsString('Audio:', $p->getErrorOutput());

        foreach (['1080x1920' => '360x640', '900x900' => '480x480', '720x576,setsar=64/45' => '640x360'] as $in => $want) {
            [$size, $sar] = array_pad(explode(',', $in), 2, 'null');
            (new Process([$bin, '-v', 'error', '-f', 'lavfi', '-i', "testsrc=s=$size:d=1,$sar", '-f', 'mp4', Storage::disk('local')->path('clip-uploads/s.part')]))->mustRun();
            $c = ChatClip::create(['title' => $in, 'source_path' => 'clip-uploads/s.part']);
            CompressClip::dispatchSync($c->id);
            $p = new Process([$bin, '-i', Storage::disk('public')->path((string) $c->fresh()->file_path)]);
            $p->run();
            $this->assertStringContainsString($want, $p->getErrorOutput());
        }

        Storage::disk('local')->put('clip-uploads/bad.part', 'not a video');
        $bad = ChatClip::create(['title' => 'Плохой', 'source_path' => 'clip-uploads/bad.part']);
        CompressClip::dispatchSync($bad->id);
        $this->assertSame('failed', $bad->fresh()->status);
    }
}
