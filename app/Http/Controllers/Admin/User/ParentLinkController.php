<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Ссылка для родителя (/p/<токен>, ParentPageController). Выдать — новая
 * ссылка, прежняя перестаёт работать (например, ссылку переслали не тому).
 * Отключить — страница по ссылке больше не открывается.
 */
class ParentLinkController extends Controller
{
    public function store(User $user)
    {
        abort_unless($user->isStudent(), 422);

        // 48 символов [A-Za-z0-9] — около 285 бит: не подобрать.
        do {
            $token = Str::random(48);
        } while (User::where('parent_token', $token)->exists());

        $user->forceFill(['parent_token' => $token, 'parent_token_at' => now(), 'parent_seen_at' => null])->save();

        return back()->with('success', 'Ссылка для родителя готова — скопируйте её ниже.');
    }

    public function destroy(User $user)
    {
        $user->forceFill(['parent_token' => null, 'parent_token_at' => null, 'parent_seen_at' => null])->save();

        return back()->with('success', 'Ссылка для родителя отключена.');
    }
}
