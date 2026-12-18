<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Models\UserActivityDay;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Пишет историю активности ученика по дням (user_activity_days) для отчёта
 * в /admin/users/{id}. Минута засчитывается, если в неё был запрос: переход
 * или действие на сайте, отметка плеера (видео играет) либо отметка
 * partials/activity-ping (вкладка на экране, ученик что-то делает). Фоновая
 * проверка сессии не считается — её шлёт и забытая вкладка.
 * В БД ходит не чаще раза в минуту на ученика: остальные запросы той же
 * минуты отсекает Cache::add().
 */
class TrackStudentActivity
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $user = $request->user();

        // Вход админа под учеником (Admin\User\ImpersonateController) —
        // не активность самого ученика, в его историю не пишем.
        // Демо-ученик (показ курса) — тоже не настоящая активность.
        if (! $user || (int) $user->role !== User::ROLE_READER || $user->is_demo || $request->session()->has('impersonator_id')) {
            return $response;
        }

        if ($request->routeIs('session.heartbeat')) {
            return $response;
        }

        $now = now();
        $key = "activity:{$user->id}:{$now->format('Y-m-d-H-i')}";

        // Аналитика не должна ронять запрос ученика — ни кэш, ни БД.
        try {
            if (! Cache::add($key, 1, 120)) {
                return $response;
            }

            DB::table('user_activity_days')->upsert(
                [[
                    'user_id' => $user->id,
                    'date' => $now->toDateString(),
                    'active_slots' => 0,
                    'active_minutes' => 1,
                    'first_seen_at' => $now,
                    'last_seen_at' => $now,
                ]],
                ['user_id', 'date'],
                [
                    // День выкладки начат по-старому — продолжаем с его минут.
                    'active_minutes' => DB::raw('COALESCE(active_minutes, active_slots * '.UserActivityDay::SLOT_MINUTES.') + 1'),
                    'last_seen_at' => $now,
                ]
            );
        } catch (\Throwable $e) {
            report($e);
        }

        return $response;
    }
}
