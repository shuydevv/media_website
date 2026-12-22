<?php

namespace App\Service\Statements;

/**
 * Предмет «Верных суждений» (config statements.subjects): обществознание,
 * история и обществознание ОГЭ — один тренажёр, разные станции. Настройка предмета перекрывает
 * общую из config/statements.php, фразы — по одной.
 */
final class StatementSubject
{
    public const SOCIAL = 'social';

    public const HISTORY = 'history';

    /** Обществознание ОГЭ — своя база и свой зал. */
    public const OGE = 'oge';

    /** @return string[] */
    public static function all(): array
    {
        return array_keys(config('statements.subjects'));
    }

    public static function exists(?string $subject): bool
    {
        return $subject !== null && in_array($subject, self::all(), true);
    }

    public static function get(string $subject, string $key, mixed $default = null): mixed
    {
        return config("statements.subjects.{$subject}.{$key}", config("statements.{$key}", $default));
    }

    /** @return array<string, string> ключ блока => название */
    public static function blocks(string $subject): array
    {
        return self::get($subject, 'blocks', []);
    }

    public static function phrases(string $subject): array
    {
        return array_replace(config('statements.phrases'), config("statements.subjects.{$subject}.phrases", []));
    }

    /** Имя маршрута станции: route('history', 'session') → student.history-statements.session */
    public static function route(string $subject, string $name): string
    {
        return self::get($subject, 'route').'.'.$name;
    }
}
