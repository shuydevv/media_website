<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LibraryBook;
use App\Models\Task;
use App\Models\TaskReport;
use App\Models\TaskReview;
use App\Models\TaskRound;
use App\Service\Bank\TaskSubject;
use App\Service\Bank\TaskTrainer;
use App\Service\Bank\WrittenPractice;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Станция «Задания» (docs/bank/Задания — механика.md). Главная — выбор
 * части, номеров и блоков; раунд первой части — одна страница со скриптом
 * (ответы — JSON, проверку и разбор считает сервер); подход второй части —
 * страница с ответом, сверкой с образцом и отправкой куратору.
 */
class TaskStationController extends Controller
{
    private string $subject = TaskSubject::SOCIAL;

    /** Предмет станции — из маршрута (defaults 'subject' в web.php). */
    public function __construct(private TaskTrainer $trainer, private WrittenPractice $written, Request $request)
    {
        $this->subject = TaskSubject::check((string) ($request->route('subject') ?? TaskSubject::SOCIAL));
        $this->trainer = $trainer->forSubject($this->subject);
        $this->written = $written->forSubject($this->subject);
    }

    private function to(string $name, mixed $params = []): string
    {
        return route(TaskSubject::route($this->subject, $name), $params);
    }

    /** Блоки предмета строками: ключи периодов '1'…'8' PHP хранит числами. */
    private function blockKeys(): array
    {
        return array_map('strval', array_keys(TaskSubject::blocks($this->subject)));
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $written = $this->written->overview($user);
        $part = $request->query('part') === '2' ? 2 : 1;

        return view('student.ege.index', [
            'subject' => $this->subject,
            'part' => $part,
            'overview' => $this->trainer->overview($user),
            'written' => $written,
            'cormBalance' => (int) $user->fish_corm_balance,
            'blocks' => TaskSubject::blocks($this->subject),
            'blockEmoji' => TaskSubject::blockEmoji($this->subject),
            'texts' => TaskSubject::texts($this->subject),
        ]);
    }

    /*
    |--------------------------------------------------------------------------
    | Часть 1
    |--------------------------------------------------------------------------
    */

    public function start(Request $request)
    {
        $data = $request->validate([
            'numbers' => ['required_without:blocks', 'array', 'min:1'],
            'numbers.*' => ['integer', Rule::in(TaskSubject::part1($this->subject))],
            'blocks' => ['nullable', 'array'],
            'blocks.*' => ['string', Rule::in($this->blockKeys())],
        ], ['numbers.required_without' => TaskSubject::texts($this->subject)['start_empty']]);

        // Либо номера, либо блоки: выбран блок — номера все (1–16).
        $blocks = $data['blocks'] ?? [];
        $numbers = $blocks ? TaskSubject::part1($this->subject) : $data['numbers'];

        $round = $this->trainer->start($request->user(), $numbers, $blocks);
        if (! $round) {
            return redirect()->to($this->to('index'))->with('ege_empty', config('task_trainer.texts.none_found'));
        }

        return redirect()->to($this->to('round', $round));
    }

    public function round(Request $request, TaskRound $taskRound)
    {
        $this->own($request, $taskRound->user_id, $taskRound->subject);
        if ($taskRound->status === TaskRound::ABANDONED) {
            return redirect()->to($this->to('index'));
        }

        // Финал книги библиотеки идёт на этом же экране, но «назад» — в книгу.
        $book = $taskRound->kind === TaskRound::KIND_BOOK ? LibraryBook::find($taskRound->library_book_id) : null;

        return view('student.ege.round', [
            'subject' => $this->subject,
            'round' => $taskRound,
            'bookUrl' => $book ? route('student.library.book', $book) : null,
            'boot' => [
                'answerUrl' => $this->to('round.answer', $taskRound),
                'reportUrl' => $this->to('report'),
                'mistakesUrl' => $this->to('mistakes', $taskRound),
                'startUrl' => $this->to('start'),
                'indexUrl' => $this->to('index'),
                'hallUrl' => route('student.trainers.index', ['hall' => TaskSubject::get($this->subject, 'hall')]),
                'kind' => $taskRound->kind,
                // Тексты финала книги — только в раунде книги: в скрипте
                // обычного раунда о библиотеке ни слова (её может не быть, FEATURE_LIBRARY).
                'book' => $book ? [
                    'url' => route('student.library.book', $book),
                    'finalUrl' => route('student.library.final', $book),
                    'tag' => 'Финал: '.$book->title,
                    'passed' => 'Финал сдан — корешок книги золотой',
                    'failed' => 'Для золотого корешка нужно '.(int) config('library.final.pass').'% баллов. Финал можно пройти ещё раз',
                    'again' => 'Пройти ещё раз',
                    'back' => 'К книге',
                ] : null,
                'numbers' => $taskRound->numbers,
                'blocks' => $taskRound->blocks,
                'position' => (int) $taskRound->position,
                'total' => (int) $taskRound->total,
                'cards' => $this->trainer->cards($taskRound),
                'pending' => $this->trainer->pendingNow($taskRound),
                'mascot' => asset('img/diagnostic/squid'),
                'mascotName' => config('task_trainer.mascot.name'),
                'foodIcon' => $request->user()->fish_food_icon_url,
                'texts' => TaskSubject::texts($this->subject),
                'combo' => config('task_trainer.mascot.combo'),
                'summary' => $taskRound->isFinished() ? $this->trainer->summary($taskRound) : null,
            ],
        ]);
    }

    public function answer(Request $request, TaskRound $taskRound)
    {
        $this->own($request, $taskRound->user_id, $taskRound->subject);
        $data = $request->validate([
            'position' => ['required', 'integer', 'min:0'],
            'answer' => ['nullable', 'string', 'max:60'],
            'ms' => ['nullable', 'integer', 'min:0'],
            'mode' => ['nullable', 'in:check,retry,reveal'],
        ]);

        $result = $this->trainer->answer($taskRound, (int) $data['position'], $data['answer'] ?? '', isset($data['ms']) ? (int) $data['ms'] : null, $data['mode'] ?? TaskTrainer::CHECK);
        if ($result === null) {
            return response()->json(['stale' => true], 409);
        }

        return response()->json($result);
    }

    public function mistakes(Request $request, TaskRound $taskRound)
    {
        $this->own($request, $taskRound->user_id, $taskRound->subject);
        $round = $this->trainer->startMistakes($request->user(), $taskRound);

        return $round
            ? redirect()->to($this->to('round', $round))
            : redirect()->to($this->to('index'));
    }

    public function report(Request $request)
    {
        $data = $request->validate([
            'task_id' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);
        $user = $request->user();
        $id = (int) $data['task_id'];

        // Жаловаться можно только на задание, которое ученику выдавали.
        $own = TaskRound::where('user_id', $user->id)->latest('id')->limit(30)->pluck('items')->flatten()->map(fn ($v) => (int) $v)->contains($id)
            || TaskReview::where('user_id', $user->id)->latest('id')->limit(30)->pluck('items')->flatten()->map(fn ($v) => (int) $v)->contains($id);
        abort_unless($own, 422);

        TaskReport::create([
            'user_id' => $user->id,
            'task_id' => Task::findOrFail($id)->id,
            'message' => $data['message'] ?? null,
        ]);

        return response()->json(['ok' => true]);
    }

    /*
    |--------------------------------------------------------------------------
    | Часть 2
    |--------------------------------------------------------------------------
    */

    public function writtenStart(Request $request)
    {
        $data = $request->validate([
            'number' => ['required', 'integer', Rule::in(TaskSubject::part2($this->subject))],
            'blocks' => ['nullable', 'array'],
            'blocks.*' => ['string', Rule::in($this->blockKeys())],
        ], ['number.required' => config('task_trainer.texts.start_part2_empty')]);

        $review = $this->written->start($request->user(), (int) $data['number'], $data['blocks'] ?? []);
        if (! $review) {
            return redirect()->to($this->to('index', ['part' => 2]))->with('ege_empty', config('task_trainer.texts.none_found'));
        }

        return redirect()->to($this->to('written', $review));
    }

    public function written(Request $request, TaskReview $taskReview)
    {
        $this->own($request, $taskReview->user_id, $taskReview->task?->subject);
        $this->written->markSeen($taskReview);
        $tasks = $taskReview->tasks();

        return view('student.ege.written', [
            'subject' => $this->subject,
            'review' => $taskReview,
            'tasks' => $tasks,
            'texts' => TaskSubject::texts($this->subject),
            'checklists' => $tasks->mapWithKeys(fn (Task $t) => [$t->id => TaskSubject::selfCheck($this->subject, (int) $t->number)]),
            'sendsLeft' => $this->written->sendsLeft($request->user()),
            'numberTitle' => TaskSubject::get($this->subject, 'numbers')[(int) $tasks->first()?->number] ?? null,
        ]);
    }

    public function writtenDraft(Request $request, TaskReview $taskReview)
    {
        $this->own($request, $taskReview->user_id, $taskReview->task?->subject);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:'.WrittenPractice::MAX_LENGTH]]);
        $this->written->saveDraft($taskReview, $data['answers'] ?? []);

        return response()->json(['ok' => true, 'status' => $taskReview->fresh()->status]);
    }

    public function writtenSelf(Request $request, TaskReview $taskReview)
    {
        $this->own($request, $taskReview->user_id, $taskReview->task?->subject);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:'.WrittenPractice::MAX_LENGTH]]);
        $this->written->selfCheck($taskReview, $data['answers'] ?? []);

        return redirect()->to($this->to('written', $taskReview));
    }

    public function writtenSend(Request $request, TaskReview $taskReview)
    {
        $this->own($request, $taskReview->user_id, $taskReview->task?->subject);
        $data = $request->validate(['answers' => ['nullable', 'array'], 'answers.*' => ['nullable', 'string', 'max:'.WrittenPractice::MAX_LENGTH]]);
        // Даже если отправка не прошла (лимит, короткий ответ) — черновик не теряем.
        $this->written->saveDraft($taskReview, $data['answers'] ?? []);
        $this->written->send($taskReview, $data['answers'] ?? []);

        return redirect()->to($this->to('written', $taskReview))->with('ege_sent', true);
    }

    public function writtenMarks(Request $request, TaskReview $taskReview)
    {
        $this->own($request, $taskReview->user_id, $taskReview->task?->subject);
        $data = $request->validate([
            'marks' => ['required', 'array'],
            'marks.*.items' => ['array'],
            'marks.*.items.*' => ['integer', 'min:0', 'max:6'],
            'marks.*.penalty' => ['nullable', 'integer', 'min:0', 'max:2'],
        ]);
        $this->written->saveMarks($taskReview, $data['marks']);
        $fresh = $taskReview->fresh();

        return response()->json(['self_score' => $fresh->self_score, 'max' => $fresh->max_score]);
    }

    /** Своё и этой станции: раунд истории по адресу обществознания не открыть. */
    private function own(Request $request, int $userId, ?string $subject): void
    {
        abort_unless($userId === (int) $request->user()->id && $subject === $this->subject, 404);
    }
}
