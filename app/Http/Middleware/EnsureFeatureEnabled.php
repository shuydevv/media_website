<?php

namespace App\Http\Middleware;

use App\Service\Payments\OnlinePayments;
use App\Support\Feature;
use Closure;
use Illuminate\Http\Request;

/**
 * `feature:<имя>` — раздел выключен (config/features.php) — страницы нет,
 * 404 для всех, включая админа. Исключение — payments: проверяющему ЮKassa
 * оплата открыта и до включения (OnlinePayments::enabledFor()).
 */
class EnsureFeatureEnabled
{
    public function handle(Request $request, Closure $next, string $name)
    {
        abort_unless(
            Feature::on($name) || ($name === Feature::PAYMENTS && OnlinePayments::enabledFor($request->user())),
            404
        );

        return $next($request);
    }
}
