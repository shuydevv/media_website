<?php

namespace App\Http\Controllers\Theme;

use App\Http\Controllers\Controller;
use App\Support\Theme;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Сохранение выбора темы (переключатель в профиле и в админке). Тему на
 * странице браузер меняет сам сразу, здесь — только запомнить выбор.
 */
class ThemeController extends Controller
{
    public function __invoke(Request $request)
    {
        $data = $request->validate([
            'theme' => ['required', Rule::in(Theme::CHOICES)],
        ]);

        $user = $request->user();
        abort_unless(Theme::available($user), 403);

        // Вход админа под учеником — выбор ученика не трогаем, тема админа
        // держится в сессии до выхода из режима (Theme::for).
        if (Theme::impersonating()) {
            session(['theme_preview' => $data['theme']]);
        } else {
            $user->theme = $data['theme'] === 'auto' ? null : $data['theme'];
            $user->save();
        }

        return response()->noContent();
    }
}
