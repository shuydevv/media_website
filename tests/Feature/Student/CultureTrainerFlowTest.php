<?php

namespace Tests\Feature\Student;

use App\Models\CultureItem;
use App\Models\CultureSession;
use App\Models\User;
use App\Models\UserCulture;
use App\Service\Culture\CultureImporter;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Тренажёр культуры на выборке из настоящей базы (два зала: XVIII век и
 * первая половина XIX, ~70 экспонатов, картинки не копируются): заливка,
 * экскурсия через HTTP, повторение со всеми видами заданий и соответствием,
 * ошибка, музей, доступ.
 */
class CultureTrainerFlowTest extends TestCase
{
    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        $full = json_decode(file_get_contents(base_path('docs/culture/culture_base.json')), true);
        $items = array_values(array_filter($full['items'], fn ($i) => in_array($i['period'], ['XVIII', 'XIX, 1-я пол.'], true)));
        $this->data = ['version' => 1, 'items' => array_slice($items, 0, 70)];
        $this->assertSame([], CultureImporter::validate($this->data));
        app(CultureImporter::class)->apply($this->data);
    }

    private function student(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER]);
        DB::table('hist_trainer_users')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /** Отвечает на текущий шаг верно — так, как это сделала бы страница. */
    private function answerRight(User $user, CultureSession $session): void
    {
        $current = $session->refresh()->state['current'];
        $item = CultureItem::find($current['item_id']);
        $this->actingAs($user);

        match ($current['type']) {
            'card' => $this->post(route('student.culture.session.card', $session)),
            'what', 'who', 'odd' => $this->post(route('student.culture.session.choose', $session), [
                'choice' => array_search($current['item_id'], $current['options'], true),
            ]),
            'style' => $this->post(route('student.culture.session.choose', $session), [
                'choice' => array_search($item->style_group, $current['options'], true),
            ]),
            'judge' => $this->post(route('student.culture.session.pick', $session), [
                'picked' => array_keys(array_filter($current['statements'], fn ($s) => $s['ok'])),
            ]),
            'peers' => $this->post(route('student.culture.session.pick', $session), [
                'picked' => array_keys(array_filter($current['options'], fn ($id) => in_array($id, $current['right'], true))),
            ]),
            'match' => $this->post(route('student.culture.session.match', $session), [
                'answer' => implode('', array_map(fn ($id) => array_search($id, $current['options'], true) + 1, $current['rows'])),
            ]),
        };

        $current = $session->refresh()->state['current'];
        if ($current && (($current['answer'] ?? null) !== null || ($current['result'] ?? null) !== null)) {
            $this->post(route('student.culture.session.next', $session));
        }
    }

    private function play(User $user, CultureSession $session, int $limit = 80): array
    {
        $types = [];
        $steps = 0;
        while (!$session->refresh()->finished_at && $steps++ < $limit) {
            // Каждый шаг страница рисует без ошибок.
            $this->actingAs($user)->get(route('student.culture.session', $session))->assertOk();
            $types[] = $session->refresh()->state['current']['type'] ?? null;
            $this->answerRight($user, $session);
        }

        return $types;
    }

    /** @test */
    public function reimport_changes_nothing()
    {
        $this->assertSame(70, CultureItem::count());
        $plan = app(CultureImporter::class)->plan($this->data);

        $this->assertSame([[], [], []], [$plan['added'], $plan['changed'], $plan['removed']]);
    }

    /** @test */
    public function an_excursion_opens_six_items_of_one_hall_and_feeds_the_fish()
    {
        $user = $this->student();
        $this->actingAs($user)->get(route('student.culture.index'))->assertOk()->assertSee('из разных залов');

        $this->post(route('student.culture.start', 'learn'), ['halls' => [4]])->assertRedirect();
        $session = CultureSession::where('user_id', $user->id)->firstOrFail();
        $this->assertSame(4, (int) $session->hall);

        $types = $this->play($user, $session);

        $this->assertSame(array_fill(0, 6, 'card'), array_slice($types, 0, 6));
        $this->assertCount(12, $types, 'шесть карточек и по заданию на экспонат');
        $this->assertNotNull($session->refresh()->finished_at);
        $this->assertSame(3, (int) $session->corm_awarded);
        $this->assertSame(6, UserCulture::where('user_id', $user->id)->where('step', 1)->count());
        $this->assertSame([4], CultureItem::whereIn('id', UserCulture::pluck('culture_item_id'))->distinct()->pluck('hall')->all());

        // Вторая экскурсия в тот же день не начинается.
        $this->post(route('student.culture.start', 'learn'))->assertRedirect(route('student.culture.index'));
        $this->assertSame(1, CultureSession::where('user_id', $user->id)->count());

        $this->get(route('student.culture.museum', ['hall' => 4]))->assertOk()->assertSee('Открыто 6 из 70');
        $opened = UserCulture::where('user_id', $user->id)->value('culture_item_id');
        $this->get(route('student.culture.show', $opened))->assertOk();
        $closed = CultureItem::whereNotIn('id', UserCulture::pluck('culture_item_id'))->value('id');
        $this->get(route('student.culture.show', $closed))->assertNotFound();
    }

    /** @test */
    public function by_default_the_muse_mixes_halls_and_the_student_can_pick_several()
    {
        // В базе теста два зала: XVIII век (4) и XIX век, 1-я половина (5).
        $user = $this->student();
        $this->actingAs($user)->post(route('student.culture.start', 'learn'))->assertRedirect();
        $session = CultureSession::where('user_id', $user->id)->firstOrFail();
        $halls = CultureItem::whereIn('id', $session->state['items'])->pluck('hall')->map(fn ($h) => (int) $h);
        $this->assertCount(6, $halls);
        $this->assertSame([4 => 3, 5 => 3], $halls->countBy()->sortKeys()->all(), 'поровну из разных залов');
        $this->assertNull($session->hall);
        $this->get(route('student.culture.session', $session))->assertOk()->assertSee('разные залы');

        // Отмеченные залы: только из них; чужой номер зала отбрасывается.
        $other = $this->student();
        $this->actingAs($other)->post(route('student.culture.start', 'learn'), ['halls' => [5, 99]])->assertRedirect();
        $picked = CultureSession::where('user_id', $other->id)->firstOrFail();
        $this->assertSame([5], CultureItem::whereIn('id', $picked->state['items'])->distinct()->pluck('hall')->map(fn ($h) => (int) $h)->all());
        $this->assertSame(5, (int) $picked->hall);
    }

    /** @test */
    public function a_mistake_returns_the_item_and_counts_against_the_first_attempt()
    {
        $user = $this->student();
        $this->actingAs($user)->post(route('student.culture.start', 'learn'), ['halls' => [4]]);
        $session = CultureSession::where('user_id', $user->id)->firstOrFail();
        $this->get(route('student.culture.session', $session))->assertOk();

        for ($i = 0; $i < 6; $i++) {
            $this->post(route('student.culture.session.card', $session));
        }
        $current = $session->refresh()->state['current'];
        $correct = $current['type'] === 'style'
            ? CultureItem::find($current['item_id'])->style_group
            : $current['item_id'];
        $wrong = collect($current['options'])->search(fn ($o) => $o !== $correct);
        $this->post(route('student.culture.session.choose', $session), ['choice' => $wrong]);
        $this->get(route('student.culture.session', $session))->assertOk()->assertSee('Далее');
        $this->post(route('student.culture.session.next', $session));

        $this->assertSame($current['item_id'], last($session->refresh()->state['queue'])['t']);
        $this->play($user, $session);

        $this->assertSame(5, (int) $session->refresh()->correct_first);
        $this->assertTrue(UserCulture::where('culture_item_id', $current['item_id'])->value('last_failed'));
    }

    /** @test */
    public function review_gives_one_task_per_item_and_ends_with_an_exam_style_matching()
    {
        $user = $this->student();
        $items = CultureItem::orderBy('sort_order')->limit(12)->get();
        foreach ($items as $item) {
            UserCulture::create([
                'user_id' => $user->id, 'culture_item_id' => $item->id, 'step' => 3,
                'due_on' => now()->toDateString(), 'learned_on' => now()->subDays(10)->toDateString(),
                'task_log' => [], 'reviews' => 2,
            ]);
        }

        $this->actingAs($user)->post(route('student.culture.start', 'review'))->assertRedirect();
        $session = CultureSession::where('user_id', $user->id)->firstOrFail();
        $types = $this->play($user, $session);

        $this->assertSame('match', last($types));
        $this->assertCount(13, $types);
        // Подряд одинаковые виды не идут, а со 3-го шага бывают и сложные.
        $tasks = array_slice($types, 0, 12);
        for ($i = 1; $i < 12; $i++) {
            $this->assertNotSame($tasks[$i - 1], $tasks[$i]);
        }
        $this->assertNotEmpty(array_intersect($tasks, ['judge', 'peers', 'odd']));

        $this->assertSame(12, UserCulture::where('user_id', $user->id)->where('step', 4)->count());
        $row = UserCulture::where('user_id', $user->id)->first();
        $this->assertSame(3, (int) $row->reviews);
        $this->assertCount(1, $row->task_log);
        $this->assertSame(3, (int) $session->refresh()->corm_awarded);
    }

    /** @test */
    public function only_history_students_get_in_and_only_into_their_own_sessions()
    {
        $stranger = User::factory()->create(['role' => User::ROLE_READER]);
        $this->actingAs($stranger)->get(route('student.culture.index'))->assertForbidden();

        $owner = $this->student();
        $this->actingAs($owner)->post(route('student.culture.start', 'learn'));
        $session = CultureSession::where('user_id', $owner->id)->firstOrFail();

        $other = $this->student();
        $this->actingAs($other)->get(route('student.culture.session', $session))->assertNotFound();
    }
}
