<?php

namespace App\Service;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Картинки оформления (public/img), на которые ссылается код: ищет тяжёлые
 * JPG/PNG и переводит их в WebP вместе со ссылками.
 *
 * Считаются только адреса целиком в кавычках или url(...) — упоминания в
 * комментариях («из img/characters/….png») и исходники, на которые код не
 * ссылается, не трогаем. Адреса, собранные по кускам (маскот, фоны), не видны:
 * там код сам берёт .webp, если он лежит рядом.
 */
class StaticImages
{
    public const MAX_BYTES = 100 * 1024;

    /** Остаются в JPG: превью ссылок в мессенджерах и картинки Telegram-бота. */
    public const EXCEPT = ['img/trial/', 'img/bot_content/'];

    private const SOURCES = ['resources/views', 'resources/css', 'resources/js', 'app', 'config', 'public/js', 'public/css'];

    private const QUOTED = '~(["\'])(/?)(img/[^"\'\r\n]+?\.(?:jpe?g|png))\1~i';

    private const CSS_URL = '~(url\(\s*)(/?)(img/[^"\')\r\n]+?\.(?:jpe?g|png))(?=\s*\))~i';

    public function __construct(private string $root)
    {
    }

    /** @return array<string, list<string>> картинка => файлы кода, где она стоит */
    public function heavy(): array
    {
        $found = [];
        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($this->root.'/'.$file);
            foreach ([self::QUOTED, self::CSS_URL] as $pattern) {
                preg_match_all($pattern, $code, $m);
                foreach (array_unique($m[3]) as $image) {
                    if ($this->isHeavy($image)) {
                        $found[$image][] = $file;
                    }
                }
            }
        }
        ksort($found);

        return array_map(fn ($files) => array_values(array_unique($files)), $found);
    }

    /**
     * Делает WebP рядом с оригиналом. Готовый не перезаписывает без $force.
     *
     * @return string|null путь WebP или null: файл не читается либо WebP не легче
     */
    public function convert(string $image, ImageOptimizer $optimizer, bool $force = false): ?string
    {
        $webp = self::webpName($image);
        if (is_file($this->path($webp)) && !$force) {
            return $webp;
        }
        $bytes = $optimizer->toWebp($this->path($image), 1600, 82);

        return $bytes !== null && file_put_contents($this->path($webp), $bytes) !== false ? $webp : null;
    }

    /** Меняет ссылки на картинку в коде. @return list<string> изменённые файлы */
    public function relink(string $image): array
    {
        $changed = [];
        $webp = self::webpName($image);
        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($this->root.'/'.$file);
            $new = preg_replace_callback(self::QUOTED, fn ($m) => $m[3] === $image ? $m[1].$m[2].$webp.$m[1] : $m[0], $code);
            $new = preg_replace_callback(self::CSS_URL, fn ($m) => $m[3] === $image ? $m[1].$m[2].$webp : $m[0], $new);
            if ($new !== $code) {
                file_put_contents($this->root.'/'.$file, $new);
                $changed[] = $file;
            }
        }

        return $changed;
    }

    public static function webpName(string $image): string
    {
        return preg_replace('/\.(jpe?g|png)$/i', '.webp', $image);
    }

    public function path(string $image): string
    {
        return $this->root.'/public/'.$image;
    }

    private function isHeavy(string $image): bool
    {
        foreach (self::EXCEPT as $prefix) {
            if (str_starts_with($image, $prefix)) {
                return false;
            }
        }

        return is_file($this->path($image)) && filesize($this->path($image)) > self::MAX_BYTES;
    }

    /** @return list<string> */
    private function sourceFiles(): array
    {
        $files = [];
        foreach (self::SOURCES as $dir) {
            if (!is_dir($this->root.'/'.$dir)) {
                continue;
            }
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->root.'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
                if (preg_match('/\.(php|css|js)$/', $file->getFilename())) {
                    $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($this->root) + 1));
                }
            }
        }

        return $files;
    }
}
