<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Task;
use App\Models\TaskAttempt;
use App\Service\FishFoodService;
use App\Service\Homework\AutoGrader;
use App\Support\Exam;
use Illuminate\Http\Request;

/**
 * Самостоятельное прорешивание банка заданий в личном кабинете — тот же
 * интерфейс, что и в домашке: авто-проверяемые задания показывают верно/
 * неверно (через тот же AutoGrader, что и SubmissionController), задания с
 * ручной проверкой сразу отдают образцовый ответ и комментарий — без
 * очереди на проверку куратором (это не домашка, а самопроверка).
 */
class TaskPracticeController extends Controller
{
    public function index(Request $request)
    {
        // Только банк экзаменов ученика: ученик ОГЭ не видит задания ЕГЭ и наоборот.
        $mine = Category::whereIn('exam', Exam::forUser($request->user()));
        $q = Task::query()->whereNotNull('type')->with('category')
            ->where(fn ($w) => $w->whereNull('category_id')->orWhereIn('category_id', (clone $mine)->select('id')));

        if ($cid = $request->get('category_id')) {
            $q->where('category_id', (int) $cid);
        }
        // Точное совпадение: с LIKE «1» находил и 10–19, и 21.
        if ($n = trim((string) $request->get('number'))) {
            $q->where('number', $n);
        }

        $tasks = $q->orderByDesc('id')->paginate(20)->withQueryString();
        $categories = $mine->orderBy('title')->get(['id', 'title']);

        $userId = $request->user()->id;
        $attemptedTaskIds = TaskAttempt::where('user_id', $userId)
            ->whereIn('task_id', $tasks->pluck('id'))
            ->pluck('status', 'task_id');

        return view('student.tasks.index', [
            'tasks' => $tasks,
            'categories' => $categories,
            'filters' => $request->only(['category_id', 'number']),
            'attemptedTaskIds' => $attemptedTaskIds,
        ]);
    }

    private function guard(Request $request, Task $task): void
    {
        abort_if(!$task->type, 404);
        // Задание чужого экзамена — как будто его нет.
        abort_if($task->category && !Exam::allows($request->user(), Exam::ofCategory($task->category)), 404);
    }

    public function show(Request $request, Task $task)
    {
        $this->guard($request, $task);

        $lastAttempt = TaskAttempt::where('task_id', $task->id)
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        return view('student.tasks.practice', [
            'task' => $task,
            'result' => null,
            'revealed' => false,
            'lastAttempt' => $lastAttempt,
        ]);
    }

    public function check(Request $request, Task $task)
    {
        $this->guard($request, $task);

        $data = $request->validate(['answer' => 'nullable|string']);
        $answer = $data['answer'] ?? null;

        $revealed = false;
        $result = null;

        if ($task->isAutoGradable()) {
            $result = app(AutoGrader::class)->scoreOne($task, $answer);

            // Корм = балл, как и везде (см. FishFoodService::syncTaskCorm()),
            // но тут одно и то же задание можно решать сколько угодно раз
            // (TaskAttempt — новая строка на каждую попытку, а не одна
            // перезаписываемая, как per_task_results в домашке), поэтому
            // платим только за улучшение личного рекорда по этому заданию —
            // иначе можно было бы бесконечно фармить корм, отвечая на один и
            // тот же лёгкий вопрос по кругу.
            $previousBest = (int) (TaskAttempt::where('task_id', $task->id)
                ->where('user_id', $request->user()->id)
                ->max('score') ?? 0);

            $newScore = (int) $result['score'];

            // syncTaskCorm() применяет дельту как есть (score - fish_awarded)
            // без ограничения снизу — раньше это вызывалось всегда, и
            // худшая, чем прежде, попытка (delta < 0) реально отнимала уже
            // заработанный корм, хотя комментарий обещал платить только за
            // улучшение рекорда. Вызываем только когда есть чем награждать.
            if ($newScore > $previousBest) {
                // Первая часть: корм только за полностью верный ответ, поэтому
                // «уже начислено» — part1_task_max, если рекорд был на максимум.
                $max = (int) $result['max'];
                $fishRow = [
                    'score' => $newScore,
                    'max' => $max,
                    'fish_awarded' => $previousBest >= $max ? (int) config('fish.corm.part1_task_max', 1) : 0,
                ];
                app(FishFoodService::class)->syncTaskCorm($request->user(), $fishRow, part1: true);
            }

            TaskAttempt::create([
                'task_id' => $task->id,
                'user_id' => $request->user()->id,
                'answer'  => $answer,
                'status'  => $result['status'],
                'score'   => $result['score'],
            ]);
        } else {
            // Ручная проверка в самостоятельном прорешивании не идёт к
            // куратору — сразу показываем образцовый ответ и комментарий.
            $revealed = true;
            TaskAttempt::create([
                'task_id' => $task->id,
                'user_id' => $request->user()->id,
                'answer'  => $answer,
                'status'  => null,
                'score'   => null,
            ]);
        }

        $lastAttempt = TaskAttempt::where('task_id', $task->id)
            ->where('user_id', $request->user()->id)
            ->latest('id')
            ->first();

        return view('student.tasks.practice', [
            'task' => $task,
            'result' => $result,
            'revealed' => $revealed,
            'checkAnswer' => $answer,
            'lastAttempt' => $lastAttempt,
        ]);
    }
}
