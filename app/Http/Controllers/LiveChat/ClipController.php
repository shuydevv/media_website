<?php

namespace App\Http\Controllers\LiveChat;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Service\LiveChat\ChatRefused;
use App\Service\LiveChat\Clips\ChatClips;
use Illuminate\Http\Request;

/** «Тикток» в чате: библиотека, предложить, поддержать; управление — только админ. */
class ClipController extends Controller
{
    public function __construct(private ChatClips $clips)
    {
    }

    public function index(Lesson $lesson)
    {
        $this->authorizeLesson($lesson);

        return response()->json(['cats' => $this->clips->library()]);
    }

    /** Ученик предлагает категорию (ролик — случайный), админ включает сразу. */
    public function store(Request $request, Lesson $lesson)
    {
        $this->authorizeLesson($lesson);
        $cat = $request->validate(['cat' => ['required', 'string', 'max:32']])['cat'];
        $u = $request->user();

        return $this->run(fn () => $u->isAdmin() ? $this->clips->playNow($lesson, $u, $cat) : $this->clips->propose($lesson, $u, $cat));
    }

    public function support(Request $request, Lesson $lesson, int $round)
    {
        $this->authorizeLesson($lesson);

        return $this->run(fn () => $this->clips->support($lesson, $request->user(), $round));
    }

    public function topUp(Request $request, Lesson $lesson, int $round)
    {
        $this->authorizeAdmin($request, $lesson);

        return $this->run(fn () => $this->clips->topUp($lesson, $request->user(), $round));
    }

    public function stop(Request $request, Lesson $lesson, int $round)
    {
        $this->authorizeAdmin($request, $lesson);

        return $this->run(fn () => $this->clips->stop($lesson, $round));
    }

    public function toggle(Request $request, Lesson $lesson)
    {
        $this->authorizeAdmin($request, $lesson);
        $off = (bool) $request->validate(['off' => ['required', 'boolean']])['off'];

        return $this->run(fn () => $this->clips->setOff($lesson, $off));
    }

    private function run(callable $fn)
    {
        try {
            $fn();
        } catch (ChatRefused $e) {
            return $e->toResponse();
        }

        return response()->json(['ok' => true]);
    }

    private function authorizeLesson(Lesson $lesson): void
    {
        $course = $lesson->courseSession?->course;
        abort_unless($course, 404);
        $this->authorize('view', $course);
    }

    private function authorizeAdmin(Request $request, Lesson $lesson): void
    {
        $this->authorizeLesson($lesson);
        abort_unless($request->user()->isAdmin(), 403);
    }
}
