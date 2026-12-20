<?php

namespace App\Jobs\LiveChat;

use App\Models\ChatClip;
use App\Service\LiveChat\Clips\ClipCompressor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;

/** Сжать загруженный в админке ролик. Сбой — причина видна в списке, там же «Повторить». */
class CompressClip implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $timeout = 85; // меньше retry_after очереди (90)

    public function __construct(public int $clipId)
    {
        $this->onQueue('default');
    }

    public function handle(ClipCompressor $compressor): void
    {
        $clip = ChatClip::find($this->clipId);
        if (! $clip || $clip->status === ChatClip::READY) {
            return;
        }
        try {
            $compressor->compress($clip);
        } catch (\Throwable $e) {
            report($e);
            $this->markFailed($clip, match (true) {
                $e instanceof ProcessFailedException => 'Файл не похож на видео или повреждён',
                $e instanceof ProcessTimedOutException => 'Слишком долго сжимался — обрежьте ролик до минуты',
                default => $e->getMessage(),
            });
        }
    }

    public function failed(?\Throwable $e): void
    {
        if ($clip = ChatClip::where('status', ChatClip::PROCESSING)->find($this->clipId)) {
            $this->markFailed($clip, 'Сжатие прервалось');
        }
    }

    private function markFailed(ChatClip $clip, string $why): void
    {
        $clip->update(['status' => ChatClip::FAILED, 'error' => mb_substr($why, 0, 250)]);
    }
}
