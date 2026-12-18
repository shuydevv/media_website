<?php

namespace Tests\Feature\Admin;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\User;
use App\Models\UserActivityDay;
use App\Service\EnrollmentService;
use App\Service\StudentReport;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Время на платформе и просмотр уроков в отчёте по ученику. */
class StudentActivityTrackingTest extends TestCase
{
    private Course $course;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-18 12:00:00');
        $this->course = Course::create(['title' => 'Курс', 'description' => 'Тест', 'price_cents' => 100000]);
        $this->student = User::factory()->create(['role' => User::ROLE_READER]);
        app(EnrollmentService::class)->enrollUser($this->student, $this->course, ['source' => 'manual']);
        Carbon::setTestNow('2026-12-20 12:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function lesson(string $date = '2026-12-19'): Lesson
    {
        $session = CourseSession::create([
            'course_id' => $this->course->id, 'date' => $date, 'start_time' => '10:00:00', 'end_time' => '11:30:00',
            'duration_minutes' => 90, 'status' => 'active',
        ]);

        return Lesson::create(['course_session_id' => $session->id, 'title' => 'Урок', 'recording_link' => 'rec0abc123']);
    }

    private function state(Lesson $lesson): string
    {
        $report = app(StudentReport::class)->build($this->student->fresh());

        return $report['courses'][0]['lessons']['rows']->first(fn ($r) => $r['lesson']->id === $lesson->id)['state'];
    }

    public function test_background_heartbeat_is_not_activity_and_minutes_are_counted_once(): void
    {
        $this->actingAs($this->student);
        $this->getJson(route('session.heartbeat'))->assertOk();
        $this->assertSame(0, UserActivityDay::count());

        $this->getJson(route('session.active'))->assertNoContent();
        $this->getJson(route('session.active'));
        $this->assertSame(1, UserActivityDay::first()->minutes());

        Carbon::setTestNow(now()->addMinute());
        $this->getJson(route('session.active'));
        $this->assertSame(2, UserActivityDay::first()->minutes());
    }

    public function test_day_started_with_old_slots_continues_from_them(): void
    {
        $day = UserActivityDay::create(['user_id' => $this->student->id, 'date' => now()->toDateString(), 'active_slots' => 3]);
        $this->assertSame(15, $day->fresh()->minutes());
        $this->assertFalse($day->fresh()->isExact());

        // Как в MySQL: дата без времени — иначе upsert в SQLite не узнаёт строку.
        \DB::table('user_activity_days')->update(['date' => now()->toDateString()]);
        $this->actingAs($this->student)->getJson(route('session.active'));
        $this->assertSame(1, UserActivityDay::count());
        $this->assertSame(16, $day->fresh()->minutes());
    }

    public function test_lesson_states(): void
    {
        $old = $this->lesson();
        $blocked = $this->lesson();
        $opened = $this->lesson();
        $never = $this->lesson();
        // Учёт просмотров — давно, учёт открытий — с 19.12 09:00.
        $other = User::factory()->create(['role' => User::ROLE_READER]);
        LessonView::mark($other->id, $old->id, 'recording')->forceFill(['created_at' => '2026-12-01'])->save();
        LessonView::mark($other->id, $old->id, 'page')->forceFill(['created_at' => '2026-12-19 09:00'])->save();
        $old->courseSession->update(['date' => '2026-12-19', 'start_time' => '08:00:00']);

        $this->actingAs($this->student);
        $this->get(route('student.lessons.show', $opened))->assertOk()->assertSee('__activityPing');
        $this->get(route('student.lessons.show', $blocked))->assertOk();
        $this->postJson(route('student.lessons.untracked', $blocked))->assertOk();

        $this->assertSame('no_views', $this->state($old));
        $this->assertSame('opened', $this->state($opened));
        $this->assertSame('untracked', $this->state($blocked));
        $this->assertSame('missed', $this->state($never));

        $this->postJson(route('student.lessons.watch', $opened), ['kind' => 'recording', 'seconds' => 100, 'duration' => 1000])->assertOk();
        $this->assertSame('partial', $this->state($opened));

        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->get(route('admin.user.show', $this->student))->assertOk()
            ->assertSee('Открывал, просмотр не удалось посчитать')->assertSee('Просмотров нет');
    }

    public function test_admin_under_student_does_not_open_lessons_for_them(): void
    {
        $lesson = $this->lesson();
        $this->actingAs($this->student)->withSession(['impersonator_id' => 1])
            ->get(route('student.lessons.show', $lesson))->assertOk()->assertDontSee('__activityPing');
        $this->assertSame(0, LessonView::count());
    }
}
