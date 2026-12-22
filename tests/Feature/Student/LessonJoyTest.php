<?php

namespace Tests\Feature\Student;

use App\Models\Category;
use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\User;
use App\Service\EnrollmentService;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Просмотр урока поднимает «Радость» акулы — и у ЕГЭ, и у ОГЭ. */
class LessonJoyTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** @dataProvider exams */
    public function test_watching_a_lesson_raises_joy(string $exam): void
    {
        Carbon::setTestNow('2026-12-19 12:00:00');
        $user = User::factory()->create(['role' => User::ROLE_READER, 'email_verified_at' => now(),
            'fish_joy' => 20, 'fish_joy_at' => now(), 'fish_corm_balance' => 5]);
        $category = Category::create(['title' => 'Обществознание', 'exam' => $exam]);
        $course = Course::create(['title' => 'Курс', 'description' => 'Т', 'price_cents' => 1, 'category_id' => $category->id]);
        app(EnrollmentService::class)->enrollUser($user, $course, ['source' => 'manual']);
        $session = CourseSession::create(['course_id' => $course->id, 'date' => '2026-12-18', 'start_time' => '10:00', 'end_time' => '11:00', 'duration_minutes' => 60, 'status' => 'active']);
        $lesson = Lesson::create(['course_session_id' => $session->id, 'title' => 'Урок']);

        // Пять отметок по две минуты — 10 минут видео: +10%.
        foreach (range(1, 5) as $_) {
            $this->actingAs($user)->postJson(route('student.lessons.watch', $lesson), ['kind' => 'recording', 'seconds' => 120])->assertOk();
        }

        $this->assertEqualsWithDelta(30, $user->fresh()->fish_joy, 0.05);
        $this->assertSame(5, (int) $user->fresh()->fish_corm_balance);
    }

    public static function exams(): array
    {
        return [['ege'], ['oge']];
    }
}
