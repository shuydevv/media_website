<?php

namespace App\Service\Bank;

/**
 * Предмет станции «Задания» (config task_trainer.subjects): обществознание,
 * история и обществознание ОГЭ — один тренажёр, разные станции. У ОГЭ
 * номера второй части идут не подряд (1, 7, 8, 12, 17–20) — их список
 * задаёт part2_numbers. Настройка предмета перекрывает
 * общую из config/task_trainer.php, тексты — по одному.
 */
final class TaskSubject
{
    public const SOCIAL = 'social';

    public const HISTORY = 'history';

    /** Обществознание ОГЭ: банк ОГЭ, свой зал и доступ (OgeAccess). */
    public const OGE = 'oge';

    public static function isOge(string $subject): bool
    {
        return $subject === self::OGE;
    }

    /** @return string[] */
    public static function all(): array
    {
        return array_keys(config('task_trainer.subjects'));
    }

    public static function exists(?string $subject): bool
    {
        return $subject !== null && in_array($subject, self::all(), true);
    }

    /** Неизвестный предмет — ошибка в коде, а не повод молча взять обществознание. */
    public static function check(string $subject): string
    {
        return self::exists($subject) ? $subject : throw new \InvalidArgumentException("Неизвестный предмет заданий: {$subject}");
    }

    public static function get(string $subject, string $key, mixed $default = null): mixed
    {
        return config("task_trainer.subjects.{$subject}.{$key}", config("task_trainer.{$key}", $default));
    }

    /** @return array<string, string> ключ блока => название (у обществознания — общие с «Верными суждениями») */
    public static function blocks(string $subject): array
    {
        return self::get($subject, 'blocks') ?? config('statements.blocks');
    }

    /** @return array<string, string> */
    public static function blockEmoji(string $subject): array
    {
        return self::get($subject, 'block_emoji') ?? config('statements.block_emoji');
    }

    /** @return int[] номера первой части */
    public static function part1(string $subject): array
    {
        $part2 = self::get($subject, 'part2_numbers');
        if (is_array($part2)) {
            return array_values(array_diff(range(1, (int) self::get($subject, 'last_number')), $part2));
        }

        return range(1, (int) self::get($subject, 'part1_last'));
    }

    /** @return int[] номера второй части */
    public static function part2(string $subject): array
    {
        $part2 = self::get($subject, 'part2_numbers');
        if (is_array($part2)) {
            return array_values(array_map('intval', $part2));
        }

        return range((int) self::get($subject, 'part1_last') + 1, (int) self::get($subject, 'last_number'));
    }

    /** Номера подписью: [1,2,3,7,8] → «1–3, 7, 8». */
    public static function numbersLabel(array $numbers): string
    {
        $runs = [];
        foreach ($numbers as $n) {
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][1] === $n - 1) {
                $runs[$last][1] = $n;
            } else {
                $runs[] = [$n, $n];
            }
        }

        // Два номера подряд — через запятую («7, 8»), тире — от трёх.
        return implode(', ', array_map(fn ($r) => match ($r[1] - $r[0]) {
            0 => (string) $r[0],
            1 => $r[0].', '.$r[1],
            default => $r[0].'–'.$r[1],
        }, $runs));
    }

    public static function texts(string $subject): array
    {
        return array_replace(config('task_trainer.texts'), config("task_trainer.subjects.{$subject}.texts", []));
    }

    /** Чек-листы самопроверки второй части: номер => спецификация. */
    public static function selfCheck(string $subject, int $number): ?array
    {
        return config($subject === self::SOCIAL ? "task_selfcheck.{$number}" : "task_selfcheck_{$subject}.{$number}");
    }

    /** route('history', 'round') → student.history-ege.round */
    public static function route(string $subject, string $name): string
    {
        return self::get($subject, 'route').'.'.$name;
    }
}
