<?php

namespace Tests\Feature\Student;

use App\Models\Statement;
use App\Models\StatementSession;
use App\Models\User;
use App\Service\Statements\StatementImporter;
use App\Service\Trainers\HistoryStatementsTrainerCard;
use App\Service\Trainers\StatementsTrainerCard;
use App\Service\Trainers\Trainer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * «Верные суждения» по истории — вторая станция того же тренажёра: своя база
 * (заливка не трогает обществознание), свои периоды, доступ курса истории,
 * раунды и корм отдельно от станции обществознания.
 */
class HistoryStatementTrainerTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-08 12:00:00');

        $social = [];
        for ($i = 1; $i <= 20; $i++) {
            $social[] = ['id' => "law-{$i}", 'block' => 'law', 'text' => "Право {$i}.", 'is_true' => $i % 2 === 0,
                'explanation' => 'Пояснение.', 'status' => 'active'];
        }
        app(StatementImporter::class)->apply(['statements' => $social]);

        $history = [];
        foreach (['1', '4'] as $era) {
            for ($i = 1; $i <= 20; $i++) {
                $history[] = ['id' => "h-{$era}-{$i}", 'block' => $era, 'text' => "История {$era} {$i}.", 'is_true' => $i % 2 === 0,
                    'explanation' => 'Пояснение.', 'correction' => $i % 2 === 0 ? null : 'Как верно.', 'status' => 'active'];
            }
        }
        app(StatementImporter::class)->apply(['statements' => $history], 'history');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function historian(): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER, 'fish_corm_balance' => 0]);
        DB::table('hist_trainer_users')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    /** @test */
    public function importing_history_leaves_social_studies_alone()
    {
        $this->assertSame(20, Statement::active()->ofSubject('social')->count());
        $this->assertSame(40, Statement::active()->ofSubject('history')->count());

        // Повторная заливка истории без части суждений скрывает только их.
        $rows = [['id' => 'h-1-1', 'block' => '1', 'text' => 'Одно.', 'is_true' => true, 'explanation' => 'П.', 'status' => 'active']];
        app(StatementImporter::class)->apply(['statements' => $rows], 'history');
        $this->assertSame(1, Statement::active()->ofSubject('history')->count());
        $this->assertSame(20, Statement::active()->ofSubject('social')->count());

        // id чужого предмета не переносится молча.
        $this->assertSame(['law-1'], StatementImporter::foreignKeys(['statements' => [['id' => 'law-1']]], 'history'));
        $this->assertNotEmpty(StatementImporter::validate(['statements' => [['id' => 'x', 'block' => 'law', 'text' => 'x', 'is_true' => true, 'explanation' => 'x', 'status' => 'active']]], 'history'));
    }

    /** @test */
    public function access_follows_the_history_course()
    {
        $this->actingAs(User::factory()->create(['role' => User::ROLE_READER]))
            ->get(route('student.history-statements.index'))->assertForbidden();

        // Ученик истории без обществознания: история открыта, общество — нет.
        $user = $this->historian();
        $this->actingAs($user)->get(route('student.history-statements.index'))
            ->assertOk()
            ->assertSee('Какие периоды качаем?')
            ->assertSee('Империя XVIII в.')
            ->assertSee('Все периоды')
            ->assertDontSee('Право');
        $this->actingAs($user)->get(route('student.statements.index'))->assertForbidden();
    }

    /** @test */
    public function a_history_round_runs_on_its_own_station()
    {
        $user = $this->historian();
        $this->actingAs($user)->post(route('student.history-statements.start'), ['blocks' => ['4']])
            ->assertRedirect();
        $session = StatementSession::where('user_id', $user->id)->latest('id')->firstOrFail();

        $this->assertSame('history', $session->subject);
        $this->assertSame(['4'], array_values(array_unique(Statement::whereIn('id', array_column($session->items, 'id'))->pluck('block')->all())));

        // Раунд истории не открывается по адресу обществознания.
        $this->actingAs($user)->get(route('student.statements.session', $session))->assertForbidden();
        $this->actingAs($user)->get(route('student.history-statements.session', $session))->assertOk();

        $last = null;
        foreach ($session->items as $position => $item) {
            $isTrue = Statement::find($item['id'])->is_true;
            $last = $this->actingAs($user)
                ->postJson(route('student.history-statements.session.answer', $session), ['position' => $position, 'answer' => $isTrue ? 'true' : 'false'])
                ->assertOk()
                ->json();
        }

        $this->assertTrue($last['finished']);
        $this->assertSame(3, $last['summary']['corm']);
        $this->assertSame('Империя XVIII в.', $last['summary']['blocks'][0]['title']);
        $this->assertSame(Trainer::DONE, app(HistoryStatementsTrainerCard::class)->statusFor($user)['situation']);
        $this->assertSame(1, count(app(HistoryStatementsTrainerCard::class)->planSessions($user, 5)));
        $this->assertSame([], app(StatementsTrainerCard::class)->planSessions($user, 5));
    }

    /** @test */
    public function a_culture_statement_shows_its_picture_with_the_explanation()
    {
        Storage::fake('public');
        $image = 'docs/culture/images/'.collect(glob(base_path('docs/culture/images/*.webp')))->map(fn ($f) => basename($f))->first();
        if ($image === 'docs/culture/images/') {
            $this->markTestSkipped('Нет картинок базы культуры');
        }

        $this->assertNotEmpty(StatementImporter::validate(['statements' => [['id' => 'c', 'block' => '1', 'text' => 'x', 'is_true' => true,
            'explanation' => 'x', 'status' => 'active', 'image' => 'docs/culture/images/nope.webp']]], 'history'));

        $rows = [['id' => 'h-pic', 'block' => '7', 'text' => 'Зимний дворец построил Растрелли.', 'is_true' => true,
            'explanation' => 'Пояснение.', 'status' => 'active', 'image' => $image]];
        app(StatementImporter::class)->apply(['statements' => $rows], 'history');
        $statement = Statement::where('key', 'h-pic')->firstOrFail();
        $this->assertSame('statements/'.basename($image), $statement->image_path);
        Storage::disk('public')->assertExists($statement->image_path);

        $user = $this->historian();
        $this->actingAs($user)->post(route('student.history-statements.start'), ['blocks' => ['7']]);
        $session = StatementSession::where('user_id', $user->id)->latest('id')->firstOrFail();
        $res = $this->actingAs($user)
            ->postJson(route('student.history-statements.session.answer', $session), ['position' => 0, 'answer' => 'false'])
            ->assertOk()->json();

        $this->assertStringEndsWith('statements/'.basename($image), $res['result']['image']);
        $this->assertStringEndsWith('statements/'.basename($image), $res['summary']['mistakes'][0]['image']);
    }

    /** @test */
    public function hard_statements_come_after_the_base_of_the_period()
    {
        $rows = [];
        foreach (['base', 'base', 'hard', 'hard', 'hard'] as $i => $level) {
            $rows[] = ['id' => "h-6-{$i}", 'block' => '6', 'text' => "Начало века {$i}.", 'is_true' => $i % 2 === 0,
                'explanation' => 'П.', 'correction' => $i % 2 === 0 ? null : 'Как верно.', 'status' => 'active', 'level' => $level];
        }
        app(StatementImporter::class)->apply(['statements' => $rows], 'history');
        $this->assertNotEmpty(StatementImporter::validate(['statements' => [['level' => 'x'] + $rows[0]]], 'history'));

        $user = $this->historian();
        $trainer = app(\App\Service\Statements\StatementTrainer::class)->forSubject('history');
        $this->actingAs($user)->get(route('student.history-statements.index'))->assertSee('Сложные — после базы: 0/2');

        $play = function (bool $right) use ($user) {
            $this->actingAs($user)->post(route('student.history-statements.start'), ['blocks' => ['6']]);
            $session = StatementSession::where('user_id', $user->id)->latest('id')->firstOrFail();
            $last = null;
            foreach ($session->items as $position => $item) {
                $isTrue = Statement::find($item['id'])->is_true;
                $last = $this->actingAs($user)->postJson(route('student.history-statements.session.answer', $session),
                    ['position' => $position, 'answer' => ($isTrue xor ! $right) ? 'true' : 'false'])->json();
            }

            return [$session->refresh(), $last];
        };

        // Первый раунд — только база; ошибка в половине — сложные закрыты.
        [$session] = $play(false);
        $this->assertSame(['base'], Statement::whereIn('id', array_column($session->items, 'id'))->pluck('level')->unique()->values()->all());
        $this->assertFalse($trainer->levels($user)['6']['open']);
        $this->actingAs($user)->get(route('student.history-statements.index'))->assertSee('сейчас 0%');

        // Повтор на следующий день исправил ошибки — сложные открылись, итог говорит об этом.
        Carbon::setTestNow('2026-12-09 12:00:00');
        [, $last] = $play(true);
        $this->assertTrue($trainer->levels($user)['6']['open']);
        $this->assertSame(['Начало XX века'], $last['summary']['unlocked']);

        [$session] = $play(true);
        $this->assertContains('hard', Statement::whereIn('id', array_column($session->items, 'id'))->pluck('level')->all());
    }

    /** @test */
    public function an_unknown_period_is_rejected()
    {
        $this->actingAs($this->historian())
            ->post(route('student.history-statements.start'), ['blocks' => ['law']])
            ->assertSessionHasErrors('blocks.0');
    }
}
