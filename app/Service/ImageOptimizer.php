<?php

namespace App\Service;

/**
 * Лёгкая WebP-копия уже лежащей на диске картинки (images:optimize).
 *
 * В отличие от ImageCompressor (загрузки из форм, белый фон) сохраняет
 * прозрачность и отказывается от результата, если он не легче оригинала.
 */
class ImageOptimizer
{
    /** Байты WebP или null: файл не читается либо WebP вышел не легче. */
    public function toWebp(string $path, int $maxDimension, int $quality = 80): ?string
    {
        $data = @file_get_contents($path);
        $source = $data === false ? false : @imagecreatefromstring($data);
        if (!$source) {
            return null;
        }
        $source = $this->orient($source, $path);

        $width = imagesx($source);
        $height = imagesy($source);
        $ratio = min(1, $maxDimension / max($width, $height));
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $out = imagecreatetruecolor($newWidth, $newHeight);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagecopyresampled($out, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        $ok = imagewebp($out, null, $quality);
        $bytes = (string) ob_get_clean();

        imagedestroy($source);
        imagedestroy($out);

        return $ok && $bytes !== '' && strlen($bytes) < strlen($data) ? $bytes : null;
    }

    /** В WebP поворот из EXIF не попадает — разворачиваем сами пиксели. */
    private function orient(\GdImage $image, string $path): \GdImage
    {
        if (!function_exists('exif_read_data') || !preg_match('/\.jpe?g$/i', $path)) {
            return $image;
        }

        return match ((@exif_read_data($path) ?: [])['Orientation'] ?? 1) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
