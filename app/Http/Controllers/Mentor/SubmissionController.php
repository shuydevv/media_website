<?php

namespace App\Http\Controllers\Mentor;

use App\Http\Controllers\Controller;
use App\Models\Submission;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SubmissionController extends Controller
{
    public function index(Request $request)
    {
        $user = auth()->user();

        // Мои текущие проверки (залоченные мной)
        $mine = Submission::query()
        ->with(['user','homework'])
        ->where('locked_by', $user->id)
        ->where('lock_expires_at', '>', now())
        ->orderByDesc('lock_expires_at')
        ->get();

        // Очередь доступных к проверке: не занято чужим активным локом, и
        // статус pending — либо expired (сдано после дедлайна), но только
        // если по ней ещё остались непроверенные письменные задания, иначе
        // сюда попадали бы и полностью авто-проверенные просроченные работы,
        // которым ручная проверка вообще не нужна (finishSubmit() всегда
        // переводит в expired при просрочке, независимо от того, есть ли
        // там что проверять руками). Дедуп устаревших попыток — см.
        // Submission::pendingReviewQueue().
        $queue = Submission::pendingReviewQueue();

        // Ученики, которые сейчас перерешивают работу из очереди (новая
        // попытка начата, но не сдана) — пометка в списке, см. index.blade.
        $retrying = $queue->isEmpty() ? collect() : Submission::query()
            ->where('status', 'in_progress')
            ->whereIn('user_id', $queue->pluck('user_id')->unique())
            ->whereIn('homework_id', $queue->pluck('homework_id')->unique())
            ->get(['id', 'user_id', 'homework_id'])
            ->mapWithKeys(fn ($s) => [$s->user_id . ':' . $s->homework_id => $s->id]);

        // ⚠️ Работы с пропущенными заданиями (для админа)
        $skipped = Submission::with(['user','homework'])
        ->whereNotIn('status', ['checked','finished','done']) // не финальные
        ->get()
        ->filter(function (Submission $s) {
            $per = $s->per_task_results ?? [];
            foreach ($per as $row) {
                if (!empty($row['skipped'])) return true;
            }
            return false;
        })
        ->values();
        $skipped = Submission::withoutSuperseded($skipped);


        // «Проверить разом»: сколько заданий уйдёт в пачку, по каким предметам
        // (и есть ли для предмета свои правила), и сколько уже в обработке.
        $aiBatch = null;
        $grader = app(\App\Service\Homework\ClaudeGrader::class);
        if ($grader->isEnabled()) {
            $candidates = app(\App\Service\Homework\ClaudeBatchGrader::class)->candidates($queue);
            // Группа — предмет вместе с экзаменом («Обществознание · ОГЭ»):
            // правила проверки у ЕГЭ и ОГЭ разные.
            $bySubject = $candidates
                ->groupBy(fn ($pair) => ($grader->subjectFor($pair[0], $pair[1]) ?: 'Предмет не указан')
                    . ' · ' . $grader->examFor($pair[0], $pair[1]))
                ->map(fn ($items) => [
                    'count'     => $items->count(),
                    'has_rules' => $grader->subjectRulesFile(
                        $grader->subjectFor($items->first()[0], $items->first()[1]),
                        $grader->examFor($items->first()[0], $items->first()[1]),
                    ) !== null,
                ]);
            $aiBatch = [
                'count'       => $candidates->count(),
                'by_subject'  => $bySubject,
                'in_progress' => \App\Models\AiGradingBatch::where('channel', \App\Models\AiGradingBatch::CHANNEL_API)
                    ->where('status', 'in_progress')->sum('request_count'),
            ];
        }

        // Проверка через Claude Desktop (выгрузка/загрузка файла) — только админ.
        $aiDesktop = null;
        if ((int) $user->role === \App\Models\User::ROLE_ADMIN) {
            $aiDesktop = app(\App\Service\Homework\DesktopGradingExchange::class)->stats($queue) + [
                'rules_version' => app(\App\Service\Homework\DesktopGradingSkill::class)->version(),
                // Статистика пересчитывается не чаще раза в 10 минут.
                'quality' => \Illuminate\Support\Facades\Cache::remember(
                    'ai_grading_stats',
                    600,
                    fn () => app(\App\Service\Homework\AiGradingStats::class)->summary(),
                ),
            ];
        }

        // Ответы второй части со станции «Задания» — отдельный блок очереди.
        $taskReviews = app(\App\Service\Bank\WrittenPractice::class)->queue((int) $user->id);

        $subs = Submission::with(['user','homework'])->latest()->paginate(20);
        return view('mentor.submissions.index', ['submissions' => $subs, 'mine' => $mine, 'queue' => $queue, 'retrying' => $retrying, 'skipped' => $skipped, 'aiBatch' => $aiBatch, 'aiDesktop' => $aiDesktop, 'taskReviews' => $taskReviews], );
    }

    public function show(Submission $submission)
    {
        $this->authorize('view', $submission);
        DB::transaction(function () use ($submission) {
        // заблокируем запись на уровне БД до конца транзакции
        $submission = \App\Models\Submission::where('id', $submission->id)->lockForUpdate()->first();

        $now = now();
        $expired = !$submission->lock_expires_at || $submission->lock_expires_at->isPast();

        if ($expired || $submission->locked_by === auth()->id()) {
            // лок свободен или мой — ставим себе
            $submission->locked_by = auth()->id();
            $submission->lock_expires_at = $now->copy()->addHour();
            $submission->save();
        } else {
            // чужой активный лок → выбрасываем 403
            abort(403, 'Эта работа уже проверяется другим куратором.');
        }
    });

        $homework = $submission->homework;
$tasksRaw = $homework->tasks ?? [];
if (is_string($tasksRaw)) {
    $dec = json_decode($tasksRaw, true);
    $tasksRaw = is_array($dec) ? $dec : [];
}

// Соберём список возможных task_id из JSON (id или task_id)
$taskIds = [];
foreach ($tasksRaw as $t) {
    if (is_array($t)) {
        $tid = $t['id'] ?? $t['task_id'] ?? null;
    } elseif (is_object($t)) {
        $tid = $t->id ?? $t->task_id ?? null;
    } else {
        $tid = null;
    }
    if ($tid !== null && is_numeric($tid)) {
        $taskIds[] = (int) $tid;
    }
}
$taskIds = array_values(array_unique($taskIds));

// Разовый запрос к БД по всем id. Критерии больше не колонки на Task —
// подтягиваются через resolved_criteria/resolvedCriteriaRecord() (общие
// на пару категория+номер, см. TaskCriteria).
$tasksFromDb = \App\Models\Task::query()
    ->select(['id', 'category_id', 'number', 'criteria_override'])
    ->whereIn('id', $taskIds)
    ->get()
    ->keyBy('id');

// Нормализатор критериев: текст/JSON/«лес бэкслешей»
$normalizeCriteria = function ($raw) {
    $txt = (string) ($raw ?? '');
    if ($txt === '') return '';
    $decoded = json_decode($txt, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        // попробуем разэкранировать один раз и снова распарсить
        $unescaped = preg_replace('/\\\\{2,}/', '\\', trim($txt, "\" \t\n\r\0\x0B"));
        $decoded = json_decode($unescaped, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $txt = $unescaped;
        }
    }
    if (is_array($decoded)) {
        $lines = [];
        if (array_is_list($decoded)) {
            foreach ($decoded as $v) $lines[] = is_array($v) ? implode(' ', $v) : (string) $v;
        } else {
            foreach ($decoded as $k => $v) {
                $prefix = is_string($k) && $k !== '' ? ($k . ': ') : '';
                $lines[] = $prefix . (is_array($v) ? implode(' ', $v) : (string) $v);
            }
        }
        return implode("\n", array_filter(array_map('trim', $lines)));
    }
    return $txt;
};

// Соберём «карту» критериев по taskId: сначала берём из JSON, если пусто — из БД
$criteriaByTaskId = [];
$commentByTaskId  = [];

foreach ($tasksRaw as $i => $t) {
    $obj = is_array($t) ? (object) $t : (is_object($t) ? $t : (object)[]);
    $tid = $obj->id ?? $obj->task_id ?? ("t_manual_$i"); // может быть псевдо-id

    // Кандидаты на критерии из JSON
    $candidates = [
        $obj->criteria ?? null,
        $obj->rubric ?? null,
        $obj->rules ?? null,
    ];
    $criteria = '';
    foreach ($candidates as $cand) {
        if (!empty($cand)) { $criteria = (string) $cand; break; }
    }

    // Если пусто и есть числовой id — фоллбек к БД
    if ($criteria === '') {
        $numericId = $obj->id ?? $obj->task_id ?? null;
        if ($numericId !== null && is_numeric($numericId) && $tasksFromDb->has((int) $numericId)) {
            $criteria = (string) ($tasksFromDb[(int)$numericId]->resolved_criteria ?? '');
        }
    }

    $criteriaByTaskId[(string)$tid] = $normalizeCriteria($criteria);

    // Аналогично комментарий для проверяющего
    $comment = '';
    foreach ([
        $obj->comment ?? null,
        $obj->mentor_comment ?? null,
        $obj->review_comment ?? null,
        $obj->notes ?? null,
        $obj->tips ?? null,
    ] as $cand) {
        if (!empty($cand)) { $comment = (string) $cand; break; }
    }
    if ($comment === '') {
        $numericId = $obj->id ?? $obj->task_id ?? null;
        if ($numericId !== null && is_numeric($numericId) && $tasksFromDb->has((int) $numericId)) {
            $comment = (string) ($tasksFromDb[(int)$numericId]->resolvedCriteriaRecord()?->comment ?? '');
        }
    }
    $commentByTaskId[(string)$tid] = trim($comment);
}
        return view('mentor.submissions.show', ['submission' => $submission]);
    }

    public function update(Request $request, Submission $submission)
    {
        $this->authorize('update', $submission);

        $data = $request->validate([
            'score'   => 'nullable|integer|min:0|max:100',
            'comment' => 'nullable|string',
            'status'  => 'required|in:submitted,checked',
        ]);

        $submission->update($data);

        return back()->with('success', 'Оценка сохранена.');
    }

    /**
     * Удалить попытку сдачи домашки целиком — только админ. Нет отдельных
     * дочерних таблиц (ответы/результаты/AI-черновики лежат прямо в JSON-
     * колонках самого submission), так что обычный delete() ничего не
     * оставляет висеть — ни блокировок, ни сирот.
     */
    public function destroy(Request $request, Submission $submission)
    {
        abort_unless($request->user()->isAdmin(), 403, 'Удалять попытки может только администратор.');

        $submission->delete();

        return redirect()->route('mentor.submissions.index')->with('success', 'Попытка удалена.');
    }
}
