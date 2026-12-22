<?php

namespace App\Console\Commands;

use App\Service\Bank\BankImporter;
use App\Service\Bank\TaskSubject;
use Illuminate\Console\Command;

class ImportBank extends Command
{
    protected $signature = 'bank:import
        {path? : Путь к JSON (по умолчанию config task_trainer.path)}
        {--subject=social : Предмет станции — social, history или oge (файл и категория берутся по нему)}
        {--category= : id категории (по умолчанию — обществознание ЕГЭ по названию; банк ОГЭ — только с id категории ОГЭ)}
        {--dry-run : Только проверить файл и показать, что изменится}';

    protected $description = 'Заливает задания ЕГЭ (docs/bank/tasks.json) или ОГЭ (docs/bank_oge/tasks.json + --category) в банк; правки в админке не перетирает';

    public function handle(BankImporter $importer): int
    {
        $subject = (string) $this->option('subject');
        if (! TaskSubject::exists($subject)) {
            $this->error('Неизвестный предмет: '.$subject.'. Есть: '.implode(', ', TaskSubject::all()));

            return self::FAILURE;
        }
        $path = $this->argument('path') ?? TaskSubject::get($subject, 'path');
        if (! is_file($path)) {
            $path = base_path($path);
        }
        if (! is_file($path)) {
            $this->error('Файл не найден: '.($this->argument('path') ?? TaskSubject::get($subject, 'path')));

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($path), true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->error('Файл не читается как JSON: '.json_last_error_msg());

            return self::FAILURE;
        }

        $fileSubject = $data['subject'] ?? TaskSubject::SOCIAL;
        if ($fileSubject !== $subject) {
            $this->error("Файл — банк «{$fileSubject}», а выбран предмет «{$subject}». Укажите --subject={$fileSubject}");

            return self::FAILURE;
        }

        $errors = BankImporter::validate($data);
        if ($errors) {
            $this->error('Файл не принят, ошибок: '.count($errors));
            foreach (array_slice($errors, 0, 50) as $error) {
                $this->line('  '.$error);
            }

            return self::FAILURE;
        }

        $category = BankImporter::findCategory($this->option('category') ? (int) $this->option('category') : null, $subject);
        if (! $category) {
            $this->error('Не нашлась категория предмета. Укажите её id: --category=ID');

            return self::FAILURE;
        }

        // Файл ОГЭ в категорию ЕГЭ (и наоборот) — почти наверняка ошибка.
        $fileExam = $data['exam'] ?? 'ege';
        if ($fileExam !== $category->exam) {
            $this->error("Файл — банк {$fileExam}, а категория «{$category->title}» — {$category->exam}. Укажите нужную: --category=ID");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        try {
            $stats = $dryRun
                ? $importer->plan($data, $category)
                : $importer->apply($data, $category, dirname($path).DIRECTORY_SEPARATOR.'images');
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info(($dryRun ? 'Пробный прогон, база не менялась' : 'Залито').' — категория «'.$category->title.'»:');
        $this->line(sprintf(
            '  новых %d, изменённых %d, без изменений %d, правил автор (не тронуты) %d, скрыто (нет в файле) %d',
            $stats['added'], $stats['changed'], $stats['kept'], $stats['edited'], $stats['hidden']
        ));
        $this->line(sprintf('  в тренажёре — %d; создано критериев номеров — %d', $stats['active'], $stats['criteria']));

        return self::SUCCESS;
    }
}
