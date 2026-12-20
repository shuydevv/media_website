<?php

namespace App\Console\Commands;

use App\Models\ChatClip;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Готовые (уже сжатые) ролики «Тикток» из docs/chat_clips → библиотека чата. Повторный запуск дублей не создаёт. */
class ImportChatClips extends Command
{
    protected $signature = 'live-chat:import-clips';

    protected $description = 'Добавить в библиотеку «Тикток» ролики из docs/chat_clips';

    public function handle(): int
    {
        $dir = base_path('docs/chat_clips');
        $disk = Storage::disk('public');
        $disk->makeDirectory('chat-clips');
        $this->giveToWeb($disk->path('chat-clips'), 0775);
        $new = $old = 0;
        foreach (json_decode(file_get_contents($dir.'/clips.json'), true) as $c) {
            if (ChatClip::where('file_path', $c['file_path'])->exists()) {
                $old++;

                continue;
            }
            foreach ([$c['file_path'], $c['poster_path']] as $f) {
                if (! copy($dir.'/'.basename($f), $disk->path($f))) {
                    $this->error('Не скопировался файл '.$f);

                    return self::FAILURE;
                }
                $this->giveToWeb($disk->path($f), 0664);
            }
            ChatClip::create($c + ['status' => ChatClip::READY, 'is_active' => true]);
            $new++;
        }
        $this->info("Готово. Добавлено роликов: $new, уже было: $old");

        return self::SUCCESS;
    }

    /** Команду запускают от root, а новые ролики в эту папку пишет очередь от www-data. */
    private function giveToWeb(string $path, int $mode): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0 && posix_getpwnam('www-data')) {
            chown($path, 'www-data');
            chgrp($path, 'www-data');
            chmod($path, $mode);
        }
    }
}
