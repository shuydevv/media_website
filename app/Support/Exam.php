<?php

namespace App\Support;

use App\Models\Category;
use App\Models\Course;
use App\Models\Homework;
use App\Models\User;

/**
 * ЕГЭ или ОГЭ. Экзамен — свойство категории (categories.exam): курс,
 * задание банка, домашка узнают его через свою категорию. У ученика
 * экзамен — по курсам, на которые он записан; ученик сразу на двух
 * экзаменах — редкое исключение (решение автора 02.12.2026).
 *
 * Главное правило: ученик, у которого только курсы ОГЭ, нигде не видит
 * «ЕГЭ» — ни в текстах, ни в тренажёрах (тренажёры у экзаменов разные).
 */
final class Exam
{
    public const EGE = 'ege';
    public const OGE = 'oge';

    public const ALL = [self::EGE, self::OGE];

    /** «ЕГЭ» / «ОГЭ»; неизвестное — как ЕГЭ (все старые категории — ЕГЭ). */
    public static function label(?string $exam): string
    {
        return config('exam.labels.' . self::normalize($exam), 'ЕГЭ');
    }

    public static function normalize(?string $exam): string
    {
        return in_array($exam, self::ALL, true) ? $exam : self::EGE;
    }

    public static function ofCategory(?Category $category): string
    {
        return self::normalize($category?->exam);
    }

    public static function ofCourse(?Course $course): string
    {
        return self::ofCategory($course?->category);
    }

    public static function ofHomework(?Homework $homework): string
    {
        return self::ofCourse($homework?->course);
    }

    /**
     * Экзамены курсов ученика (запись на курс, без учёта оплаты: ученик с
     * просроченной оплатой всё равно ученик ОГЭ). Админ и куратор видят
     * всё — для них оба экзамена.
     *
     * @return list<string>
     */
    public static function forUser(?User $user): array
    {
        if ($user === null) {
            return [self::EGE];
        }
        if ($user->isAdmin() || $user->isMentor()) {
            return self::ALL;
        }

        // Кэш на объект пользователя (один запрос — один объект), а не по id:
        // по id он пережил бы смену курсов в тестах и долгих процессах.
        static $memo = null;
        $memo ??= new \WeakMap();
        if (!isset($memo[$user])) {
            $exams = $user->courses()->with('category')->get()
                ->map(fn (Course $c) => self::ofCourse($c))
                ->unique()->values()->all();
            $memo[$user] = $exams ?: [self::EGE];
        }

        return $memo[$user];
    }

    /** Только ОГЭ — такому ученику ничего про ЕГЭ не показываем. */
    public static function isOgeOnly(?User $user): bool
    {
        return self::forUser($user) === [self::OGE];
    }

    /**
     * Экзамен для общих текстов ученика (дашборд, рыба, уведомления):
     * ОГЭ — только если все курсы ОГЭ, иначе ЕГЭ.
     */
    public static function primaryFor(?User $user): string
    {
        return self::isOgeOnly($user) ? self::OGE : self::EGE;
    }

    /**
     * Чьи тренажёры видит ученик (решение автора 22.12.2026): только ОГЭ —
     * тренажёры ОГЭ; ЕГЭ, или ЕГЭ и ОГЭ сразу — только тренажёры ЕГЭ.
     * Админ и куратор — все.
     *
     * @return list<string>
     */
    public static function trainerExams(?User $user): array
    {
        if ($user !== null && ($user->isAdmin() || $user->isMentor())) {
            return self::ALL;
        }

        return [self::primaryFor($user)];
    }

    public static function allows(?User $user, string $exam): bool
    {
        return in_array($exam, self::forUser($user), true);
    }

    /** Длительность пробника, минуты. */
    public static function mockMinutes(string $exam): int
    {
        return (int) config('exam.mock_minutes.' . self::normalize($exam), 210);
    }

    /** Отметка ОГЭ (2–5) по первичному баллу за весь вариант. */
    public static function ogeGrade(int $primary): int
    {
        foreach (config('exam.oge_grades.scale', []) as $min => $grade) {
            if ($primary >= (int) $min) {
                return (int) $grade;
            }
        }

        return 2;
    }
}
