<?php

namespace Tests\Feature\LiveChat;

use App\Models\Course;
use App\Models\CourseSession;
use App\Models\Lesson;
use App\Models\LessonChat;
use App\Models\User;
use App\Service\EnrollmentService;
use Tests\TestCase;

/** Корм за просмотр эфира: +1 за каждые 10 минут, пока эфир идёт (LessonWatchController::liveCorm). */
class LiveWatchCormTest extends TestCase
{
    private Lesson $lesson;

    private User $student;

    protected function setUp(): void
    {
        parent::setUp();
        $course = Course::create(['title' => 'Курс', 'description' => 'Тест', 'price_cents' => 100000]);
        $session = CourseSession::create([
            'course_id' => $course->id, 'date' => now()->subMinutes(5)->toDateString(),
            'start_time' => now()->subMinutes(5)->format('H:i:s'), 'end_time' => now()->addMinutes(85)->format('H:i:s'),
            'duration_minutes' => 90, 'status' => 'active',
        ]);
        $this->lesson = Lesson::create(['course_session_id' => $session->id, 'title' => 'Урок', 'meet_link' => 'live0abc123']);
        $this->student = User::factory()->create(['role' => User::ROLE_READER, 'fish_corm_balance' => 0]);
        app(EnrollmentService::class)->enrollUser($this->student, $course, ['source' => 'manual']);
    }

    private function beat(string $kind, int $seconds): int
    {
        return (int) $this->actingAs($this->student)
            ->postJson(route('student.lessons.watch', $this->lesson), ['kind' => $kind, 'seconds' => $seconds])
            ->assertOk()->json('corm');
    }

    public function test_corm_every_ten_minutes_of_live_only(): void
    {
        $got = [];
        for ($i = 0; $i < 25; $i++) {   // 25 × 60 с = 25 минут
            $got[] = $this->beat('live', 60);
        }
        $this->assertSame(2, array_sum($got));
        $this->assertSame(1, $got[9]);   // ровно на 10-й минуте
        $this->assertSame(2, (int) $this->student->fresh()->fish_corm_balance);

        $this->assertSame(0, $this->beat('recording', 120));

        // Эфир закончился — тот же плеер показывает запись: корма нет.
        LessonChat::where('lesson_id', $this->lesson->id)->update(['closed_at' => now()]);
        for ($i = 0; $i < 6; $i++) {
            $this->assertSame(0, $this->beat('live', 120));
        }
        $this->assertSame(2, (int) $this->student->fresh()->fish_corm_balance);
    }
}
