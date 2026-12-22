<?php

namespace App\Http\Middleware;

use App\Service\Bank\TaskSubject;
use App\Service\Dates\HistAccess;
use App\Service\Statements\OgeAccess;
use App\Service\Terms\TermAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * Станция «Задания» (зал обществоведов) — всем, у кого есть активный курс
 * обществознания (решение автора 07.11.2026). Это ровно TermAccess, как у
 * «Терминов» и «Верных суждений» (плюс ручная выдача в /admin/terms/access).
 * Станция истории (18.12.2026) — как у дат, HistAccess; станция ОГЭ
 * (22.12.2026) — OgeAccess. Предмет — из маршрута (defaults 'subject').
 */
class EnsureTaskTrainerAccess
{
    public function __construct(private TermAccess $terms, private HistAccess $hist, private OgeAccess $oge)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $subject = $request->route('subject');
        $user = $request->user();
        $allowed = $user && match ($subject) {
            TaskSubject::HISTORY => $this->hist->allows($user),
            TaskSubject::OGE => $this->oge->allows($user),
            default => $this->terms->allows($user),
        };
        if (! $allowed) {
            abort(403, $subject === TaskSubject::HISTORY
                ? 'Задания по истории доступны ученикам курса истории.'
                : 'Задания доступны ученикам курса обществознания.');
        }

        return $next($request);
    }
}
