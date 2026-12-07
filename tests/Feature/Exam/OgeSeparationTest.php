<?php

namespace Tests\Feature\Exam;

use App\Models\Category;
use App\Models\Course;
use App\Models\Homework;
use App\Models\Task;
use App\Models\User;
use App\Service\EnrollmentService;
use App\Service\Homework\ClaudeGrader;
use App\Service\Terms\TermAccess;
use App\Support\Exam;
use Tests\TestCase;

/**
 * Ученик ОГЭ не видит ЕГЭ: тренажёры ЕГЭ ему закрыты (категория ОГЭ тоже
 * называется «обществознание»), в банке тренажёра нет заданий ОГЭ, пробник
 * ОГЭ — 3 часа, ИИ проверяет ОГЭ по правилам ОГЭ, на страницах ученика
 * ОГЭ нет слова «ЕГЭ».
 */
class OgeSeparationTest extends TestCase
{
    private Category $ege;
    private Category $oge;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ege = Category::create(['title' => 'Обществознание']);
        $this->oge = Category::create(['title' => 'Обществознание ОГЭ', 'exam' => Exam::OGE]);
    }

    private function studentOf(Category $category): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER, 'email_verified_at' => now()]);
        $course = Course::create(['title' => 'Курс '.$category->title, 'description' => 'Тест',
            'price_cents' => 100000, 'category_id' => $category->id]);
        app(EnrollmentService::class)->enrollUser($user, $course, ['source' => 'manual']);

        return $user;
    }

    public function test_new_categories_default_to_ege(): void
    {
        $this->assertSame(Exam::EGE, $this->ege->fresh()->exam);
        $this->assertTrue($this->oge->fresh()->isOge());
    }

    public function test_exam_of_student_follows_courses(): void
    {
        $this->assertTrue(Exam::isOgeOnly($this->studentOf($this->oge)));
        $this->assertSame([Exam::EGE], Exam::forUser($this->studentOf($this->ege)));

        $both = $this->studentOf($this->ege);
        $course = Course::create(['title' => 'ОГЭ 2', 'description' => 'Тест', 'price_cents' => 1, 'category_id' => $this->oge->id]);
        app(EnrollmentService::class)->enrollUser($both, $course, ['source' => 'manual']);
        $both = $both->fresh();
        $this->assertFalse(Exam::isOgeOnly($both));
        $this->assertSame(Exam::EGE, Exam::primaryFor($both));
    }

    public function test_ege_trainers_are_closed_to_oge_student(): void
    {
        $access = app(TermAccess::class);

        $this->assertTrue($access->allows($this->studentOf($this->ege)));
        $this->assertFalse($access->allows($this->studentOf($this->oge)));
    }

    public function test_gym_sends_oge_only_student_to_dashboard(): void
    {
        $this->actingAs($this->studentOf($this->oge))
            ->get(route('student.trainers.index'))
            ->assertRedirect(route('student.dashboard'));
    }

    public function test_task_trainer_bank_has_no_oge_tasks(): void
    {
        // status и block не в fillable — их ставит импорт банка.
        $make = function (Category $c) {
            $task = Task::create(['category_id' => $c->id, 'number' => '5', 'type' => 'test',
                'question_text' => 'Вопрос', 'answer' => '1']);
            $task->forceFill(['status' => 'active', 'block' => 'law'])->save();

            return $task;
        };
        $egeTask = $make($this->ege);
        $ogeTask = $make($this->oge);

        $ids = Task::forTrainer()->pluck('id')->all();
        $this->assertContains($egeTask->id, $ids);
        $this->assertNotContains($ogeTask->id, $ids);
    }

    public function test_mock_time_depends_on_exam(): void
    {
        $mock = fn (Category $c) => new Homework(['course_id' => Course::create(['title' => 'К', 'description' => 'Т',
            'price_cents' => 1, 'category_id' => $c->id])->id, 'type' => 'mock']);

        $this->assertSame(210, $mock($this->ege)->mockTimeLimitMinutes());
        $this->assertSame(180, $mock($this->oge)->mockTimeLimitMinutes());
    }

    public function test_oge_grade_scale(): void
    {
        $this->assertSame(2, Exam::ogeGrade(0));
        $this->assertSame(2, Exam::ogeGrade(13));
        $this->assertSame(3, Exam::ogeGrade(14));
        $this->assertSame(4, Exam::ogeGrade(21));
        $this->assertSame(5, Exam::ogeGrade(32));
    }

    public function test_ai_grading_uses_rules_of_the_exam(): void
    {
        $grader = app(ClaudeGrader::class);

        $this->assertSame('obshchestvoznanie.md', $grader->subjectRulesFile('Обществознание', 'ЕГЭ'));
        $this->assertSame('obshchestvoznanie.md', $grader->subjectRulesFile('Обществознание'));
        $this->assertSame('obshchestvoznanie_oge.md', $grader->subjectRulesFile('Обществознание ОГЭ', 'ОГЭ'));
        // Истории ОГЭ пока нет — правил ЕГЭ по истории ей не подсовываем.
        $this->assertNull($grader->subjectRulesFile('История ОГЭ', 'ОГЭ'));
        $this->assertFileExists(resource_path('ai/grading/obshchestvoznanie_oge.md'));
    }

    public function test_oge_bank_imports_next_to_ege_without_touching_it(): void
    {
        $importer = app(\App\Service\Bank\BankImporter::class);
        $importer->apply(['max_by_number' => [5 => 1], 'tasks' => [[
            'ext' => 1, 'number' => 5, 'block' => 'law', 'type' => 'test', 'question' => 'ЕГЭ-задание',
            'options' => ['а', 'б'], 'answer' => '1', 'status' => 'active', 'also' => [],
        ]]], $this->ege);

        // Кусок настоящего банка ОГЭ: по паре заданий каждого номера.
        $file = json_decode(file_get_contents(base_path('docs/bank_oge/tasks.json')), true);
        $sample = collect($file['tasks'])->where('status', 'active')->groupBy('number')
            ->flatMap(fn ($rows) => $rows->take(2))->values()->all();
        $data = ['exam' => 'oge', 'max_by_number' => $file['max_by_number'], 'tasks' => $sample];

        $this->assertSame([], \App\Service\Bank\BankImporter::validate($data));
        $importer->apply($data, $this->oge);

        $this->assertSame('active', Task::where('external_id', 1)->value('status'), 'задание ЕГЭ не скрыто');
        $this->assertSame(count($sample), Task::where('category_id', $this->oge->id)->count());
        $this->assertSame(32, (int) \App\Models\TaskCriteria::where('category_id', $this->oge->id)->sum('max_score'));
        $this->assertStringContainsString('статистика',
            \App\Models\TaskCriteria::where('category_id', $this->oge->id)->where('number', '12')->value('criteria'));

        // Тот же файл в категорию ЕГЭ — отказ, а не перенос заданий.
        $this->expectException(\RuntimeException::class);
        $importer->apply($data, $this->ege);
    }

    public function test_oge_student_pages_do_not_mention_ege(): void
    {
        $student = $this->studentOf($this->oge);

        foreach (['student.dashboard', 'student.homeworks.index', 'student.mocks.index', 'student.billing.show'] as $route) {
            $html = $this->actingAs($student)->get(route($route))->assertOk()->getContent();
            $this->assertStringNotContainsString('ЕГЭ', strip_tags($html), "«ЕГЭ» на странице {$route} ученика ОГЭ");
        }
    }
}
