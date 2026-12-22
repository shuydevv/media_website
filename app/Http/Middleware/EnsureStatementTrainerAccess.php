<?php

namespace App\Http\Middleware;

use App\Service\Dates\HistAccess;
use App\Service\Statements\OgeAccess;
use App\Service\Statements\StatementSubject;
use App\Service\Terms\TermAccess;
use Closure;
use Illuminate\Http\Request;

/**
 * «Верные суждения»: станция обществознания — доступ как у терминов
 * (TermAccess: курс обществознания, привязанный курс или личная выдача в
 * /admin/terms/access), станция истории — как у дат (HistAccess), станция
 * ОГЭ — курс обществознания ОГЭ (OgeAccess). Предмет —
 * из маршрута (defaults 'subject' в web.php).
 */
class EnsureStatementTrainerAccess
{
    public function __construct(private TermAccess $terms, private HistAccess $hist, private OgeAccess $oge)
    {
    }

    public function handle(Request $request, Closure $next)
    {
        [$access, $message] = match ($request->route('subject')) {
            StatementSubject::HISTORY => [$this->hist, 'Верные суждения по истории доступны ученикам курса истории.'],
            StatementSubject::OGE => [$this->oge, 'Этот тренажёр доступен ученикам курса ОГЭ по обществознанию.'],
            default => [$this->terms, 'Верные суждения доступны ученикам курса обществознания.'],
        };
        $user = $request->user();

        if (! $user || ! $access->allows($user)) {
            abort(403, $message);
        }

        return $next($request);
    }
}
