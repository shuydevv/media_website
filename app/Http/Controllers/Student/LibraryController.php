<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\LibraryBook;
use App\Service\Bank\TaskSubject;
use App\Service\Library\Library;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Библиотека (docs/library/Библиотека — механика.md): полки, книга, чтение
 * главы, повторение, закладки. Финал книги идёт на экране станции «Задания».
 * Отдельного middleware нет: доступ зависит от книги и предмета — own().
 */
class LibraryController extends Controller
{
    public function __construct(private Library $library)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $subject = $this->subject($request);

        return view('student.library.index', [
            'subject' => $subject,
            'subjects' => $this->library->subjects($user),
            'shelf' => $this->library->shelf($user, $subject),
        ]);
    }

    public function book(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $user = $request->user();
        $progress = $this->library->progress($user, $libraryBook);
        $level = $this->library->level($user, $progress);

        return view('student.library.book', [
            'book' => $libraryBook,
            'progress' => $progress,
            'level' => $level,
            'levelSizes' => array_map(
                fn (int $l) => array_sum(array_map(fn ($c) => count($c['steps']), Library::chapters($libraryBook, $l))),
                array_combine(array_keys(config('library.levels')), array_keys(config('library.levels'))),
            ),
            'chapters' => Library::chapters($libraryBook, $level),
            'percent' => $this->library->percent($libraryBook, $progress, $level),
            'next' => $this->library->nextChapter($libraryBook, $progress, $level),
            'cover' => $this->library->cover($user, $libraryBook),
            'hasFinal' => $this->library->hasFinal($libraryBook),
            'finalOpen' => $this->library->unfinishedFinal($user, $libraryBook) !== null,
            'staff' => $this->library->seesDrafts($user),
        ]);
    }

    public function chapter(Request $request, LibraryBook $libraryBook, string $chapter)
    {
        $this->own($request, $libraryBook);
        $progress = $this->library->progress($request->user(), $libraryBook);
        $level = $this->library->level($request->user(), $progress);
        $chapters = Library::chapters($libraryBook, $level);
        $index = array_search($chapter, array_column($chapters, 'key'), true);
        abort_if($index === false, 404);
        $current = $chapters[$index];
        $state = $progress?->chapters[$chapter] ?? [];
        $next = $chapters[$index + 1] ?? null;
        $url = fn (string $name, mixed ...$more) => route('student.library.'.$name, [$libraryBook, ...$more]);

        return view('student.library.chapter', [
            'book' => $libraryBook,
            'boot' => [
                'title' => $current['title'],
                'steps' => $current['steps'],
                'number' => $index + 1,
                'step' => Library::stepIndex($current, $state['step'] ?? null),
                'far' => Library::isDone($progress, $chapter, $level) ? count($current['steps']) - 1 : Library::stepIndex($current, $state['far'] ?? null),
                'bookmarks' => $progress?->bookmarks ?? [],
                'next' => $next ? ['title' => Str::before($next['title'], ':'), 'url' => $url('chapter', $next['key'])] : null,
                'hasFinal' => $this->library->hasFinal($libraryBook),
                'stepUrl' => $url('step', $chapter),
                'checkUrl' => $url('check'),
                'bookmarkUrl' => $url('bookmark'),
                'bookUrl' => $url('book'),
            ],
        ]);
    }

    public function step(Request $request, LibraryBook $libraryBook, string $chapter)
    {
        $this->own($request, $libraryBook);
        $data = $request->validate(['step' => ['required', 'string', 'max:60'], 'done' => ['nullable', 'boolean']]);
        $level = $this->library->level($request->user(), $this->library->progress($request->user(), $libraryBook));
        $current = collect(Library::chapters($libraryBook, $level))->firstWhere('key', $chapter) ?? abort(404);
        abort_unless(in_array($data['step'], array_column($current['steps'], 'key'), true), 422);
        $this->library->saveStep($request->user(), $libraryBook, $current, $level, $data['step'], (bool) ($data['done'] ?? false));
        $progress = $this->library->progress($request->user(), $libraryBook);

        return response()->json(['read' => (bool) $progress?->read_at]);
    }

    public function check(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $data = $request->validate(['check' => ['required', 'string', 'max:60'], 'correct' => ['required', 'boolean']]);
        abort_unless(($libraryBook->step($data['check'])['kind'] ?? null) === 'check', 422);
        $this->library->recordCheck($request->user(), $libraryBook, $data['check'], (bool) $data['correct']);

        return response()->json(['ok' => true]);
    }

    public function bookmark(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $data = $request->validate(['card' => ['required', 'string', 'max:60'], 'on' => ['required', 'boolean']]);
        abort_unless(($libraryBook->step($data['card'])['kind'] ?? null) === 'page', 422);
        $this->library->setBookmark($request->user(), $libraryBook, $data['card'], (bool) $data['on']);

        return response()->json(['ok' => true]);
    }

    public function level(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $data = $request->validate(['level' => ['required', 'integer', Rule::in(array_keys(config('library.levels')))]]);
        $this->library->setLevel($request->user(), $libraryBook, (int) $data['level']);

        return redirect()->route('student.library.book', $libraryBook);
    }

    public function final(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $round = $this->library->startFinal($request->user(), $libraryBook);

        return $round
            ? redirect()->route(TaskSubject::route($libraryBook->subject, 'round'), $round)
            : redirect()->route('student.library.book', $libraryBook);
    }

    public function review(Request $request)
    {
        $subject = $this->subject($request);

        return view('student.library.review', [
            'subject' => $subject,
            'items' => array_map(fn (array $i) => [
                'book' => $i['book']->title,
                'check' => $i['check'],
                'card' => $i['card'],
                'url' => route('student.library.check', $i['book']),
            ], $this->library->due($request->user(), $subject)),
        ]);
    }

    public function bookmarks(Request $request)
    {
        $subject = $this->subject($request);

        return view('student.library.bookmarks', [
            'subject' => $subject,
            'groups' => array_map(fn (array $g) => [
                'title' => $g['book']->title,
                'cards' => $g['cards'],
                'url' => route('student.library.bookmark', $g['book']),
            ], $this->library->bookmarks($request->user(), $subject)),
        ]);
    }

    /** Вся книга одной страницей, с ответами — для вычитки автором. */
    public function proof(Request $request, LibraryBook $libraryBook)
    {
        $this->own($request, $libraryBook);
        $this->staff($request);

        return view('student.library.proof', ['book' => $libraryBook]);
    }

    public function publish(Request $request, LibraryBook $libraryBook)
    {
        abort_unless($request->user()->isAdmin(), 403);
        $libraryBook->update(['status' => $libraryBook->isPublished() ? LibraryBook::DRAFT : LibraryBook::PUBLISHED]);

        return redirect()->route('student.library.book', $libraryBook);
    }

    /** Шкаф из адреса; чужой или пустой — первый доступный. Библиотеки нет — 403. */
    private function subject(Request $request): string
    {
        $subjects = $this->library->subjects($request->user());
        abort_if($subjects === [], 403, 'Библиотека пока закрыта.');
        $wanted = $request->query('subject');

        return in_array($wanted, $subjects, true) ? $wanted : $subjects[0];
    }

    private function own(Request $request, LibraryBook $book): void
    {
        abort_unless($this->library->allows($request->user(), $book), 404);
    }

    private function staff(Request $request): void
    {
        abort_unless($this->library->seesDrafts($request->user()), 404);
    }
}
