<?php

namespace App\Http\Middleware;

use App\Service\Dates\HistAccess;
use App\Service\Statements\StatementSubject;
use App\Service\Terms\TermAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * «Верные суждения»: станция обществознания — доступ как у терминов
 * (TermAccess: курс обществознания, привязанный курс или личная выдача в
 * /admin/terms/access), станция истории — как у дат (HistAccess). Предмет —
 * из маршрута (defaults 'subject' в web.php).
 */
class EnsureStatementTrainerAccess
{
    public function __construct(private TermAccess $terms, private HistAccess $hist)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        $history = $request->route('subject') === StatementSubject::HISTORY;
        $user = $request->user();
        $allowed = $user && ($history ? $this->hist->allows($user) : $this->terms->allows($user));

        if (! $allowed) {
            abort(403, $history
                ? 'Верные суждения по истории доступны ученикам курса истории.'
                : 'Верные суждения доступны ученикам курса обществознания.');
        }

        return $next($request);
    }
}
