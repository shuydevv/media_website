<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\HistMap;
use App\Service\Maps\MapTrainer;
use DomainException;
use Illuminate\Http\Request;

/**
 * Тренажёр карт: главная (эпохи → уровни → карты), карточка карты
 * («Мой атлас»), заход в этап. Задания этапа собирает скрипт страницы из
 * данных карты (student/maps/partials/run-script); сервер проверяет, что этап
 * сейчас доступен, и записывает итог (MapTrainer::finish).
 */
class MapTrainerController extends Controller
{
    public function __construct(private MapTrainer $trainer)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $maps = $this->trainer->maps();
        $progress = $this->trainer->progress($user);
        $epochs = config('maps.epochs');

        $epoch = (int) $request->query('epoch', 0);
        if (!isset($epochs[$epoch])) {
            $epoch = (int) ($request->session()->get('maps.epoch') ?: array_key_first($epochs));
        }
        $request->session()->put('maps.epoch', $epoch);

        $epochStats = [];
        foreach ($epochs as $n => $e) {
            $items = $maps->where('epoch', $n);
            $epochStats[$n] = [
                'total' => $items->count(),
                'mastered' => $items->filter(fn ($m) => (int) optional($progress->get($m->id))->stage >= 5)->count(),
                'started' => $items->filter(fn ($m) => $progress->has($m->id))->count(),
            ];
        }

        $states = [];
        foreach ($maps->where('epoch', $epoch) as $m) {
            $states[$m->id] = $this->trainer->mapState($user, $m, $maps, $progress);
        }

        return view('student.maps.index', [
            'epochs' => $epochs,
            'epoch' => $epoch,
            'epochStats' => $epochStats,
            'levels' => $maps->where('epoch', $epoch)->groupBy('level')->sortKeys(),
            'openLevel' => $this->trainer->openLevel($maps, $progress, $epoch),
            'progress' => $progress,
            'states' => $states,
            'due' => $this->trainer->dueMaps($user),
            'overview' => $this->trainer->overview($user),
            'cormBalance' => (int) $user->fish_corm_balance,
        ]);
    }

    public function show(Request $request, HistMap $map)
    {
        abort_unless($map->is_active, 404);
        $user = $request->user();
        $maps = $this->trainer->maps();
        $progress = $this->trainer->progress($user);
        $row = $progress->get($map->id);

        return view('student.maps.show', [
            'map' => $map,
            'row' => $row,
            'state' => $this->trainer->mapState($user, $map, $maps, $progress),
            'nextStage' => $this->trainer->nextStage($row),
            'openLevel' => $this->trainer->openLevel($maps, $progress, $map->epoch),
            'newState' => $this->trainer->newState($user),
            'cormBalance' => (int) $user->fish_corm_balance,
        ]);
    }

    public function run(Request $request, HistMap $map)
    {
        abort_unless($map->is_active, 404);
        $user = $request->user();
        $maps = $this->trainer->maps();
        $progress = $this->trainer->progress($user);
        $state = $this->trainer->mapState($user, $map, $maps, $progress);
        if (!in_array($state, ['start', 'run'], true)) {
            return redirect()->route('student.maps.show', $map);
        }
        $stage = $this->trainer->nextStage($progress->get($map->id));

        return view('student.maps.run', [
            'map' => $map,
            'stage' => $stage,
            'payload' => $this->payload($map, $maps, $stage),
        ]);
    }

    public function finish(Request $request, HistMap $map)
    {
        $data = $request->validate([
            'stage' => 'required|integer|min:2|max:6',
            'correct' => 'required|integer|min:0|max:60',
            'total' => 'required|integer|min:1|max:60',
            'seconds' => 'nullable|integer|min:0',
        ]);
        try {
            $result = $this->trainer->finish($request->user(), $map, (int) $data['stage'], (int) $data['correct'],
                (int) $data['total'], (int) ($data['seconds'] ?? 0));
        } catch (DomainException $e) {
            return response()->json(['error' => $e->getMessage()], 409);
        }
        $result['balance'] = (int) $request->user()->fresh()->fish_corm_balance;

        return response()->json($result);
    }

    /**
     * Данные карты и «соседи» для неверных вариантов: карты той же эпохи
     * (другие темы), при нехватке — соседних эпох.
     */
    private function payload(HistMap $map, $maps, int $stage): array
    {
        // Карты одной «семьи» (1812 и Бородино, Сталинград и коренной перелом…)
        // неверными вариантами друг другу не бывают — оба ответа были бы верны.
        $family = $map->data['family'] ?? $map->topic;
        $others = $maps->where('id', '!=', $map->id)->where('topic', '!=', $map->topic)
            ->filter(fn ($m) => ($m->data['family'] ?? $m->topic) !== $family)
            ->sortBy(fn ($m) => abs($m->epoch - $map->epoch) * 100 + $m->sort_order % 100)->values();
        $near = $others->take(14);

        return [
            'stage' => $stage,
            'stageTitle' => $stage === MapTrainer::REVIEW ? 'Повторение' : ($stage === 2 ? 'Знакомство' : (config('maps.stages')[$stage] ?? '')),
            'finishUrl' => route('student.maps.finish', $map),
            'backUrl' => route('student.maps.show', $map),
            'map' => $this->mapData($map),
            // Названия тем для «Что за карта?».
            'topics' => $near->pluck('topic')->unique()->take(8)->values(),
            // Подписи других карт — неверные варианты к цифрам.
            'labels' => $near->flatMap(fn ($m) => collect($m->data['points'] ?? [])->pluck('label'))->unique()->take(40)->values(),
            // Строки «Запомнить» других карт — для пропусков.
            'facts' => $near->flatMap(fn ($m) => $m->data['remember'] ?? [])->take(60)->values(),
            // Чужие карты для «Где карта …?».
            'decoys' => $near->filter(fn ($m) => $m->image_path)->take(3)
                ->map(fn ($m) => ['url' => $m->imageUrl(), 'topic' => $m->topic])->values(),
        ];
    }

    private function mapData(HistMap $map): array
    {
        $d = $map->data;

        return [
            'title' => $map->title,
            'topic' => $map->topic,
            'date' => $map->date_label,
            'image' => $map->imageUrl(),
            'w' => $map->image_w,
            'h' => $map->image_h,
            'points' => $d['points'] ?? [],
            'keys' => $d['keys'] ?? [],
            'remember' => $d['remember'] ?? [],
            'notes' => $d['notes'] ?? [],
            'marks' => $d['marks'] ?? [],
            'variants' => array_map(fn ($v) => ['url' => HistMap::fileUrl($v['image'])], $d['variants'] ?? []),
            'tasks' => array_map(fn ($t) => [
                'line' => $t['line'], 'text' => $t['text'], 'answer' => $t['answer'],
                'alts' => $t['alts'] ?? [], 'decision' => $t['decision'] ?? '',
                'images' => array_map(fn ($p) => HistMap::fileUrl($p), $t['images'] ?? []),
            ], $d['tasks'] ?? []),
        ];
    }
}
