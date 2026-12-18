<?php

namespace Tests\Feature\Console;

use App\Support\ImageSize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OptimizeImagesTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    /** Шумная картинка: JPEG/PNG заведомо тяжелее WebP. */
    private function putImage(string $path, int $w, int $h, bool $transparent = false): void
    {
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        mt_srand(1);
        for ($x = 0; $x < $w; $x += 8) {
            for ($y = 0; $y < $h; $y += 8) {
                imagefilledrectangle($im, $x, $y, $x + 7, $y + 7, imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
            }
        }
        if ($transparent) {
            imagefilledrectangle($im, 0, 0, 63, 63, imagecolorallocatealpha($im, 0, 0, 0, 127));
        }
        ob_start();
        $transparent ? imagepng($im, null, 0) : imagejpeg($im, null, 100);
        Storage::disk('public')->put($path, ob_get_clean());
    }

    private function image(string $name): int
    {
        return DB::table('images')->insertGetId(['name' => $name, 'original_name' => 'kalka-1.jpg']);
    }

    private function storedName(int $id): string
    {
        return DB::table('images')->where('id', $id)->value('name');
    }

    /** @test */
    public function converts_keeps_the_original_and_reverts()
    {
        $this->putImage('images/a.jpg', 2000, 1000);
        $id = $this->image('images/a.jpg');

        $this->artisan('images:optimize', ['--dry-run' => true])->assertSuccessful();
        $this->assertSame('images/a.jpg', $this->storedName($id));
        Storage::disk('public')->assertMissing('images/a.webp');

        $this->artisan('images:optimize')->assertSuccessful();
        $this->artisan('images:optimize')->assertSuccessful(); // повтор ничего не ломает
        $this->assertSame('images/a.webp', $this->storedName($id));
        Storage::disk('public')->assertExists('images/a.jpg');
        $size = getimagesize(Storage::disk('public')->path('images/a.webp'));
        $this->assertSame([1600, 800, IMAGETYPE_WEBP], array_slice($size, 0, 3));

        $this->artisan('images:optimize', ['--revert' => true])->assertSuccessful();
        $this->assertSame('images/a.jpg', $this->storedName($id));
    }

    /** @test */
    public function transparency_survives_and_broken_or_missing_files_are_left_alone()
    {
        $this->putImage('images/t.png', 400, 400, true);
        Storage::disk('public')->put('images/broken.jpg', 'не картинка');
        $png = $this->image('images/t.png');
        $broken = $this->image('images/broken.jpg');
        $missing = $this->image('images/gone.jpg');
        $uploaded = $this->image('images/new.webp');

        $this->artisan('images:optimize')->assertSuccessful();

        $this->assertSame('images/t.webp', $this->storedName($png));
        $im = imagecreatefromwebp(Storage::disk('public')->path('images/t.webp'));
        $this->assertGreaterThan(120, imagecolorsforindex($im, imagecolorat($im, 20, 20))['alpha']);
        $this->assertSame('images/broken.jpg', $this->storedName($broken));
        $this->assertSame('images/gone.jpg', $this->storedName($missing));

        // Загружено сразу в WebP — оригинала рядом нет, откат не трогает.
        $this->artisan('images:optimize', ['--revert' => true])->assertSuccessful();
        $this->assertSame('images/new.webp', $this->storedName($uploaded));
    }

    /** @test */
    public function size_attributes_only_for_own_existing_files()
    {
        [$w, $h] = getimagesize(public_path('img/tg-3d.webp'));
        $this->assertSame("width=\"{$w}\" height=\"{$h}\"", (string) ImageSize::attrs(asset('img/tg-3d.webp')));
        $this->assertSame('', (string) ImageSize::attrs('https://example.com/nope.jpg'));
        $this->assertSame('', (string) ImageSize::attrs('/../.env'));
        $this->assertSame('', (string) ImageSize::attrs(null));
    }

    /** @test */
    public function term_photo_is_stored_as_webp_with_a_separate_blurred_copy()
    {
        $this->putImage('src.jpg', 1344, 768);
        $term = new class extends \App\Models\Term {
            public function save(array $options = []): bool
            {
                return true;
            }
        };

        (new \App\Service\Terms\TermPhotoStore())->store($term, Storage::disk('public')->path('src.jpg'));

        $this->assertStringEndsWith('.webp', $term->image_path);
        $this->assertStringEndsWith('-b.jpg', $term->image_blur_path);
        Storage::disk('public')->assertExists([$term->image_path, $term->image_blur_path]);
        $this->assertSame(960, getimagesize(Storage::disk('public')->path($term->image_path))[0]);
    }
}
