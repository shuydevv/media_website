<?php

namespace App\Service\Statements;

use App\Models\User;
use App\Service\BillingService;
use App\Support\Exam;

/**
 * Кому открыты тренажёры ОГЭ по обществознанию: активный доступ к курсу
 * обществознания в категории ОГЭ (предмет — по названию категории, как в
 * TermAccess). Ученик и ЕГЭ, и ОГЭ занимается на тренажёрах ЕГЭ — ему
 * тренажёры ОГЭ закрыты (Exam::trainerExams, решение автора 22.12.2026).
 * Админ и куратор видят всегда.
 */
class OgeAccess
{
    public function __construct(private BillingService $billing)
    {
    }

    public function allows(User $user): bool
    {
        if ($user->isAdmin() || $user->isMentor()) {
            return true;
        }
        if (! in_array(Exam::OGE, Exam::trainerExams($user), true)) {
            return false;
        }

        $keyword = mb_strtolower((string) config('terms.subject_keyword'));

        foreach ($user->courses()->with('category')->get() as $course) {
            if ($keyword !== ''
                && $course->category?->isOge()
                && str_contains(mb_strtolower($course->category->title), $keyword)
                && $this->billing->hasAccess($user, $course)) {
                return true;
            }
        }

        return false;
    }
}
