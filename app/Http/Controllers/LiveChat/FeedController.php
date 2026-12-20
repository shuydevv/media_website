<?php

namespace App\Http\Controllers\LiveChat;

use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Service\LiveChat\LiveChatRoom;
use App\Service\LiveChat\LiveChatService;
use Illuminate\Http\Request;

/**
 * Лента чата трансляции — опрос раз в 2 секунды. В api-группе, без сессии
 * (см. LiveChatService::feedToken()); кто спрашивает — по ключу ?k=.
 * Доступ к курсу проверен при выдаче ключа (страница урока), ключ живёт 12 ч.
 */
class FeedController extends Controller
{
    public function __construct(private LiveChatService $chat)
    {
    }

    public function feed(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user, 401);
        // Отметка «в чате» — раз в ~20 с (страница присылает p=1), не каждый опрос.
        if ($request->query('p')) {
            app(LiveChatRoom::class)->touch($lesson, $user);
        }
        // Сбор корма на ролик: срок, пауза — до ленты, чтобы она отдала уже новое.
        try {
            app(\App\Service\LiveChat\Clips\ChatClips::class)->tick($lesson);
        } catch (\Throwable $e) {
            report($e);
        }
        // Ход ботов чата, если запущены (отдельного процесса нет — см. ChatBots).
        // Сбой бота не должен ломать ленту зрителю.
        try {
            app(\App\Service\LiveChat\Bots\ChatBots::class)->tick($lesson);
        } catch (\Throwable $e) {
            report($e);
        }

        return response()->json($this->chat->feed($lesson, $user, (int) $request->query('v', 0)));
    }

    public function older(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user, 401);

        return response()->json($this->chat->older($lesson, $user, (int) $request->query('before', PHP_INT_MAX)));
    }

    public function thread(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user, 401);

        return response()->json($this->chat->thread($lesson, $user, (int) $request->query('root')));
    }

    /** Кто поставил реакции на сообщение (окошко по нажатию на аватарки). */
    public function reactors(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user, 401);

        return response()->json($this->chat->reactionList($lesson, $user, (int) $request->query('m')));
    }

    /** Итоги урока для пульта — только команда. */
    public function stats(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user && LiveChatService::isTeam($user), 403);

        return response()->json(app(LiveChatRoom::class)->stats($lesson));
    }

    public function replay(Request $request, Lesson $lesson)
    {
        $user = $this->chat->userFromToken($request->query('k'), $lesson);
        abort_unless($user, 401);

        return response()->json($this->chat->replay($lesson, $user));
    }
}
