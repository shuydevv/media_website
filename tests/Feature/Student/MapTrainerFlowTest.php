<?php

namespace Tests\Feature\Student;

use App\Models\HistMap;
use App\Models\User;
use App\Models\UserMap;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Тренажёр карт: страницы, путь карты по этапам и дням, закрытый уровень,
 * одна новая карта в день, корм раз в день, провал повторения, доступ.
 * Карты — маленькие, заведены в тесте (база docs/maps без картинок не нужна).
 */
class MapTrainerFlowTest extends TestCase
{
    private function map(string $slug, int $epoch, int $level, string $topic): HistMap
    {
        return HistMap::create([
            'slug' => $slug, 'epoch' => $epoch, 'level' => $level, 'topic' => $topic, 'title' => $topic,
            'data' => [
                'points' => [['key' => '1', 'label' => 'Киев', 'spots' => [[10, 20, 4]]], ['key' => '2', 'label' => 'Новгород', 'spots' => []]],
                'keys' => [], 'remember' => ['971 — Доростол'], 'variants' => [],
                'tasks' => [['id' => 1, 'line' => 10, 'text' => 'Назовите город 1', 'answer' => 'киев', 'decision' => '', 'images' => []]],
            ],
            'sort_order' => HistMap::count(),
        ]);
    }

    private function student(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER]);
        DB::table('hist_trainer_users')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function finish(User $user, HistMap $map, int $stage, int $correct = 4, int $total = 4)
    {
        return $this->actingAs($user)->postJson(route('student.maps.finish', $map), [
            'stage' => $stage, 'correct' => $correct, 'total' => $total, 'seconds' => 60,
        ]);
    }

    /** @test */
    public function a_map_goes_through_five_stages_over_days()
    {
        $a = $this->map('a', 1, 1, 'Походы Святослава');
        $b = $this->map('b', 1, 2, 'Раздробленность');
        $user = $this->student();

        $this->actingAs($user)->get(route('student.maps.index'))->assertOk()->assertSee('Походы Святослава')->assertSee('Закрыта');
        $this->get(route('student.maps.show', $a))->assertOk()->assertSee('Начать знакомство');
        $this->get(route('student.maps.run', $a))->assertOk()->assertSee('MP_DATA', false);
        // Уровень 2 закрыт, пока карта уровня 1 не прошла этап 3.
        $this->get(route('student.maps.run', $b))->assertRedirect(route('student.maps.show', $b));
        $this->finish($user, $b, 2)->assertStatus(409);

        $r = $this->finish($user, $a, 2)->assertOk()->json();
        $this->assertSame(2, $r['stage']);
        $this->assertSame(2, $r['corm']);
        $this->assertSame(2, (int) $user->fresh()->fish_corm_balance);
        // Тот же этап сегодня ещё раз нельзя: следующий — завтра.
        $this->finish($user, $a, 3)->assertStatus(409);

        $this->travel(1)->days();
        $this->assertSame(3, $this->finish($user, $a, 3)->json('stage'));
        // Карта прошла этап 3 — уровень 2 открыт.
        $this->get(route('student.maps.show', $b))->assertOk()->assertSee('Начать знакомство');

        $this->travel(3)->days();
        $this->assertSame(4, $this->finish($user, $a, 4)->json('stage'));
        $this->travel(7)->days();
        $r = $this->finish($user, $a, 5)->json();
        $this->assertTrue($r['mastered']);

        $this->travel(14)->days();
        // Повторение провалено — назад к этапу «без подсказок».
        $r = $this->finish($user, $a, 6, 1, 4)->json();
        $this->assertFalse($r['passed']);
        $this->assertSame(2, $r['stage']);
        $this->assertSame(1, UserMap::first()->lapses);
    }

    /** @test */
    public function one_new_map_a_day_and_failed_stage_waits_a_day()
    {
        $a = $this->map('a', 1, 1, 'Походы Святослава');
        $c = $this->map('c', 1, 1, 'Путь из варяг в греки');
        $user = $this->student();

        $this->finish($user, $a, 2)->assertOk();
        $this->finish($user, $c, 2)->assertStatus(409);

        $this->travel(1)->days();
        $r = $this->finish($user, $a, 3, 1, 4)->json();
        $this->assertFalse($r['passed']);
        $this->assertSame(0, $r['corm']);
        $this->assertSame(2, $r['stage']);
        // Этап провален — карта ждёт завтра, новая сегодня открыта (просроченных нет).
        $this->finish($user, $c, 2)->assertOk();
    }

    /** @test */
    public function trainer_is_closed_without_history_access()
    {
        $user = User::factory()->create(['role' => User::ROLE_READER]);
        $this->actingAs($user)->get(route('student.maps.index'))->assertForbidden();
    }
}
