<?php

namespace App\Service\Trainers;

use App\Models\User;
use App\Service\Bank\TaskSubject;
use App\Service\Bank\TaskTrainer;
use App\Service\Statements\OgeAccess;

/**
 * «Задания» ОГЭ по обществознанию — станция в зале ОГЭ. Всё как у
 * обществознания ЕГЭ (TasksTrainerCard), кроме предмета (банк ОГЭ) и
 * доступа: курс ОГЭ (OgeAccess, как у «Верно — неверно» ОГЭ).
 */
class OgeTasksTrainerCard extends TasksTrainerCard
{
    public const SUBJECT = TaskSubject::OGE;

    public function __construct(private OgeAccess $oge, TaskTrainer $trainer)
    {
        $this->trainer = $trainer->forSubject(self::SUBJECT);
    }

    public function availableFor(User $user): bool
    {
        return $this->oge->allows($user);
    }
}
