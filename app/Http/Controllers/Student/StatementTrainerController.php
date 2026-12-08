<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Statement;
use App\Models\StatementReport;
use App\Models\StatementSession;
use App\Service\Statements\StatementSubject;
use App\Service\Statements\StatementTrainer;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Тренажёр «Верные суждения». Главная — выбор блоков, сессия — одна
 * страница со скриптом: карточки приходят с разметкой, ответы — JSON
 * (answer), разбор и итог считает сервер.
 *
 * Станций две — обществознание и история (StatementSubject): одни и те же
 * действия, предмет приходит из маршрута (defaults 'subject' в web.php).
 */
class StatementTrainerController extends Controller
{
    public function __construct(private StatementTrainer $trainer)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $trainer = $this->trainer($request);

        return view('student.statements.index', [
            'overview' => $trainer->overview($user),
            'cormBalance' => (int) $user->fish_corm_balance,
            'station' => $this->station($trainer),
            'size' => $trainer->sessionSize($user),
        ]);
    }

    public function start(Request $request)
    {
        $trainer = $this->trainer($request);
        $subject = $trainer->subject();
        $data = $request->validate([
            'blocks' => ['required', 'array', 'min:1'],
            'blocks.*' => ['string', Rule::in(array_map('strval', array_keys($trainer->blocks())))],
        ], [
            'blocks.required' => StatementSubject::get($subject, 'pick_required'),
        ]);

        $session = $trainer->start($request->user(), $data['blocks']);
        if (! $session) {
            return redirect()->route(StatementSubject::route($subject, 'index'))
                ->with('statements_empty', $trainer->phrases()['empty']);
        }

        return redirect()->route(StatementSubject::route($subject, 'session'), $session);
    }

    public function mistakes(Request $request, StatementSession $statementSession)
    {
        $this->own($request, $statementSession);
        $trainer = $this->trainer($request);
        $session = $trainer->startMistakes($request->user(), $statementSession);

        return $session
            ? redirect()->route(StatementSubject::route($trainer->subject(), 'session'), $session)
            : redirect()->route(StatementSubject::route($trainer->subject(), 'index'));
    }

    public function show(Request $request, StatementSession $statementSession)
    {
        $this->own($request, $statementSession);
        $trainer = $this->trainer($request);
        $subject = $trainer->subject();
        if ($statementSession->status === StatementSession::ABANDONED) {
            return redirect()->route(StatementSubject::route($subject, 'index'));
        }

        $characters = [];
        foreach (array_keys(config('statements.characters')) as $key) {
            $c = config('diagnostic.characters.'.$key);
            $characters[$key] = [
                'name' => $c['name'],
                'emoji' => $c['emoji'],
                'color' => $c['color'],
                'avatar' => $c['avatar'] ? asset($c['avatar']) : null,
            ];
        }

        return view('student.statements.session', [
            'session' => $statementSession,
            'station' => $this->station($trainer),
            'boot' => [
                'answerUrl' => route(StatementSubject::route($subject, 'session.answer'), $statementSession),
                'reportUrl' => route(StatementSubject::route($subject, 'session.report'), $statementSession),
                'mistakesUrl' => route(StatementSubject::route($subject, 'mistakes'), $statementSession),
                'startUrl' => route(StatementSubject::route($subject, 'start')),
                'indexUrl' => route(StatementSubject::route($subject, 'index')),
                'hallUrl' => route('student.trainers.index', ['hall' => StatementSubject::get($subject, 'hall')]),
                'kind' => $statementSession->kind,
                'blocks' => $statementSession->blocks,
                'blockTitles' => $trainer->blocks(),
                'position' => (int) $statementSession->position,
                'total' => (int) $statementSession->total,
                'cards' => $trainer->cards($statementSession),
                'characters' => $characters,
                'shark' => asset('img/diagnostic/shark'),
                'foodIcon' => $request->user()->fish_food_icon_url,
                'correctionLabel' => $trainer->phrases()['correction'],
                'mistakesReturn' => $trainer->phrases()['mistakes_return'],
                'summary' => $statementSession->isFinished() ? $trainer->summary($statementSession) : null,
            ],
        ]);
    }

    public function answer(Request $request, StatementSession $statementSession)
    {
        $this->own($request, $statementSession);
        $data = $request->validate([
            'position' => ['required', 'integer', 'min:0'],
            'answer' => ['required', Rule::in(StatementTrainer::ANSWERS)],
            'ms' => ['nullable', 'integer', 'min:0'],
        ]);

        $result = $this->trainer($request)->answer(
            $statementSession,
            (int) $data['position'],
            $data['answer'],
            isset($data['ms']) ? (int) $data['ms'] : null
        );

        // Позиция не текущая: страница открыта в двух вкладках или устарела.
        if ($result === null) {
            return response()->json(['stale' => true], 409);
        }

        return response()->json($result);
    }

    public function report(Request $request, StatementSession $statementSession)
    {
        $this->own($request, $statementSession);
        $data = $request->validate([
            'statement_id' => ['required', 'integer'],
            'message' => ['nullable', 'string', 'max:1000'],
        ]);

        // Жаловаться можно только на карточку из своей сессии.
        abort_unless(in_array((int) $data['statement_id'], array_map('intval', array_column($statementSession->items, 'id')), true), 422);

        StatementReport::create([
            'user_id' => $request->user()->id,
            'statement_id' => Statement::findOrFail($data['statement_id'])->id,
            'message' => $data['message'] ?? null,
        ]);

        return response()->json(['ok' => true]);
    }

    /** Чужой раунд или раунд другой станции — как будто его нет. */
    private function own(Request $request, StatementSession $session): void
    {
        abort_unless((int) $session->user_id === (int) $request->user()->id, 404);
        abort_unless($session->subject === $this->trainer($request)->subject(), 404);
    }

    private function trainer(Request $request): StatementTrainer
    {
        return $this->trainer->forSubject((string) ($request->route('subject') ?? StatementSubject::SOCIAL));
    }

    /** Что отличает станцию на страницах: адреса, зал, подписи плиток. */
    private function station(StatementTrainer $trainer): array
    {
        $subject = $trainer->subject();

        return [
            'subject' => $subject,
            'route' => StatementSubject::get($subject, 'route'),
            'hall' => StatementSubject::get($subject, 'hall'),
            'phrases' => $trainer->phrases(),
            'emoji' => StatementSubject::get($subject, 'block_emoji', []),
            'pick_all' => StatementSubject::get($subject, 'pick_all'),
            'pick_none' => StatementSubject::get($subject, 'pick_none'),
            'import' => 'php artisan statements:import'.($subject === StatementSubject::SOCIAL ? '' : ' --subject='.$subject),
        ];
    }
}
