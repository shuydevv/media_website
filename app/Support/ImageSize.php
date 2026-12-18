<?php

namespace App\Support;

use Illuminate\Support\HtmlString;

/**
 * width/height для <img>: браузер заранее знает пропорции и держит место под
 * картинку, страница не прыгает при загрузке. Читается только заголовок файла.
 *
 * {{ ImageSize::attrs($url) }} — адрес или путь от public/. Чужой адрес или
 * отсутствующий файл — пустая строка.
 */
class ImageSize
{
    public static function attrs(?string $url): HtmlString
    {
        $path = rawurldecode((string) parse_url((string) $url, PHP_URL_PATH));
        if ($path === '' || str_contains($path, '..') || !is_file($file = public_path(ltrim($path, '/')))) {
            return new HtmlString('');
        }
        $size = @getimagesize($file);

        return new HtmlString($size && $size[0] && $size[1] ? "width=\"{$size[0]}\" height=\"{$size[1]}\"" : '');
    }
}
