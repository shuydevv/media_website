<?php

namespace App\Service\LiveChat\Bots;

/**
 * Личность бота чата: на каждом ходе смотрит, что нового в чате, и
 * откладывает в очередь, что и когда сделать (BotTick::say/react/support).
 * Голосовать в опросах боты не умеют намеренно: голос бота сбивал бы
 * преподавателю «пон / не пон».
 */
interface ChatBotPersona
{
    public function act(BotTick $t): void;
}
