<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\ChatMessage;
use App\Models\Lesson;
use App\Models\LessonView;
use App\Models\Submission;
use App\Models\User;
use App\Service\LiveChat\ChatState;
use App\Service\LiveChat\LiveChatService;

class LessonController extends Controller
{
    public function show(Lesson $lesson)
    {
        // Проверяем доступ по курсу через политику CoursePolicy
        $course = $lesson->courseSession->course ?? null;
        abort_unless($course, 404);
        $this->authorize('view', $course);
        $this->markOpened($lesson);

        $homework = $lesson->homework ?? null;
        $mySubmission = null;
        $homeworkUpcoming = false;

        if ($homework) {
            // $lesson уже загружен (вместе с courseSession — см. abort_unless
            // выше), переиспользуем его вместо того, чтобы isLessonUpcoming()
            // сама лениво дозагружала homework->lesson->courseSession.
            $homework->setRelation('lesson', $lesson);
            $homeworkUpcoming = $homework->isLessonUpcoming();

            // Урок прошёл до зачисления ученика на курс (домашка от прошлого
            // потока) — как и с ещё не наступившим уроком, ученик не должен
            // о ней знать. В отличие от "откроется позже" (см. blade) её
            // уже не откроют никогда, поэтому не показываем даже неактивной
            // плашкой — обнуляем relation, чтобы страница вела себя так же,
            // как при полном отсутствии домашки у урока.
            if ($homework->isLessonBeforeEnrollment(auth()->user())) {
                $lesson->setRelation('homework', null);
                $homework = null;
                $homeworkUpcoming = false;
            } elseif (auth()->check()) {
                // Только ЗАВЕРШЁННая попытка — повод показать "Смотреть
                // результаты". Незаконченная (in_progress) — это не
                // результат, туда нечего смотреть; кнопка "Перейти к
                // домашке" должна остаться и сама привести на продолжение
                // (см. SubmissionController::create(), она это уже умеет).
                $mySubmission = Submission::where('homework_id', $homework->id)
                    ->where('user_id', auth()->id())
                    ->where('status', '!=', 'in_progress')
                    ->latest('id')
                    ->first();
            }
        }

        [$chatLive, $chatReplay] = $this->liveChat($lesson);

        // Здесь можно будет добавить материалы/домашку, сейчас — безопасный минимум
        return view('student.lessons.show', [
            'lesson' => $lesson,
            'course' => $course,
            'mySubmission' => $mySubmission,
            'homeworkUpcoming' => $homeworkUpcoming,
            'chatEnabled' => $lesson->usesLiveChat(),
            'chatLive' => $chatLive,
            'chatReplay' => $chatReplay,
        ]);
    }

    /** Факт открытия урока — для отчёта по ученику. Аналитика не должна ронять страницу. */
    private function markOpened(Lesson $lesson): void
    {
        $user = auth()->user();
        if (! $user || (int) $user->role !== User::ROLE_READER || session()->has('impersonator_id')) {
            return;
        }

        try {
            LessonView::mark($user->id, $lesson->id, LessonView::KIND_PAGE);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /**
     * Чат трансляции: пока эфир не завершён — рядом с плеером эфира; после
     * эфира, когда есть запись, — рядом с записью (сообщения по времени
     * видео), если в чате что-то писали. [конфиг эфира|null, конфиг записи|null]
     */
    private function liveChat(Lesson $lesson): array
    {
        if (!$lesson->usesLiveChat() || blank($lesson->meet_link) || !auth()->check()) {
            return [null, null];
        }
        $svc = app(LiveChatService::class);
        $state = $svc->state($lesson, $svc->chatFor($lesson))['state'];

        // После эфира чат — по времени видео: рядом с записью, а если отдельной
        // записи нет — рядом с плеером эфира (Kinescope проигрывает в нём запись
        // трансляции с начала).
        if ($state === ChatState::CLOSED) {
            $hasMessages = ChatMessage::where('lesson_id', $lesson->id)->whereNull('deleted_at')->exists();
            if ($hasMessages) {
                return [null, $svc->clientConfig($lesson, auth()->user(), 'replay')];
            }
            if (filled($lesson->recording_link)) {
                return [null, null];
            }
        }

        return [$svc->clientConfig($lesson, auth()->user(), 'live'), null];
    }
}
