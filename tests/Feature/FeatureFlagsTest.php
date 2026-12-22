<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Task;
use App\Models\TaskRound;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Неготовые разделы (config/features.php, YOOKASSA_ENABLED) выключены — на их
 * страницы не попасть даже админу, ссылок на них нет.
 */
class FeatureFlagsTest extends TestCase
{
    public function test_switched_off_sections_are_unreachable(): void
    {
        config(['features.maps' => false, 'features.library' => false, 'features.parent_page' => false, 'yookassa.enabled' => false]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['parent_token' => str_repeat('a', 48)])->save();

        $this->actingAs($admin);
        foreach (['/student/maps', '/student/library', '/student/pay', '/admin/payments/online', '/p/'.str_repeat('a', 48)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/api/yookassa/webhook')->assertNotFound();

        $gym = $this->get(route('student.trainers.index'))->assertOk();
        $gym->assertDontSee(route('student.library.index'))->assertDontSee('/student/maps');
        $this->get(route('admin.user.show', $admin))->assertOk()
            ->assertDontSee('Ссылка для родителя')->assertDontSee('Онлайн-оплаты');
    }

    /**
     * Ученик (история + обществознание) не встречает ни слова о выключенных
     * разделах — ни в тексте, ни в исходном коде страниц (скрипты, стили).
     */
    public function test_student_pages_do_not_mention_switched_off_sections(): void
    {
        config(['features.maps' => false, 'features.library' => false, 'features.parent_page' => false, 'yookassa.enabled' => false]);
        $student = User::factory()->create(['role' => User::ROLE_READER, 'email_verified_at' => now()]);
        foreach (['term_trainer_users', 'hist_trainer_users'] as $table) {
            DB::table($table)->insert(['user_id' => $student->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $category = Category::create(['title' => 'Обществознание']);
        $task = Task::create(['category_id' => $category->id, 'number' => '5', 'type' => 'test',
            'question_text' => 'Вопрос', 'answer' => '1', 'options' => ['а', 'б']]);
        $task->forceFill(['status' => 'active', 'block' => 'law', 'subject' => 'social'])->save();

        $this->actingAs($student)->post(route('student.ege.start'), ['numbers' => [5]])->assertRedirect();
        $round = TaskRound::where('user_id', $student->id)->firstOrFail();

        $pages = [
            route('student.dashboard'), route('student.trainers.index'), route('student.trainers.index', ['hall' => 'history']),
            route('student.ege.index'), route('student.ege.index', ['part' => 2]), route('student.ege.round', $round),
            route('student.history-ege.index'), route('student.statements.index'), route('student.history-statements.index'),
            route('student.terms.index'), route('student.dates.index'), route('student.homeworks.index'),
            route('student.mocks.index'), route('student.billing.show'), route('student.profile.show'),
        ];
        // «Библиотека» с большой буквы — ещё и старый фон рыбы в профиле, ловим саму кнопку раздела.
        $words = ['библиотек', '<b>Библиотека</b>', 'Теория по темам', 'student/library', 'library.js', 'корешок', 'К книге',
            'student/maps', 'Тренажёр карт', 'картограф', 'ЮKassa', 'yookassa', 'Оплатить онлайн', 'student/pay',
            'Ссылка для родителя', 'для родителя'];
        foreach ($pages as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            foreach ($words as $word) {
                $this->assertStringNotContainsString($word, $html, "«{$word}» на {$url}");
            }
        }
    }
}
