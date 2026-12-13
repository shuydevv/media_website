<?php

namespace Tests\Unit;

use App\Service\Culture\CultureImporter;
use PHPUnit\Framework\TestCase;

/** docs/culture/extras.json: проверка формата и что живой файл проходит. */
class CultureExtrasTest extends TestCase
{
    public function test_bad_rows_are_reported(): void
    {
        $errors = CultureImporter::validateExtras([
            'audio' => ['nope' => [['label' => 'x']]],
            'details' => ['pic' => [['x' => 120, 'y' => 5, 'title' => 'a']]],
        ], ['pic' => true]);

        $this->assertCount(4, $errors); // нет экспоната, нет file, x вне 0–100, нет text
    }

    public function test_live_file_is_valid_and_audio_exists(): void
    {
        $root = dirname(__DIR__, 2).'/docs/culture';
        $base = json_decode(file_get_contents($root.'/culture_base.json'), true);
        $extras = json_decode(file_get_contents($root.'/extras.json'), true);

        $this->assertSame([], CultureImporter::validateExtras($extras, array_flip(array_column($base['items'], 'id'))));
        foreach ($extras['audio'] as $tracks) {
            foreach ($tracks as $t) {
                $this->assertFileExists($root.'/'.$t['file']);
            }
        }
    }
}
