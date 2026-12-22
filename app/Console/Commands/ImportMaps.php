<?php

namespace App\Console\Commands;

use App\Service\Maps\MapImporter;
use Illuminate\Console\Command;

class ImportMaps extends Command
{
    protected $signature = 'maps:import {--base=docs/maps/maps_base.json} {--images=docs/maps/images}';

    protected $description = 'Заливает карты тренажёра карт из docs/maps (картинки — в storage/app/public/maps)';

    public function handle(MapImporter $importer): int
    {
        $r = $importer->import(base_path($this->option('base')), base_path($this->option('images')));
        $this->info("Готово: карт {$r['maps']}, скопировано картинок {$r['copied']}.");

        return self::SUCCESS;
    }
}
