<?php

namespace App\Console\Commands;

use App\Service\ImageCompressor;
use App\Service\ImageOptimizer;
use App\Service\StaticImages;
use Illuminate\Console\Command;

/**
 * Тяжёлые картинки оформления → WebP + замена ссылок в коде (App\Service\StaticImages).
 * Запускается на своём компьютере, результат коммитится. --check — для
 * .githooks/pre-commit; то же сторожит tests/Feature/Console/StaticImagesTest.
 */
class StaticImagesToWebp extends Command
{
    protected $signature = 'images:static
        {images?* : Переделать WebP этих картинок заново (заменили оригинал), например img/plane.png}
        {--check : Только проверить, ничего не менять}';

    protected $description = 'Перевести тяжёлые JPG/PNG из public/img в WebP и поправить ссылки в коде';

    public function handle(ImageOptimizer $optimizer): int
    {
        $static = new StaticImages(base_path());

        if ($this->option('check')) {
            return $this->check($static->heavy());
        }
        if (!ImageCompressor::webpSupported()) {
            $this->error('GD собран без WebP.');

            return self::FAILURE;
        }
        ini_set('memory_limit', '512M');

        $given = array_map(
            fn ($p) => preg_replace('~^/?(public/)?~', '', str_replace('\\', '/', $p)),
            $this->argument('images'),
        );
        $failed = false;
        foreach ($given ?: array_keys($static->heavy()) as $image) {
            if (!preg_match('~^img/(?!.*\.\.).+\.(jpe?g|png)$~i', $image) || !is_file($static->path($image))) {
                $this->error("Нет такой картинки в public/img: {$image}");
                $failed = true;
                continue;
            }
            $webp = $static->convert($image, $optimizer, force: $given !== []);
            if ($webp === null) {
                $this->warn("{$image}: WebP не получился легче. Уменьшите картинку или добавьте её в StaticImages::EXCEPT.");
                $failed = true;
                continue;
            }
            $files = $static->relink($image);
            $this->line(sprintf(
                '%s: %d → %d КБ%s',
                $image, filesize($static->path($image)) / 1024, filesize($static->path($webp)) / 1024,
                $files ? ', ссылки: '.implode(', ', $files) : '',
            ));
        }

        $this->info('Готово. Закоммитьте новые .webp вместе с изменёнными файлами.');

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function check(array $heavy): int
    {
        if (!$heavy) {
            return self::SUCCESS;
        }
        $this->error('На сайте стоят тяжёлые JPG/PNG (больше '.(StaticImages::MAX_BYTES / 1024).' КБ):');
        foreach ($heavy as $image => $files) {
            $this->line("  {$image} — ".implode(', ', $files));
        }
        $this->line('Исправить: php artisan images:static, затем git add и коммит ещё раз.');

        return self::FAILURE;
    }
}
