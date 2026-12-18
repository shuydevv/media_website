<?php

namespace Tests\Feature\Console;

use App\Service\ImageCompressor;
use App\Service\ImageOptimizer;
use App\Service\StaticImages;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StaticImagesTest extends TestCase
{
    /** @test */
    public function site_has_no_heavy_jpg_or_png()
    {
        $this->assertSame([], (new StaticImages(base_path()))->heavy(), 'Запустите: php artisan images:static');
    }

    /** @test */
    public function finds_converts_and_relinks_only_real_references()
    {
        $root = str_replace('\\', '/', sys_get_temp_dir()).'/static-images-'.uniqid();
        try {
            foreach (['public/img/trial', 'resources/views', 'resources/css'] as $dir) {
                File::makeDirectory("$root/$dir", 0755, true);
            }
            $im = imagecreatetruecolor(600, 600);
            mt_srand(1);
            for ($i = 0; $i < 3600; $i++) {
                $x = $i % 60 * 10;
                $y = intdiv($i, 60) * 10;
                imagefilledrectangle($im, $x, $y, $x + 9, $y + 9, mt_rand(0, 0xFFFFFF));
            }
            foreach (['big (1) 2', 'css', 'comment', 'trial/og'] as $name) {
                imagepng($im, "$root/public/img/$name.png", 0);
            }
            file_put_contents("$root/public/img/small.png", 'x');
            $view = "$root/resources/views/a.blade.php";
            file_put_contents($view, "{{-- из img/comment.png --}}<img src=\"{{ asset('img/big (1) 2.png') }}\"><img src=\"/img/small.png\"><meta content=\"img/trial/og.png\">");
            file_put_contents("$root/resources/css/a.css", 'a{background:url(/img/css.png)}');

            $static = new StaticImages($root);
            $this->assertSame([
                'img/big (1) 2.png' => ['resources/views/a.blade.php'],
                'img/css.png' => ['resources/css/a.css'],
            ], $static->heavy());

            foreach (array_keys($static->heavy()) as $image) {
                $this->assertNotNull($static->convert($image, new ImageOptimizer()));
                $static->relink($image);
            }

            $this->assertSame([], $static->heavy());
            $this->assertFileExists("$root/public/img/big (1) 2.webp");
            $this->assertSame('a{background:url(/img/css.webp)}', file_get_contents("$root/resources/css/a.css"));
            $this->assertStringContainsString("{{-- из img/comment.png --}}<img src=\"{{ asset('img/big (1) 2.webp') }}\"><img src=\"/img/small.png\">", file_get_contents($view));
        } finally {
            File::deleteDirectory($root);
        }
    }

    /** @test */
    public function task_pictures_are_saved_as_webp_without_resizing_but_huge_ones_as_jpeg()
    {
        Storage::fake('public');

        $path = ImageCompressor::forContent()->storeAs(UploadedFile::fake()->image('scan.png', 2400, 1200), 'homework_images');
        $this->assertStringEndsWith('.webp', $path);
        $this->assertSame([2400, 1200, IMAGETYPE_WEBP], array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 3));

        // Выше предела WebP (16383px) — иначе сохранился бы пустой файл.
        $path = ImageCompressor::forContent()->storeAs(UploadedFile::fake()->image('long.png', 20, 16400), 'homework_images');
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame([20, 16400, IMAGETYPE_JPEG], array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 3));
    }
}
