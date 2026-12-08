<?php

namespace App\Service\Trainers;

use App\Models\User;
use App\Service\Dates\HistAccess;
use App\Service\Statements\StatementSubject;
use App\Service\Statements\StatementTrainer;

/**
 * «Верные суждения» по истории — станция в зале историков. Всё как у
 * обществознания (StatementsTrainerCard), кроме предмета и доступа: курс
 * истории (HistAccess, как у дат).
 */
class HistoryStatementsTrainerCard extends StatementsTrainerCard
{
    public const SUBJECT = StatementSubject::HISTORY;

    public function __construct(private HistAccess $hist, StatementTrainer $trainer)
    {
        $this->trainer = $trainer->forSubject(self::SUBJECT);
    }

    public function availableFor(User $user): bool
    {
        return $this->hist->allows($user);
    }
}
