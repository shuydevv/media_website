<?php

namespace App\Service\LiveChat\Clips;

use App\Models\ChatClip;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Ролик → лёгкий mp4: 24 кадра/с, без звука, не длиннее показа. Соотношение
 * сторон — как у исходника, площадь кадра у всех одна (вертикальный — 360×640,
 * квадратный — 480×480, горизонтальный — 640×360): и вес, и место на экране равны.
 * Его одновременно качают все ученики эфира, а окошко на экране маленькое —
 * поэтому вес важнее качества. H.264 играет на всех телефонах.
 */
class ClipCompressor
{
    private const AREA = 360 * 640;

    public static function ffmpeg(): ?string
    {
        $path = (string) config('live_chat.clips.ffmpeg');

        return is_file($path) ? $path : (new ExecutableFinder())->find($path);
    }

    public function compress(ChatClip $clip): void
    {
        $bin = self::ffmpeg() ?? throw new RuntimeException('На сервере не установлена программа ffmpeg');
        $source = Storage::disk('local')->path((string) $clip->source_path);
        if (! is_file($source)) {
            throw new RuntimeException('Исходный файл не найден — загрузите ролик заново');
        }

        $public = Storage::disk('public');
        $public->makeDirectory('chat-clips');
        $name = 'chat-clips/'.Str::random(24);
        $out = $public->path($name.'.mp4');
        $frame = $public->path($name.'.png');

        try {
            $this->run([$bin, '-y', '-v', 'error', '-i', $source, '-t', (string) config('live_chat.clips.show_seconds'),
                '-map', '0:v:0', '-an', '-sn', '-dn', '-map_metadata', '-1',
                '-vf', sprintf("scale='2*round(sqrt(%d*dar)/2)':'2*round(sqrt(%d/dar)/2)',setsar=1,fps=24,format=yuv420p", self::AREA, self::AREA),
                '-c:v', 'libx264', '-profile:v', 'main', '-preset', 'medium', '-threads', '1',
                '-crf', '29', '-maxrate', '400k', '-bufsize', '800k', '-movflags', '+faststart', $out]);
            $this->run([$bin, '-y', '-v', 'error', '-i', $out, '-frames:v', '1', $frame]);
            [$w, $h] = getimagesize($frame);
            $poster = $this->poster($frame, $name);
        } catch (\Throwable $e) {
            $public->delete($name.'.mp4');
            throw $e;
        } finally {
            $public->delete($name.'.png');
        }

        $clip->update([
            'status' => ChatClip::READY, 'error' => null, 'file_path' => $name.'.mp4', 'poster_path' => $poster,
            'bytes' => filesize($out), 'duration' => $this->duration($bin, $out), 'ratio' => round($w / $h, 4), 'source_path' => null,
        ]);
        @unlink($source);
    }

    private function poster(string $frame, string $name): string
    {
        $full = imagecreatefrompng($frame);
        $small = imagescale($full, (int) round(imagesx($full) * 2 / 3), (int) round(imagesy($full) * 2 / 3));
        $webp = function_exists('imagewebp');
        $path = $name.($webp ? '.webp' : '.jpg');
        $file = Storage::disk('public')->path($path);
        $webp ? imagewebp($small, $file, 70) : imagejpeg($small, $file, 75);

        return $path;
    }

    private function duration(string $bin, string $file): float
    {
        $p = new Process([$bin, '-i', $file]);
        $p->run(); // без выходного файла ffmpeg завершается с ошибкой, но длительность печатает

        return preg_match('/Duration: (\d+):(\d+):([\d.]+)/', $p->getErrorOutput(), $m)
            ? (int) $m[1] * 3600 + (int) $m[2] * 60 + (float) $m[3] : 0.0;
    }

    private function run(array $cmd): void
    {
        // Приоритет ниже обычного: сайт на том же сервере важнее.
        $p = new Process(PHP_OS_FAMILY === 'Windows' ? $cmd : ['nice', '-n', '15', ...$cmd]);
        $p->setTimeout(75);
        $p->run();
        if (! $p->isSuccessful()) {
            throw new ProcessFailedException($p);
        }
    }
}
