<?php

namespace App\Service;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Сжатие загружаемых изображений через GD — расширение уже есть в
 * окружении, отдельный пакет не нужен. Пережимаем в JPEG или WebP
 * (прозрачность всё равно не нужна для фото-контента этого приложения,
 * фон — белый), разница между режимами — насколько агрессивно.
 *
 * WebP — только если GD собран с его поддержкой (webpSupported()), иначе
 * тихо JPEG: путь к файлу хранится целиком, расширение никто не угадывает.
 */
class ImageCompressor
{
    public function __construct(
        private ?int $maxDimension,
        private int $quality,
        private bool $webp = false,
    ) {
    }

    /**
     * Для аватаров: показываются максимум ~64px, качество не важно —
     * режем до 400px и сильно пережимаем.
     */
    public static function forAvatars(): self
    {
        return new self(maxDimension: 400, quality: 75, webp: true);
    }

    /** Обложки уроков: шире карточки урока не показываются — 1600px с запасом на retina. */
    public static function forLessonCovers(): self
    {
        return new self(maxDimension: 1600, quality: 80, webp: true);
    }

    /** Обложки постов, курсов, шпаргалок и картинки внутри постов: колонка сайта — до 1024px. */
    public static function forCovers(): self
    {
        return new self(maxDimension: 1600, quality: 82, webp: true);
    }

    /** Умеет ли сервер и читать, и писать WebP (страница по этому решает, в чём слать файл). */
    public static function webpSupported(): bool
    {
        return function_exists('imagewebp') && function_exists('imagecreatefromwebp');
    }

    private function writesWebp(): bool
    {
        return $this->webp && self::webpSupported();
    }

    /**
     * Для картинок заданий (схемы, сканы с мелким текстом) — разрешение не трогаем, только
     * кодируем в WebP с высоким качеством: файл худеет за счёт лишних
     * данных кодирования, а не за счёт видимой детализации.
     */
    public static function forContent(): self
    {
        return new self(maxDimension: null, quality: 90, webp: true);
    }

    /** Сжимает и сразу сохраняет на диск, возвращает путь (для замены на месте старого ->store()). */
    public function storeAs(UploadedFile $file, string $directory, string $disk = 'public'): string
    {
        $bytes = $this->compress($file);
        // По содержимому, а не по настройке: слишком большая картинка выходит в JPEG.
        $ext = str_starts_with($bytes, 'RIFF') ? '.webp' : '.jpg';
        $filename = trim($directory, '/') . '/' . Str::random(40) . $ext;
        Storage::disk($disk)->put($filename, $bytes);

        return $filename;
    }

    /** Возвращает сырые байты сжатого JPEG/WebP. */
    public function compress(UploadedFile $file): string
    {
        // Декодирование в truecolor-битмап современного фото с телефона
        // (это ДО ресайза, даже если ресайза в итоге не будет) само по
        // себе может занимать сотни МБ — размер входного JPEG-файла тут
        // ни при чём, только пиксельные размеры. На дефолтном memory_limit
        // это реально падает с "Allowed memory size exhausted" на больших
        // фото. Поднимаем лимит только на время этой операции; ini_set
        // тихо возвращает false, если запрещён хостингом — тогда просто
        // останемся на прежнем лимите.
        $previousLimit = ini_get('memory_limit');
        ini_set('memory_limit', '512M');

        try {
            return $this->doCompress($file);
        } finally {
            ini_set('memory_limit', $previousLimit);
        }
    }

    private function doCompress(UploadedFile $file): string
    {
        $source = $this->readImage($file);
        if (!$source) {
            // Формат, который GD не читает (HEIC с айфона и т.п.), или битый файл:
            // раньше это был 500 на imagesx(false).
            throw new UnreadableImageException('GD не смог прочитать изображение ' . $file->getMimeType());
        }
        $source = $this->applyExifOrientation($source, $file);

        $width = imagesx($source);
        $height = imagesy($source);

        if ($this->maxDimension !== null) {
            $ratio = min(1, $this->maxDimension / max($width, $height));
        } else {
            $ratio = 1; // без ресайза — оставляем исходные пиксельные размеры
        }
        $newWidth = max(1, (int) round($width * $ratio));
        $newHeight = max(1, (int) round($height * $ratio));

        $resized = imagecreatetruecolor($newWidth, $newHeight);
        // Белый фон — прозрачность PNG/WebP всё равно не переживёт конвертацию в JPEG.
        $white = imagecolorallocate($resized, 255, 255, 255);
        imagefill($resized, 0, 0, $white);
        imagecopyresampled($resized, $source, 0, 0, 0, 0, $newWidth, $newHeight, $width, $height);

        ob_start();
        // Формат WebP не бывает больше 16383px по стороне (длинные скриншоты).
        if ($this->writesWebp() && max($newWidth, $newHeight) <= 16383) {
            imagewebp($resized, null, $this->quality);
        } else {
            imagejpeg($resized, null, $this->quality);
        }
        $bytes = ob_get_clean();

        imagedestroy($source);
        imagedestroy($resized);

        return $bytes;
    }

    /** @return \GdImage */
    private function readImage(UploadedFile $file)
    {
        $path = $file->getRealPath();
        $mime = (string) $file->getMimeType();

        return match (true) {
            str_contains($mime, 'png') => @imagecreatefrompng($path),
            str_contains($mime, 'webp') => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            str_contains($mime, 'gif') => @imagecreatefromgif($path),
            default => @imagecreatefromjpeg($path),
        };
    }

    /**
     * Разворачиваем по EXIF Orientation — иначе фото, снятые на телефон
     * в портретной ориентации, после ресайза часто оказываются набок.
     *
     * @return \GdImage
     */
    private function applyExifOrientation($image, UploadedFile $file)
    {
        $mime = (string) $file->getMimeType();
        if (!str_contains($mime, 'jpeg') || !function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($file->getRealPath());
        $orientation = $exif['Orientation'] ?? 1;

        return match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }
}
