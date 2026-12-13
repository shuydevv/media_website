<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\CultureItem;
use App\Models\CultureReport;
use App\Models\CultureSession;
use App\Models\UserCulture;
use App\Service\Culture\CultureTaskBuilder as Task;
use App\Service\Culture\CultureTrainer;
use App\Service\FishFoodService;
use DomainException;
use Illuminate\Http\Request;

/**
 * Тренажёр культуры: главная, экскурсия и повторение по шагам, «Мой музей».
 * Устроен как PersonTrainerController; правила — в App\Service\Culture\CultureTrainer.
 *
 * Правильные ответы в страницу до ответа не попадают: клиент отправляет
 * номера вариантов, сервер сверяет с заданием в состоянии сессии.
 */
class CultureTrainerController extends Controller
{
    public const LETTERS = ['А', 'Б', 'В', 'Г', 'Д', 'Е'];

    public function __construct(private CultureTrainer $trainer, private FishFoodService $fish)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $overview = $this->trainer->overview($user);
        $halls = $this->trainer->halls($user);
        $progress = UserCulture::where('user_id', $user->id)->get()->keyBy('culture_item_id');

        return view('student.culture.index', [
            'overview' => $overview,
            'halls' => $halls,
            'openLevel' => $this->trainer->openLevel($user),
            'learnedTotal' => $progress->count(),
            'total' => array_sum(array_column($halls, 'total')),
            'cormBalance' => (int) $user->fish_corm_balance,
            'weakItems' => CultureItem::active()->whereIn('id', $progress->filter(fn ($r) => $r->last_failed)->keys())->orderBy('sort_order')->get(),
        ]);
    }

    public function start(Request $request, string $kind)
    {
        // Залы экскурсии — галочки на главной (halls[]); ничего не отмечено —
        // Муза собирает экскурсию из всех залов. Чужие номера отбрасываются.
        $halls = array_values(array_unique(array_filter(
            array_map('intval', (array) $request->input('halls', [])),
            fn (int $n) => array_key_exists($n, config('culture.halls')),
        )));

        try {
            $session = $this->trainer->start($request->user(), $kind, $halls);
        } catch (DomainException $e) {
            return redirect()->route('student.culture.index');
        }

        return redirect()->route('student.culture.session', $session);
    }

    public function show(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);

        return view('student.culture.session', $this->screen($request, $this->trainer->prepare($cultureSession)));
    }

    public function card(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);

        return $this->respond($request, $this->trainer->card($cultureSession));
    }

    public function choose(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);

        return $this->respond($request, $this->trainer->choose($cultureSession, (int) $request->input('choice', -1)));
    }

    public function pick(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);
        $picked = array_slice((array) $request->input('picked', []), 0, 8);

        return $this->respond($request, $this->trainer->pick($cultureSession, $picked));
    }

    public function match(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);

        return $this->respond($request, $this->trainer->match($cultureSession, mb_substr((string) $request->input('answer', ''), 0, 10)));
    }

    public function next(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);

        return $this->respond($request, $this->trainer->next($cultureSession));
    }

    /** «Сообщить об ошибке»: задание прикрепляется целиком, как его видел ученик. */
    public function report(Request $request, CultureSession $cultureSession)
    {
        $this->own($request, $cultureSession);
        $data = $request->validate(['comment' => ['nullable', 'string', 'max:500']]);

        $current = $cultureSession->state['current'] ?? null;
        $itemId = ($current['type'] ?? null) === 'match' ? ($current['rows'][0] ?? null) : ($current['item_id'] ?? null);
        if ($current && $itemId && ($current['type'] ?? null) !== 'card') {
            CultureReport::create([
                'user_id' => $request->user()->id,
                'culture_item_id' => $itemId,
                'task' => $current['type'],
                'payload' => $current,
                'comment' => $data['comment'] ?? null,
            ]);
        }

        if ($request->header('HX-Request') === 'true') {
            return response('')->header('HX-Trigger', json_encode(['toast' => ['message' => 'Спасибо, передали']]));
        }

        return redirect()->route('student.culture.session', $cultureSession);
    }

    /**
     * «Мой музей»: залы по эпохам, в зале — рамки по числу экспонатов.
     * Открытые — с картинкой (или табличкой) и подписью, неоткрытые — пустая
     * рамка с «?»: ответов это не выдаёт.
     */
    public function museum(Request $request)
    {
        $user = $request->user();
        $halls = $this->trainer->halls($user);
        $hall = (int) $request->query('hall', $this->firstOpenHall($halls));
        abort_unless(isset($halls[$hall]), 404);

        return view('student.culture.museum', [
            'halls' => $halls,
            'hall' => $hall,
            'items' => CultureItem::active()->where('hall', $hall)->orderBy('year')->orderBy('sort_order')->get(),
            'progress' => UserCulture::where('user_id', $user->id)->get()->keyBy('culture_item_id'),
            'learnedTotal' => array_sum(array_column($halls, 'learned')),
            'total' => array_sum(array_column($halls, 'total')),
        ]);
    }

    /** Карточка открытого экспоната — из музея и итога сессии. */
    public function item(Request $request, CultureItem $cultureItem)
    {
        $row = UserCulture::where('user_id', $request->user()->id)->where('culture_item_id', $cultureItem->id)->first();
        abort_if(!$cultureItem->is_active || !$row, 404);

        return view('student.culture.show', [
            'item' => $cultureItem,
            'row' => $row,
            'hallTitle' => config('culture.halls')[$cultureItem->hall]['title'] ?? '',
            'maxStep' => count(config('culture.intervals')),
        ]);
    }

    private function firstOpenHall(array $halls): int
    {
        foreach ($halls as $n => $hall) {
            if ($hall['learned'] > 0) {
                return $n;
            }
        }

        return 0;
    }

    private function own(Request $request, CultureSession $session): void
    {
        abort_if((int) $session->user_id !== (int) $request->user()->id, 404);
    }

    private function respond(Request $request, CultureSession $session)
    {
        if ($request->header('HX-Request') !== 'true') {
            return redirect()->route('student.culture.session', $session);
        }

        return view('student.culture.partials.region', $this->screen($request, $session));
    }

    /*
    |--------------------------------------------------------------------------
    | Экран шага
    |--------------------------------------------------------------------------
    */

    private function screen(Request $request, CultureSession $session): array
    {
        $state = $session->state;
        $current = $state['current'] ?? null;
        $hallTitle = $session->hall !== null ? (config('culture.halls')[$session->hall]['title'] ?? '') : null;
        $data = [
            'session' => $session,
            'kindLabel' => $session->kind === CultureSession::KIND_LEARN ? 'Экскурсия · '.($hallTitle ?? 'разные залы') : 'Повторение',
            'mascot' => $this->mascotData($request),
            'flash' => $state['flash'] ?? null,
        ];

        if ($session->finished_at || $current === null) {
            return $data + ['step' => 'result'] + $this->resultData($request, $session);
        }

        $view = clone $session;
        $view->state = $state;
        $done = $this->trainer->doneCount($view);
        $total = max(1, $this->trainer->totalCount($view));

        $data += [
            'current' => $current,
            'combo' => (int) ($state['combo'] ?? 0),
            'cardKey' => (int) ($state['n'] ?? 0),
            'stackDepth' => max(0, min(2, count($state['queue']) - 1)),
            'say' => null,
            'autoNext' => null,
            'progressLabel' => ($session->kind === CultureSession::KIND_LEARN ? 'Открыто' : 'Пройдено')." {$done} из {$total}",
            'percent' => (int) round($done / $total * 100),
            'missed' => false,
        ];

        if ($current['type'] === 'match') {
            return $this->matchScreen($data, $current, $state);
        }

        $item = CultureItem::find($current['item_id']);
        $data['item'] = $item;

        if ($current['type'] === 'card') {
            // Сколько карточек до «экзамена смотрителя» — чтобы подписать кнопку.
            $cardsLeft = count(array_filter($state['queue'], fn ($e) => $e['s'] === 'card'));

            return $data + ['step' => 'card', 'cardsLeft' => $cardsLeft, 'cardNo' => count($state['items'] ?? []) - $cardsLeft + 1, 'cardsTotal' => count($state['items'] ?? [])];
        }

        $answer = $current['answer'];
        $answered = $answer !== null;
        $correct = (bool) ($answer['correct'] ?? false);
        $data['answered'] = $answered;
        $data['correct'] = $correct;
        $data['missed'] = $answered && !$correct;
        // Автоперехода нет и после верного ответа (решение автора 09.12.2026):
        // в культуре после ответа хочется рассмотреть картинку и дочитать.
        $data['autoNext'] = null;
        $data['step'] = $current['type'];

        if (in_array($current['type'], [Task::WHAT, Task::WHO, Task::ODD, Task::PEERS], true)) {
            $models = CultureItem::whereIn('id', $current['options'])->get()->keyBy('id');
            $data['options'] = array_map(fn ($id) => $models[$id] ?? null, $current['options']);
        }

        $right = fn () => $this->say('right', true, [], $state);
        $data['say'] = match ($current['type']) {
            Task::WHAT => $answered ? ($correct ? $right() : $this->say('wrong', false, ['title' => $item->title])) : null,
            Task::WHO => $answered ? ($correct ? $right() : $this->say('who_wrong', false)) : null,
            Task::STYLE => $answered ? ($correct ? $right() : $this->say('style_wrong', false)) : null,
            Task::ODD => $answered ? ($correct ? $this->say('odd_right', true, [], $state) : $this->say('odd_wrong', false)) : null,
            Task::JUDGE, Task::PEERS => $answered ? ($correct ? $this->say('multi_right', true, [], $state) : $this->say('multi_wrong', false)) : null,
            default => null,
        };

        if (in_array($current['type'], [Task::WHAT, Task::WHO, Task::ODD], true)) {
            $data['correctIndex'] = $answered ? array_search((int) $item->id, array_map('intval', $current['options']), true) : null;
            $data['chosenIndex'] = $answer['choice'] ?? null;
        }
        if ($current['type'] === Task::STYLE) {
            $data['correctIndex'] = $answered ? array_search($item->style_group, $current['options'], true) : null;
            $data['chosenIndex'] = $answer['choice'] ?? null;
            // Подсказка — после любого ответа (решение автора 09.12.2026): и при верном
            // закрепляет, по каким признакам узнаётся стиль.
            $data['hint'] = $answered ? $this->styleHint($item->kind, $item->style_group) : null;
            $data['hintExample'] = $answered ? $this->styleExample($item->kind, $item->style_group, $item) : null;
        }
        if ($current['type'] === Task::PEERS) {
            $data['picked'] = $answer['picked'] ?? [];
            $data['right'] = $answered ? array_map('intval', $current['right']) : [];
            $data['century'] = Task::roman((int) $current['century']);
        }
        if ($current['type'] === Task::JUDGE) {
            $data['statements'] = $current['statements'];
            $data['picked'] = $answer['picked'] ?? [];
        }

        return $data;
    }

    private function matchScreen(array $data, array $current, array $state): array
    {
        $models = CultureItem::whereIn('id', array_merge($current['rows'], $current['options']))->get()->keyBy('id');
        $result = $current['result'];
        $isAuthor = $current['mode'] === 'author';
        $optionText = fn (CultureItem $i) => $isAuthor ? $i->author : $i->fact;

        $rows = [];
        foreach ($current['rows'] as $i => $id) {
            $rightDigit = array_search((int) $id, array_map('intval', $current['options']), true) + 1;
            $rows[] = [
                'letter' => self::LETTERS[$i],
                'text' => $models[$id]->title,
                'ok' => $result['ok'][$i] ?? null,
                'chosen' => $result ? (int) ($result['answer'][$i] ?? 0) : null,
                'right' => $result ? $rightDigit : null,
            ];
        }

        $say = null;
        $okCount = $result ? count(array_filter($result['ok'])) : 0;
        if ($result) {
            $say = match (true) {
                $okCount === count($rows) => $this->say('match_perfect', true, ['count' => $okCount], $state),
                $okCount > 0 => $this->say('match_partial', false, ['count' => $okCount]),
                default => $this->say('match_wrong', false),
            };
        }

        return [
            'say' => $say,
            'autoNext' => null,
            'missed' => $result && $okCount < count($rows),
        ] + $data + [
            'step' => 'match',
            'rows' => $rows,
            'options' => array_map(fn ($id) => $optionText($models[$id]), $current['options']),
            'matchedIds' => array_map('intval', $current['rows']),
            'optionIds' => array_map('intval', $current['options']),
            'isAuthor' => $isAuthor,
            'result' => $result,
        ];
    }

    /** Текст подсказки стиля — docs/culture/styles.json (тексты согласует автор). */
    private function styleHint(string $kind, ?string $group): ?string
    {
        return $this->styleHints()[$kind.'|'.$group]['text'] ?? null;
    }

    /**
     * Экспонат из «Пример: …» подсказки — миниатюра под ней (id в styles.json
     * пишет build.py; есть только у архитектуры и живописи). Сам экспонат
     * задания не показываем — его картинка и так на экране.
     */
    private function styleExample(string $kind, ?string $group, CultureItem $current): ?CultureItem
    {
        $slug = $this->styleHints()[$kind.'|'.$group]['example'] ?? null;
        if (!$slug || $slug === $current->slug) {
            return null;
        }
        $item = CultureItem::active()->where('slug', $slug)->first();

        return $item && $item->image_path ? $item : null;
    }

    private function styleHints(): array
    {
        static $hints = null;
        if ($hints === null) {
            $data = json_decode((string) @file_get_contents(base_path('docs/culture/styles.json')), true) ?: [];
            $hints = [];
            foreach ($data['hints'] ?? [] as $hint) {
                $hints[$hint['kind'].'|'.$hint['group']] = $hint;
            }
        }

        return $hints;
    }

    /** Реплика Музы, фразы — config('culture.phrases'). */
    private function say(string $situation, bool $ok, array $vars = [], ?array $state = null): array
    {
        $pool = config("culture.phrases.{$situation}", []);
        $combo = (int) ($state['combo'] ?? 0);
        if ($ok && $state !== null && config("culture.phrases.combo.{$combo}")) {
            $pool = config("culture.phrases.combo.{$combo}");
        }

        $last = session('culture.last_phrase');
        $fresh = array_values(array_filter($pool, fn (string $phrase) => $phrase !== $last));
        $phrase = $fresh ? $fresh[array_rand($fresh)] : ($pool[0] ?? '');
        session(['culture.last_phrase' => $phrase]);

        return ['ok' => $ok, 'text' => strtr($phrase, [
            ':title' => trim((string) ($vars['title'] ?? ''), '«»'),
            ':count' => (string) ($vars['count'] ?? ''),
        ])];
    }

    /** Муза-медуза (config culture.mascot); без него — рыба ученика. */
    private function mascotData(Request $request): array
    {
        if ($own = config('culture.mascot')) {
            return array_map(fn (string $path) => asset($path), $own);
        }

        $user = $request->user();
        $level = $this->fish->levelFor((int) $user->fish_total_fed);

        return [
            'default' => $this->fish->mascotImageUrl($level, 'default', $user->fish_career),
            'correct' => $this->fish->mascotImageUrl($level, 'correct', $user->fish_career),
            'thinking' => $this->fish->mascotImageUrl($level, 'partly_correct', $user->fish_career),
            'eating' => $this->fish->mascotImageUrl($level, 'eating', $user->fish_career),
        ];
    }

    private function resultData(Request $request, CultureSession $session): array
    {
        $user = $request->user();
        $state = $session->state;
        $first = $state['first'] ?? [];
        $ids = $session->kind === CultureSession::KIND_LEARN ? ($state['items'] ?? []) : array_map('intval', array_keys($first));

        $models = CultureItem::whereIn('id', $ids)->get()->keyBy('id');
        $dots = [];
        foreach ($ids as $id) {
            if ($models->has($id)) {
                $dots[] = ['title' => $models[$id]->title, 'ok' => ($first[$id] ?? true) !== false];
            }
        }
        $failedIds = array_values(array_filter($ids, fn ($id) => ($first[$id] ?? true) === false));

        $say = match (true) {
            $failedIds === [] => 'result_perfect',
            (int) $session->corm_awarded > 0 => 'result_good',
            default => 'result_hard',
        };
        $match = $state['match'] ?? [];

        return [
            'resultSay' => $this->say($say, $failedIds === []),
            'dots' => $dots,
            'okCount' => count(array_filter($dots, fn ($d) => $d['ok'])),
            'opened' => $session->kind === CultureSession::KIND_LEARN ? CultureItem::whereIn('id', $ids)->orderBy('sort_order')->get() : collect(),
            'failedItems' => CultureItem::whereIn('id', $failedIds)->orderBy('sort_order')->get(),
            'matchOk' => array_sum(array_column($match, 'ok')),
            'matchOf' => array_sum(array_column($match, 'of')),
            'dueTomorrow' => $this->trainer->dueTomorrow($user),
            'nextReview' => $this->trainer->nextReview($user, now()->addDay()->toDateString()),
            'cormBalance' => (int) $user->fresh()->fish_corm_balance,
        ];
    }
}
