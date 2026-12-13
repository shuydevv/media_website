<?php

namespace App\Console\Commands;

use App\Service\Culture\CultureImporter;
use Illuminate\Console\Command;

class ImportCulture extends Command
{
    protected $signature = 'culture:import
        {path=docs/culture/culture_base.json : Путь к JSON с экспонатами (от корня приложения или абсолютный)}
        {--dry-run : Только показать, что изменится, без записи в базу}';

    protected $description = 'Заливает базу тренажёра культуры из JSON и копирует картинки; прогресс учеников не трогает';

    public function handle(CultureImporter $importer): int
    {
        $path = $this->argument('path');
        if (!is_file($path)) {
            $path = base_path($path);
        }
        if (!is_file($path)) {
            $this->error('Файл не найден: '.$this->argument('path'));

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('Файл не читается как JSON: '.json_last_error_msg());

            return self::FAILURE;
        }

        $errors = CultureImporter::validate($data);
        if ($errors) {
            $this->error('Файл не принят, ошибок: '.count($errors));
            foreach ($errors as $error) {
                $this->line('  '.$error);
            }

            return self::FAILURE;
        }

        // Медиа сверх базы (отрывки, детали картин) — extras.json рядом с базой.
        $extrasPath = dirname($path).DIRECTORY_SEPARATOR.'extras.json';
        if (is_file($extrasPath)) {
            $extras = json_decode((string) file_get_contents($extrasPath), true);
            if (!is_array($extras)) {
                $this->error('extras.json не читается как JSON: '.json_last_error_msg());

                return self::FAILURE;
            }
            $extraErrors = CultureImporter::validateExtras($extras, array_flip(array_column($data['items'], 'id')));
            if ($extraErrors) {
                $this->error('extras.json не принят, ошибок: '.count($extraErrors));
                foreach ($extraErrors as $error) {
                    $this->line('  '.$error);
                }

                return self::FAILURE;
            }
            $data['extras'] = $extras;
        }

        $dryRun = (bool) $this->option('dry-run');
        $plan = $dryRun ? $importer->plan($data) : $importer->apply($data, dirname($path));

        $this->info($dryRun ? 'Пробный прогон, база не менялась:' : 'Залито:');
        $this->line(sprintf(
            '  экспонаты: новых %d, изменённых %d, скрытых %d%s',
            count($plan['added']), count($plan['changed']), count($plan['removed']),
            $dryRun ? '' : ', картинок скопировано '.$plan['images']
        ));
        foreach (['changed' => 'Изменены', 'removed' => 'Скрыты'] as $key => $title) {
            if ($plan[$key]) {
                $this->line("  {$title}: ".implode(', ', $plan[$key]));
            }
        }

        return self::SUCCESS;
    }
}
