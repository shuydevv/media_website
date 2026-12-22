<?php

namespace App\Console\Commands;

use App\Models\LibraryBook;
use App\Service\Library\Library;
use App\Service\Library\LibraryImporter;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

class ImportLibrary extends Command
{
    protected $signature = 'library:import
        {path=docs/library : Папка с книгами (от корня приложения или абсолютная)}
        {--dry-run : Только проверить файлы и показать, что изменится}';

    protected $description = 'Заливает книги библиотеки из JSON; новые — черновиками, статус и прогресс не трогает';

    public function handle(LibraryImporter $importer, Library $library): int
    {
        $path = (string) $this->argument('path');
        $dir = is_dir($path) ? $path : base_path($path);
        $files = glob($dir.'/*/*.json') ?: [];
        if (! $files) {
            $this->error('Книг не нашлось: '.$dir);

            return self::FAILURE;
        }

        // Сначала проверяем все файлы: половину библиотеки не заливаем.
        $books = [];
        $failed = false;
        foreach ($files as $file) {
            $book = json_decode((string) file_get_contents($file), true);
            foreach (LibraryImporter::validate($book) as $error) {
                $failed = true;
                $this->error(basename($file).': '.$error);
            }
            // Свои картинки — docs/library/images, остальные уже лежат в storage.
            foreach (is_array($book) ? LibraryImporter::images($book) : [] as $image) {
                if (str_starts_with($image, 'library/') && ! is_file($dir.'/images/'.substr($image, 8))) {
                    $failed = true;
                    $this->error(basename($file).": нет картинки {$image}");
                }
            }
            $books[] = $book;
        }
        if ($failed) {
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $count = ['created' => 0, 'updated' => 0, 'same' => 0];
        foreach ($books as $book) {
            $count[$importer->apply($book, $dryRun)]++;
        }
        $this->info("Книги: новых {$count['created']}, изменённых {$count['updated']}, без изменений {$count['same']}");

        if (! $dryRun) {
            if (is_dir($dir.'/images')) {
                File::copyDirectory($dir.'/images', Storage::disk('public')->path('library'));
            }
            foreach (LibraryBook::orderBy('subject')->orderBy('position')->get() as $row) {
                if (! $library->hasFinal($row)) {
                    $this->warn("«{$row->title}»: в банке мало заданий по темам книги — финала не будет");
                }
            }
        }

        return self::SUCCESS;
    }
}
