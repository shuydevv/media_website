<?php

namespace App\Console\Commands;

use App\Service\ImageCompressor;
use App\Service\ImageOptimizer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Разовое пережатие старых фото терминов и обложек в WebP.
 *
 * WebP кладётся рядом с оригиналом (то же имя, другое расширение), в базе
 * меняется только путь. Оригиналы НЕ удаляются: по ним работает --revert, и на
 * них могут ссылаться уже открытые у учеников страницы. Повторный запуск безопасен.
 */
class OptimizeImages extends Command
{
    protected $signature = 'images:optimize
        {--dry-run : Только посчитать, ничего не записывать}
        {--revert : Вернуть в базе пути к оригиналам}';

    protected $description = 'Пережать старые фото терминов и обложки в WebP (оригиналы остаются)';

    /** Таблица, колонка, наибольшая сторона (шире на сайте не показываются). */
    private const TARGETS = [
        ['terms', 'image_path', 960],
        ['posts', 'main_image', 1600],
        ['shpargalkas', 'main_image', 1600],
        ['courses', 'main_image', 1600],
        ['exercises', 'main_image', 1600],
        ['lessons', 'image', 1600],
        ['images', 'name', 1600],
    ];

    private const ORIGINAL = '/\.(jpe?g|png)$/i';

    public function handle(ImageOptimizer $optimizer): int
    {
        if (!$this->option('revert') && !ImageCompressor::webpSupported()) {
            $this->error('GD на сервере собран без WebP — пережать нечем.');

            return self::FAILURE;
        }
        // Раскодированное большое фото занимает сотни МБ (см. ImageCompressor).
        ini_set('memory_limit', '512M');

        foreach (self::TARGETS as [$table, $column, $max]) {
            $this->option('revert')
                ? $this->revert($table, $column)
                : $this->optimize($optimizer, $table, $column, $max);
        }

        return self::SUCCESS;
    }

    private function optimize(ImageOptimizer $optimizer, string $table, string $column, int $max): void
    {
        $disk = Storage::disk('public');
        $before = $after = $done = $kept = $missing = 0;

        foreach ($this->paths($table, $column) as $path) {
            if (!preg_match(self::ORIGINAL, $path)) {
                continue; // уже WebP, внешний адрес и т.п.
            }
            if (!$disk->exists($path)) {
                $missing++;
                continue;
            }

            $webp = preg_replace(self::ORIGINAL, '.webp', $path);
            $size = $disk->size($path);

            if ($disk->exists($webp)) {
                $newSize = $disk->size($webp);
            } else {
                $bytes = $optimizer->toWebp($disk->path($path), $max);
                if ($bytes === null) {
                    $kept++;
                    continue;
                }
                $newSize = strlen($bytes);
                // Путь в базе меняем, только если файл действительно записан.
                if (!$this->option('dry-run') && !$disk->put($webp, $bytes)) {
                    $this->warn("Не записался файл: {$webp}");
                    continue;
                }
            }

            if (!$this->option('dry-run')) {
                DB::table($table)->where($column, $path)->update([$column => $webp]);
            }
            $done++;
            $before += $size;
            $after += $newSize;
        }

        $this->line(sprintf(
            '%s.%s: %d шт., %.1f → %.1f МБ%s%s',
            $table, $column, $done, $before / 1048576, $after / 1048576,
            $kept ? ", оставлены как есть: {$kept}" : '',
            $missing ? ", нет файла: {$missing}" : '',
        ));
    }

    private function revert(string $table, string $column): void
    {
        $disk = Storage::disk('public');
        $done = 0;

        foreach ($this->paths($table, $column) as $path) {
            if (!str_ends_with($path, '.webp')) {
                continue;
            }
            $base = substr($path, 0, -5);
            foreach (['.jpg', '.jpeg', '.png', '.JPG', '.JPEG', '.PNG'] as $ext) {
                if ($disk->exists($base.$ext)) {
                    if (!$this->option('dry-run')) {
                        DB::table($table)->where($column, $path)->update([$column => $base.$ext]);
                    }
                    $done++;
                    break;
                }
            }
        }

        $this->line("{$table}.{$column}: возвращено {$done}");
    }

    /** Через DB, а не модели: нужны и мягко удалённые записи, updated_at не трогаем. */
    private function paths(string $table, string $column): array
    {
        return DB::table($table)->whereNotNull($column)->where($column, '!=', '')->distinct()->pluck($column)->all();
    }
}
