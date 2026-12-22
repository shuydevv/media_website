<?php

namespace App\Service\Maps;

use App\Models\HistMap;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Заливка карт: docs/maps/maps_base.json (собирает data_maps/tools/build.py
 * вне репозитория — руками не править) + картинки docs/maps/images/ →
 * storage/app/public/maps/. Ключ перезаливки — slug; карты, которых нет в
 * базе, выключаются (прогресс учеников не трогается).
 */
class MapImporter
{
    public function import(string $base, string $imagesDir): array
    {
        $json = json_decode((string) file_get_contents($base), true);
        if (!is_array($json) || !isset($json['maps'])) {
            throw new RuntimeException('Нет списка maps в '.$base);
        }
        $disk = Storage::disk('public');
        $copied = 0;
        $copy = function (?string $file) use ($disk, $imagesDir, &$copied) {
            if (!$file) {
                return null;
            }
            $src = rtrim($imagesDir, '/\\').'/'.$file;
            if (!is_file($src)) {
                throw new RuntimeException('Нет картинки '.$src);
            }
            $dst = 'maps/'.$file;
            if (!$disk->exists($dst) || $disk->size($dst) !== filesize($src)) {
                $disk->put($dst, file_get_contents($src));
                $copied++;
            }

            return $dst;
        };

        $seen = [];
        DB::transaction(function () use ($json, $copy, &$seen) {
            foreach ($json['maps'] as $i => $m) {
                foreach (['slug', 'epoch', 'level', 'topic', 'title'] as $k) {
                    if (empty($m[$k])) {
                        throw new RuntimeException("Карта #{$i}: нет поля {$k}");
                    }
                }
                $data = [
                    'points' => $m['points'] ?? [],
                    'keys' => $m['keys'] ?? [],
                    'remember' => $m['remember'] ?? [],
                    'notes' => $m['notes'] ?? [],
                    'marks' => $m['marks'] ?? [],
                    'family' => $m['family'] ?? $m['topic'],
                    'variants' => array_map(fn ($v) => ['image' => $copy($v['image'])] + $v, $m['variants'] ?? []),
                    'tasks' => array_map(function ($t) use ($copy) {
                        $t['images'] = array_map($copy, $t['images'] ?? []);

                        return $t;
                    }, $m['tasks'] ?? []),
                ];
                HistMap::updateOrCreate(['slug' => $m['slug']], [
                    'epoch' => (int) $m['epoch'],
                    'level' => (int) $m['level'],
                    'topic' => $m['topic'],
                    'title' => $m['title'],
                    'date_label' => $m['date'] ?? null,
                    'image_path' => $copy($m['image'] ?? null),
                    'image_w' => (int) ($m['w'] ?? 0),
                    'image_h' => (int) ($m['h'] ?? 0),
                    'data' => $data,
                    'bank_count' => (int) ($m['bank_count'] ?? 0),
                    'source' => $m['source'] ?? 'sheet',
                    'sort_order' => $i,
                    'is_active' => true,
                ]);
                $seen[] = $m['slug'];
            }
            HistMap::whereNotIn('slug', $seen)->update(['is_active' => false]);
        });

        return ['maps' => count($seen), 'copied' => $copied];
    }
}
