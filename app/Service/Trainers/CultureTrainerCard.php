<?php

namespace App\Service\Trainers;

use App\Models\CultureSession;
use App\Models\User;
use App\Service\Culture\CultureTrainer;
use App\Service\Dates\HistAccess;
use Illuminate\Support\Carbon;

/** Тренажёр культуры на дашборде и в Качалке. Ситуации — как у PersonsTrainerCard. */
class CultureTrainerCard implements Trainer
{
    public function __construct(private HistAccess $access, private CultureTrainer $trainer)
    {
    }

    public function title(): string
    {
        return 'Культура';
    }

    public function url(): string
    {
        return route('student.culture.index');
    }

    public function availableFor(User $user): bool
    {
        return $this->access->allows($user);
    }

    public function words(): array
    {
        return [
            'what' => ['экспонат', 'экспоната', 'экспонатов'],
            'new_what' => ['новый экспонат', 'новых экспоната', 'новых экспонатов'],
            'items' => 'экспонаты',
            'new_items' => 'новые экспонаты',
        ];
    }

    public function statusFor(User $user): array
    {
        $overview = $this->trainer->overview($user);
        $review = $overview['review'];
        $learn = $overview['learn'];

        $reviewOpen = in_array($review['status'], ['available', 'in_progress'], true);
        $learnOpen = in_array($learn['status'], ['available', 'in_progress'], true);
        $pending = ($reviewOpen ? $review['count'] : 0) + ($learnOpen ? $learn['count'] : 0);

        [$situation, $count, $kind] = match (true) {
            $review['status'] === 'in_progress' => [self::UNFINISHED, $review['count'], 'review'],
            $learn['status'] === 'in_progress' => [self::UNFINISHED, $learn['count'], 'learn'],
            $review['status'] === 'available' => [
                $this->trainer->overdueCount($user) > 0 ? self::OVERDUE : self::REVIEW,
                $review['count'],
                'review',
            ],
            $learn['status'] === 'available' => [self::NEW, $learn['count'], 'learn'],
            default => [self::DONE, 0, null],
        };

        $next = null;
        if ($situation === self::DONE) {
            $upcoming = $review['next'] ?? null;
            if ($upcoming && $upcoming['date']->isSameDay(Carbon::tomorrow())) {
                $next = $upcoming['count'];
            }
        }

        return ['pending' => $pending, 'situation' => $situation, 'count' => $count, 'next' => $next, 'kind' => $kind];
    }

    /** Как PlanSessionRows::spacedPlanSessions, но у экскурсии total — уже число экспонатов. */
    public function planSessions(User $user, int $limit): array
    {
        return CultureSession::query()
            ->where('user_id', $user->id)
            ->whereNotNull('finished_at')
            ->latest('finished_at')
            ->limit($limit)
            ->get(['kind', 'day', 'total', 'created_at', 'finished_at'])
            ->map(fn ($s) => [
                'kind' => $s->kind,
                'items' => (int) $s->total,
                'seconds' => (int) $s->created_at->diffInSeconds($s->finished_at),
                'finished_at' => $s->finished_at,
                'day' => Carbon::parse($s->day)->toDateString(),
            ])
            ->all();
    }
}
