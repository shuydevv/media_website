<?php

namespace App\Service\Trainers;

use App\Models\User;
use App\Service\Bank\TaskSubject;
use App\Service\Bank\TaskTrainer;
use App\Service\Dates\HistAccess;

/**
 * «Задания» по истории — станция в зале историков. Всё как у
 * обществознания (TasksTrainerCard), кроме предмета и доступа: курс
 * истории (HistAccess, как у дат).
 */
class HistoryTasksTrainerCard extends TasksTrainerCard
{
    public const SUBJECT = TaskSubject::HISTORY;

    public function __construct(private HistAccess $hist, TaskTrainer $trainer)
    {
        $this->trainer = $trainer->forSubject(self::SUBJECT);
    }

    public function availableFor(User $user): bool
    {
        return $this->hist->allows($user);
    }
}
