<?php

namespace App\Service\Trainers;

use App\Models\User;
use App\Service\Statements\OgeAccess;
use App\Service\Statements\StatementSubject;
use App\Service\Statements\StatementTrainer;

/**
 * «Верно — неверно» для ОГЭ по обществознанию: тот же тренажёр, что
 * StatementsTrainerCard, свои база, зал и доступ (курс ОГЭ).
 */
class OgeStatementsTrainerCard extends StatementsTrainerCard
{
    public const SUBJECT = StatementSubject::OGE;

    public function __construct(private OgeAccess $oge, StatementTrainer $trainer)
    {
        $this->trainer = $trainer->forSubject(self::SUBJECT);
    }

    public function availableFor(User $user): bool
    {
        return $this->oge->allows($user);
    }
}
