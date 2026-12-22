<?php

namespace App\Service;

use App\Models\CourseUser;
use App\Models\User;
use App\Service\Payments\AccessSummary;

/**
 * Страница родителя (/p/<токен>): то же, что отчёт админа (StudentReport),
 * но только то, что нужно родителю и простыми словами: заходит ли ребёнок
 * (по дням, без минут), домашки и пробники с результатом, уроки, оплата и
 * до какого числа открыт доступ. Только читает.
 */
class ParentReport
{
    public const ACTIVITY_DAYS = 30;

    /** Сколько последних работ и уроков показывать сразу (остальные — под «показать все»). */
    public const ROWS_VISIBLE = 8;

    public function __construct(private StudentReport $report, private AccessSummary $access)
    {
    }

    public function build(User $user): array
    {
        $report = $this->report->build($user);

        $days = collect($report['activity']['days'])->slice(-self::ACTIVITY_DAYS)->values()
            ->map(fn ($d) => ['date' => $d['date'], 'active' => $d['level'] > 0]);

        $courses = $report['courses']
            ->filter(fn ($c) => in_array($c['pivot']->status, ['active', 'suspended'], true))
            ->values()
            ->map(fn ($c) => $this->course($user, $c));

        $payments = $this->access->payments($user);

        return [
            'days' => $days,
            'activeDays30' => $days->where('active', true)->count(),
            'activeDays7' => $days->slice(-7)->where('active', true)->count(),
            'lastSeen' => $report['activity']['lastSeen'],
            'courses' => $courses,
            'payments' => $payments,
            'lastPayment' => $payments->first(),
        ];
    }

    private function course(User $user, array $c): array
    {
        $works = $c['rows']->map(fn ($r) => [
            'title' => $r['homework']->title,
            'isMock' => $r['isMock'],
            'date' => $r['date'],
            'dueAt' => $r['homework']->due_at,
            'state' => $r['state'],
            'percent' => $r['percent'],
            'score' => $r['score'],
            'max' => $r['max'],
            'late' => $r['late'],
            'submittedAt' => $r['submittedAt'],
        ]);

        $lessons = $c['lessons']['rows']
            ->reject(fn ($l) => in_array($l['state'], ['no_video', 'no_data'], true))
            ->values()
            ->map(fn ($l) => [
                'title' => $l['lesson']->title,
                'date' => $l['date'],
                'state' => match ($l['state']) {
                    'watched' => 'watched',
                    'partial' => 'partial',
                    'untracked' => 'opened',
                    default => 'missed',
                },
                'live' => ($l['liveMinutes'] ?? 0) > 0,
            ]);

        $regular = $works->where('isMock', false);

        return [
            'course' => $c['course'],
            // $c['pivot'] — Pivot без кастов CourseUser, запись берём заново.
            'access' => $this->access->access($user, CourseUser::where('user_id', $user->id)->where('course_id', $c['course']->id)->first()),
            'works' => $works->where('isMock', false)->values(),
            'mocks' => $works->where('isMock', true)->values(),
            'done' => $c['summary']['done'],
            'total' => $c['summary']['total'],
            'overdue' => $regular->where('state', 'overdue')->count(),
            'avgPercent' => $c['summary']['avgPercent'],
            'lessons' => $lessons,
            'lessonsWatched' => $lessons->whereIn('state', ['watched'])->count(),
            'lessonsTotal' => $lessons->count(),
        ];
    }

    /** Имя и фамилия — заголовок страницы родителя. */
    public static function fullName(User $user): string
    {
        return trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: self::firstName($user);
    }

    /** Первое имя для обращения «Как дела у Маши». */
    public static function firstName(User $user): string
    {
        return trim((string) $user->first_name) ?: (trim((string) $user->name) ?: 'ученика');
    }

    public static function plural(int $n, array $forms): string
    {
        $mod10 = $n % 10;
        $mod100 = $n % 100;

        return $n.' '.$forms[match (true) {
            $mod10 === 1 && $mod100 !== 11 => 0,
            $mod10 >= 2 && $mod10 <= 4 && ($mod100 < 12 || $mod100 > 14) => 1,
            default => 2,
        }];
    }
}
