<?php

namespace App\Service\Statements;

/** Кто произносит суждения: для тренажёра и для вопросов библиотеки. */
class StatementCast
{
    /** @return array<string, array{name: string, emoji: string, color: string, avatar: ?string}> */
    public static function characters(): array
    {
        $characters = [];
        foreach (array_keys(config('statements.characters')) as $key) {
            $c = config('diagnostic.characters.'.$key);
            $characters[$key] = [
                'name' => $c['name'],
                'emoji' => $c['emoji'],
                'color' => $c['color'],
                'avatar' => $c['avatar'] ? asset($c['avatar']) : null,
            ];
        }

        return $characters;
    }

    public static function shark(): string
    {
        return asset('img/diagnostic/shark');
    }

    /** Всё, что нужно карточке без сервера: библиотека проверяет ответ в браузере. */
    public static function forBrowser(): array
    {
        $phrases = config('statements.phrases');

        return [
            'characters' => self::characters(),
            'lines' => config('statements.characters'),
            'shark' => self::shark(),
            'say' => array_intersect_key($phrases, array_flip(['right', 'wrong_true', 'wrong_false', 'unknown'])),
        ];
    }
}
