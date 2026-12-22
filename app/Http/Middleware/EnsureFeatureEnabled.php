<?php

namespace App\Http\Middleware;

use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;

/**
 * `feature:<имя>` — раздел выключен (config/features.php) — страницы нет,
 * 404 для всех, включая админа.
 */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $name)
    {
        abort_unless(Feature::on($name), 404);

        return $next($request);
    }
}
