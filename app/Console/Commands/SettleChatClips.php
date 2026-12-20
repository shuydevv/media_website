<?php

namespace App\Console\Commands;

use App\Models\ChatClipRound;
use App\Models\Lesson;
use App\Service\LiveChat\Clips\ChatClips;
use Illuminate\Console\Command;

/** Вернуть корм за сборы, которые некому закрыть: урок кончился, чат никто не открывает. */
class SettleChatClips extends Command
{
    protected $signature = 'live-chat:settle-clips';

    protected $description = 'Закрыть просроченные сборы корма на ролики в чате трансляций';

    public function handle(ChatClips $clips): int
    {
        $ids = ChatClipRound::where('status', ChatClipRound::COLLECTING)
            ->where('collect_until', '<', now()->subSeconds(30))->pluck('lesson_id');
        Lesson::whereIn('id', $ids)->get()->each(fn (Lesson $l) => $clips->tick($l));

        return self::SUCCESS;
    }
}
