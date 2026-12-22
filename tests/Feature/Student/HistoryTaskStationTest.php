<?php

namespace Tests\Feature\Student;

use App\Models\Category;
use App\Models\Task;
use App\Models\TaskReview;
use App\Models\TaskRound;
use App\Models\User;
use App\Service\Bank\BankImporter;
use App\Service\Bank\TaskSubject;
use App\Service\Bank\WrittenPractice;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Станция «Задания» по истории: свой банк, доступ и номера; виды ответа,
 * которых нет у обществознания (слово, таблица, хронология), и баллы ЕГЭ
 * 2027. Общая механика — в TaskStationFlowTest.
 */
class HistoryTaskStationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $base = ['block' => '1', 'theme' => 'т', 'explanation' => 'Разбор.', 'status' => 'active', 'also' => []];
        $rows = [
            $base + ['ext' => 1, 'number' => 2, 'type' => 'test', 'ordered' => true, 'question' => 'Порядок', 'options' => ['а', 'б', 'в'], 'answer' => '312'],
            $base + ['ext' => 2, 'number' => 4, 'type' => 'table', 'question' => 'Таблица', 'options' => range(1, 9), 'answer' => '123456',
                'table' => ['cols' => ['Событие', 'Дата'], 'rows' => [['', '862']], 'blanks' => [['r' => 0, 'c' => 0, 'key' => 'А', 'value' => '']]]],
            $base + ['ext' => 3, 'number' => 6, 'type' => 'test', 'question' => 'Суждения', 'options' => range(1, 6), 'answer' => '145'],
            $base + ['ext' => 4, 'number' => 9, 'type' => 'word', 'question' => 'Город', 'answer' => 'Санкт-Петербург|СанктПетербург'],
            $base + ['ext' => 5, 'number' => 13, 'type' => 'written', 'question' => 'Укажите', 'answer' => 'Образец.'],
        ];
        app(BankImporter::class)->apply(
            ['subject' => 'history', 'max_by_number' => [2 => 1, 4 => 3, 6 => 2, 9 => 1, 13 => 2], 'tasks' => $rows],
            Category::create(['title' => 'История'])
        );
        app(BankImporter::class)->apply(
            ['max_by_number' => [2 => 2], 'tasks' => [['block' => 'law'] + $base + ['ext' => 100, 'number' => 2, 'type' => 'test', 'question' => 'Общество', 'options' => ['а', 'б'], 'answer' => '1']]],
            Category::create(['title' => 'Обществознание'])
        );
    }

    private function student(string $table = 'hist_trainer_users'): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER, 'fish_corm_balance' => 0]);
        DB::table($table)->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function round(User $user, int $number): TaskRound
    {
        $this->actingAs($user)->post(route('student.history-ege.start'), ['numbers' => [$number]])->assertRedirect();

        return TaskRound::where('user_id', $user->id)->latest('id')->firstOrFail();
    }

    private function score(int $number, string $answer): int
    {
        $user = $this->student();
        $round = $this->round($user, $number);
        $this->assertCount(1, $round->items);
        $res = $this->actingAs($user)->postJson(route('student.history-ege.round.answer', $round), ['position' => 0, 'answer' => $answer])->assertOk()->json();

        return $res['result']['score'];
    }

    public function test_access_and_banks_are_separate(): void
    {
        $history = $this->student();
        $social = $this->student('term_trainer_users');
        $this->actingAs($history)->get(route('student.ege.index'))->assertForbidden();
        $this->actingAs($social)->get(route('student.history-ege.index'))->assertForbidden();
        $this->actingAs($history)->get(route('student.history-ege.index'))->assertOk()
            ->assertSee('1–12')->assertSee('Древняя Русь')->assertDontSee('Соц. отношения');
        $this->actingAs($history)->get(route('student.history-ege.index', ['part' => 2]))->assertOk()->assertSee('13–22');

        $round = $this->round($history, 2);
        $this->assertSame('history', $round->subject);
        $this->assertSame(['Порядок'], Task::whereIn('id', $round->items)->pluck('question_text')->all());
        $this->actingAs($history)->get(route('student.history-ege.round', $round))->assertOk()->assertSee('history-ege');
        // Раунд истории не открывается по адресу обществознания.
        DB::table('term_trainer_users')->insert(['user_id' => $history->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($history)->get(route('student.ege.round', $round))->assertNotFound();
    }

    public function test_starting_social_round_keeps_history_round(): void
    {
        $user = $this->student();
        DB::table('term_trainer_users')->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
        $round = $this->round($user, 2);
        $this->actingAs($user)->post(route('student.ege.start'), ['numbers' => [2]])->assertRedirect();
        $this->assertSame(TaskRound::IN_PROGRESS, $round->fresh()->status);
    }

    public function test_period_round_takes_numeric_block_keys(): void
    {
        $user = $this->student();
        $this->actingAs($user)->post(route('student.history-ege.start'), ['blocks' => ['1']])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame(4, TaskRound::where('user_id', $user->id)->value('total'));
    }

    public function test_scores_follow_the_2027_rules(): void
    {
        // Хронология — только порядок целиком.
        $this->assertSame(1, $this->score(2, '312'));
        $this->assertSame(0, $this->score(2, '123'));
        // Таблица: одна ошибка — 2, две-три — 1, четыре — 0, лишняя цифра — 0.
        $this->assertSame(3, $this->score(4, '123456'));
        $this->assertSame(2, $this->score(4, '123457'));
        $this->assertSame(1, $this->score(4, '123777'));
        $this->assertSame(0, $this->score(4, '127777'));
        $this->assertSame(0, $this->score(4, '1234567'));
        // № 6: порядок не важен; одна не та, лишняя или пропущенная — 1 балл.
        $this->assertSame(2, $this->score(6, '541'));
        $this->assertSame(1, $this->score(6, '146'));
        $this->assertSame(1, $this->score(6, '14'));
        $this->assertSame(1, $this->score(6, '1456'));
        $this->assertSame(0, $this->score(6, '126'));
        // Слово: регистр, пробелы и дефис не важны.
        $this->assertSame(1, $this->score(9, 'санкт петербург'));
        $this->assertSame(0, $this->score(9, 'Москва'));
    }

    public function test_written_part_uses_history_checklist(): void
    {
        $user = $this->student();
        $this->actingAs($user)->post(route('student.history-ege.written.start'), ['number' => 13])->assertRedirect();
        $review = TaskReview::where('user_id', $user->id)->firstOrFail();
        $this->actingAs($user)->post(route('student.history-ege.written.self', $review), ['answers' => []])->assertRedirect();
        $this->actingAs($user)->get(route('student.history-ege.written', $review))->assertOk()->assertSee('Третий элемент ответа');
        $this->assertSame(1, WrittenPractice::scoreFor(13, [1, 1, 0], 0, 2, TaskSubject::HISTORY));
        $this->assertSame(0, WrittenPractice::scoreFor(16, [0, 1], 0, 2, TaskSubject::HISTORY));
    }

    public function test_real_bank_file_is_valid(): void
    {
        $data = json_decode(file_get_contents(base_path('docs/bank_history/tasks.json')), true);
        $this->assertSame([], BankImporter::validate($data));
    }
}
