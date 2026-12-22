<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\User;
use App\Service\FishFoodService;
use App\Service\LiveChat\ChatState;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Учёт просмотра уроков для отчёта по ученику (/admin/users/{id}).
 * Отметки шлёт скрипт плеера Kinescope со страницы урока
 * (student/lessons/partials/watch-tracker.blade.php) — раз в ~30 секунд,
 * пока видео играет.
 */
class LessonWatchController extends Controller
{
    /**
     * Потолок секунд за одну отметку. Скрипт шлёт их каждые 30 секунд, на
     * скорости x2 это 60 секунд содержания — запас сверху на задержавшийся
     * запрос, но не больше: иначе одним запросом можно "досмотреть" урок.
     */
    private const MAX_SECONDS_PER_BEAT = 120;

    public function watch(Request $request, Lesson $lesson)
    {
        $this->authorizeLesson($lesson);

        $data = $request->validate([
            'kind' => ['required', Rule::in(LessonView::VIDEO_KINDS)],
            'seconds' => ['required', 'integer', 'min:0'],
            'position' => ['nullable', 'integer', 'min:0'],
            'duration' => ['nullable', 'integer', 'min:0'],
        ]);

        if ($this->isImpersonating($request)) {
            return response()->json(['ok' => true]);
        }

        $seconds = min((int) $data['seconds'], self::MAX_SECONDS_PER_BEAT);
        $view = $this->touch($request, $lesson, $data['kind']);

        $update = [
            'watched_seconds' => DB::raw('watched_seconds + '.$seconds),
            'max_position_seconds' => max((int) $view->max_position_seconds, (int) ($data['position'] ?? 0)),
        ];

        if (! empty($data['duration'])) {
            $update['duration_seconds'] = (int) $data['duration'];
        }

        LessonView::whereKey($view->id)->update($update);

        if ((int) $request->user()->role === User::ROLE_READER) {
            app(FishFoodService::class)->addLessonJoy($request->user(), $seconds);
        }

        $corm = $data['kind'] === LessonView::KIND_LIVE ? $this->liveCorm($request->user(), $lesson, $view, $seconds) : 0;

        return response()->json(['ok' => true, 'corm' => $corm]);
    }

    /**
     * Видео показано без учёта просмотра: скрипт плеера не загрузился
     * (watch-tracker, fallback). Без этой отметки отчёт врал бы «не открывал».
     */
    public function untracked(Request $request, Lesson $lesson)
    {
        $this->authorizeLesson($lesson);

        if (! $this->isImpersonating($request)) {
            $this->touch($request, $lesson, LessonView::KIND_UNTRACKED);
        }

        return response()->json(['ok' => true]);
    }

    /**
     * Корм за эфир: +1 за каждые N минут (config live_chat.watch_corm_minutes),
     * пока эфир идёт — состояние чата open/break (LiveChatService::state), у
     * любого урока, не только с нашим чатом. После эфира тот же плеер
     * показывает запись — за неё корма нет. Вкладка в фоне тоже считается:
     * эфир играет — ученик присутствует. Секунды копятся по уроку
     * (перерывы не сбрасывают), начислено — в live_corm. Возвращает,
     * сколько начислено сейчас (браузер показывает уведомление).
     */
    private function liveCorm(User $user, Lesson $lesson, LessonView $view, int $seconds): int
    {
        if ($seconds < 1 || (int) $user->role !== User::ROLE_READER || $user->is_demo) {
            return 0;
        }
        $chat = app(LiveChatService::class);
        $state = $chat->state($lesson, $chat->chatFor($lesson))['state'];
        if (! in_array($state, [ChatState::OPEN, ChatState::BREAK], true)) {
            return 0;
        }
        $step = max(1, (int) config('live_chat.watch_corm_minutes', 10)) * 60;

        $due = DB::transaction(function () use ($view, $seconds, $step) {
            $row = LessonView::whereKey($view->id)->lockForUpdate()->first();
            $total = (int) $row->live_corm_seconds + $seconds;
            $due = max(0, intdiv($total, $step) - (int) $row->live_corm);
            $row->forceFill(['live_corm_seconds' => $total, 'live_corm' => (int) $row->live_corm + $due])->save();

            return $due;
        });
        // Начисление то же, что за верный ответ в чате: просто прибавить к балансу.
        if ($due > 0) {
            app(FishFoodService::class)->awardChatAnswer($user, $due);
        }

        return $due;
    }

    /**
     * Конспект — внешняя ссылка: фиксируем факт открытия и отправляем дальше.
     */
    public function notes(Request $request, Lesson $lesson)
    {
        $this->authorizeLesson($lesson);
        abort_unless($lesson->notes_link, 404);

        if (! $this->isImpersonating($request)) {
            $this->touch($request, $lesson, LessonView::KIND_NOTES);
        }

        return redirect()->away($lesson->notes_link);
    }

    private function touch(Request $request, Lesson $lesson, string $kind): LessonView
    {
        return LessonView::mark($request->user()->id, $lesson->id, $kind);
    }

    // Тот же гейт, что и у страницы урока (LessonController::show()).
    private function authorizeLesson(Lesson $lesson): void
    {
        $course = $lesson->courseSession->course ?? null;
        abort_unless($course, 404);
        $this->authorize('view', $course);
    }

    // Админ, вошедший под учеником, не должен "смотреть уроки" за него.
    private function isImpersonating(Request $request): bool
    {
        return $request->session()->has('impersonator_id');
    }
}
