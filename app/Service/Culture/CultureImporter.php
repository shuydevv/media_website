<?php

namespace App\Service\Culture;

use App\Models\CultureItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Заливка базы тренажёра культуры из docs/culture/culture_base.json
 * (собирает data_culture/tools/build.py). Единственный способ менять
 * экспонаты: правки — в источнике базы, потом сборка и перезаливка.
 * Как PersonImporter: сопоставление по id (slug), пропавшие скрываются
 * (is_active = false), прогресс не трогается. Картинки копируются в
 * storage/app/public/culture/, рядом — квадратные копии для рамок музея.
 */
class CultureImporter
{
    private const FIELDS = [
        'hall', 'kind', 'title', 'author', 'date_label', 'when_label', 'when_q', 'ruler', 'ruler_q', 'year', 'year_from',
        'year_to', 'city', 'style', 'style_group', 'genre', 'fact', 'level', 'bank_hits', 'sort_order', 'image_path',
        'audio', 'video', 'details', 'illustration',
    ];

    /** @return string[] ошибки по-русски; пустой массив — файл можно заливать */
    public static function validate(mixed $data): array
    {
        if (!is_array($data) || !is_array($data['items'] ?? null)) {
            return ['Файл должен быть объектом с полем items.'];
        }

        $halls = array_column(config('culture.halls'), 'period');
        $errors = [];
        $ids = [];
        foreach ($data['items'] as $i => $row) {
            $id = is_array($row) ? ($row['id'] ?? null) : null;
            if (!is_string($id) || $id === '') {
                $errors[] = 'Экспонат №'.($i + 1).': нет поля id.';
                continue;
            }
            $label = "«{$id}»";
            if (isset($ids[$id])) {
                $errors[] = "{$label}: id встречается дважды.";
            }
            $ids[$id] = true;

            foreach (['title', 'fact', 'date'] as $field) {
                if (!is_string($row[$field] ?? null) || trim($row[$field]) === '') {
                    $errors[] = "{$label}: пустое поле {$field}.";
                }
            }
            if (!in_array($row['period'] ?? null, $halls, true)) {
                $errors[] = "{$label}: период «".($row['period'] ?? '')."» не из config('culture.halls').";
            }
            if (!array_key_exists($row['kind'] ?? null, CultureItem::KINDS)) {
                $errors[] = "{$label}: неизвестный вид kind.";
            }
            if (!array_key_exists($row['level'] ?? null, CultureItem::LEVELS)) {
                $errors[] = "{$label}: level — от 1 до ".count(CultureItem::LEVELS).'.';
            }
            if (!is_int($row['year'] ?? null) || !is_int($row['year_from'] ?? null) || !is_int($row['year_to'] ?? null)) {
                $errors[] = "{$label}: нет года year — пересоберите базу build.py.";
            }
        }

        return $errors;
    }

    public function plan(array $data): array
    {
        return $this->run($data, null, true);
    }

    /** @param ?string $imagesRoot папка, относительно которой лежат image и audio */
    public function apply(array $data, ?string $imagesRoot = null): array
    {
        return $this->run($data, $imagesRoot, false);
    }

    /**
     * Медиа сверх базы — docs/culture/extras.json (пишется руками, не build.py):
     * {"audio": {slug: [{file, label, credit}]}, "details": {slug: [{x, y, title, text, draft}]}}.
     * Кладётся в $data['extras'] командой culture:import.
     *
     * @return string[] ошибки
     */
    public static function validateExtras(array $extras, array $ids): array
    {
        $errors = [];
        foreach (['audio', 'video', 'details', 'illustration'] as $key) {
            foreach ($extras[$key] ?? [] as $slug => $list) {
                if (!isset($ids[$slug])) {
                    $errors[] = "extras.{$key}: нет экспоната «{$slug}».";
                }
                if (!is_array($list) || !array_is_list($list)) {
                    $errors[] = "extras.{$key}.{$slug}: нужен список.";
                    continue;
                }
                foreach ($list as $n => $row) {
                    $at = "extras.{$key}.{$slug}[{$n}]";
                    if (in_array($key, ['audio', 'video', 'illustration'], true) && !is_string($row['file'] ?? null)) {
                        $errors[] = "{$at}: нет file.";
                    }
                    if ($key === 'illustration' && !in_array($row['role'] ?? null, ['work', 'author'], true)) {
                        $errors[] = "{$at}: role — work или author.";
                    }
                    if ($key === 'details') {
                        foreach (['x', 'y'] as $c) {
                            if (!is_numeric($row[$c] ?? null) || $row[$c] < 0 || $row[$c] > 100) {
                                $errors[] = "{$at}: {$c} — число от 0 до 100.";
                            }
                        }
                        // fx/fy — центр увеличенного фрагмента (лицо), если кружок стоит ниже детали.
                        foreach (['fx', 'fy'] as $c) {
                            if (isset($row[$c]) && (!is_numeric($row[$c]) || $row[$c] < 0 || $row[$c] > 100)) {
                                $errors[] = "{$at}: {$c} — число от 0 до 100.";
                            }
                        }
                        if (!is_string($row['title'] ?? null) || !is_string($row['text'] ?? null)) {
                            $errors[] = "{$at}: нужны title и text.";
                        }
                    }
                }
            }
        }

        return $errors;
    }

    private function run(array $data, ?string $imagesRoot, bool $dryRun): array
    {
        $rows = $this->rows($data);
        $existing = CultureItem::all()->keyBy('slug');
        $plan = ['added' => [], 'changed' => [], 'removed' => [], 'images' => 0];

        foreach ($rows as $slug => $row) {
            $item = $existing->get($slug);
            if (!$item) {
                $plan['added'][] = $slug;
            } elseif (!$item->is_active || $this->differs($item, $row)) {
                $plan['changed'][] = $slug;
            }
        }
        foreach ($existing as $slug => $item) {
            if ($item->is_active && !isset($rows[$slug])) {
                $plan['removed'][] = $slug;
            }
        }

        if ($dryRun) {
            return $plan;
        }

        if ($imagesRoot !== null) {
            $plan['images'] = $this->copyImages($data, $imagesRoot);
            $this->copyAudio($data, $imagesRoot);
        }

        DB::transaction(function () use ($rows, $existing) {
            foreach ($rows as $slug => $row) {
                CultureItem::updateOrCreate(['slug' => $slug], $row + ['is_active' => true]);
            }
            foreach ($existing as $slug => $item) {
                if (!isset($rows[$slug]) && $item->is_active) {
                    $item->update(['is_active' => false]);
                }
            }
        });

        return $plan;
    }

    /** @return array<string, array> slug => поля culture_items */
    private function rows(array $data): array
    {
        $halls = array_flip(array_column(config('culture.halls'), 'period'));
        $rows = [];
        foreach (array_values($data['items']) as $i => $row) {
            $image = $row['image'] ?? null;
            $audio = $data['extras']['audio'][$row['id']] ?? null;
            $video = $data['extras']['video'][$row['id']] ?? null;
            $details = $data['extras']['details'][$row['id']] ?? null;
            // Иллюстрация для экспоната без своей картинки (книга, открытие, фильм…): только для карточки,
            // в задания не идёт — портрет автора или обложка с названием выдали бы ответ.
            $ill = $data['extras']['illustration'][$row['id']][0] ?? null;
            $rows[$row['id']] = [
                'hall' => (int) $halls[$row['period']],
                'kind' => $row['kind'],
                'title' => trim($row['title']),
                'author' => trim((string) ($row['author'] ?? '')) ?: null,
                'date_label' => trim($row['date']),
                // «Когда» — data_culture/tools/when.py: часть века, правитель и пары для суждений.
                'when_label' => $row['when_label'] ?? null,
                'when_q' => $row['when_q'] ?? null,
                'ruler' => $row['ruler'] ?? null,
                'ruler_q' => $row['ruler_q'] ?? null,
                'year' => (int) $row['year'],
                'year_from' => (int) $row['year_from'],
                'year_to' => (int) $row['year_to'],
                'city' => trim((string) ($row['city'] ?? '')) ?: null,
                'style' => trim((string) ($row['style'] ?? '')) ?: null,
                'style_group' => $row['style_group'] ?? null,
                'genre' => $row['genre'] ?? null,
                'fact' => trim($row['fact']),
                'level' => (int) $row['level'],
                'bank_hits' => max(0, (int) ($row['bank_hits'] ?? 0)),
                'sort_order' => $i + 1,
                'image_path' => $image ? 'culture/'.basename($image) : null,
                'audio' => $audio ? array_map(fn ($t) => [
                    'file' => 'culture/audio/'.basename($t['file']),
                    'label' => trim((string) ($t['label'] ?? '')),
                    'credit' => trim((string) ($t['credit'] ?? '')),
                    // Обложка трека в мини-плеере (docs/culture/covers/) и её источник.
                    'cover' => !empty($t['cover']) ? 'culture/covers/'.basename($t['cover']) : null,
                    'cover_credit' => trim((string) ($t['cover_credit'] ?? '')),
                ], $audio) : null,
                'video' => $video ? array_map(fn ($t) => [
                    'file' => 'culture/video/'.basename($t['file']),
                    'label' => trim((string) ($t['label'] ?? '')),
                    'credit' => trim((string) ($t['credit'] ?? '')),
                    'poster' => !empty($t['poster']) ? 'culture/covers/'.basename($t['poster']) : null,
                ], $video) : null,
                'illustration' => $ill ? [
                    'path' => 'culture/illustrations/'.basename($ill['file']),
                    'role' => $ill['role'],
                    'person' => trim((string) ($ill['person'] ?? '')),
                    'credit' => trim((string) ($ill['credit'] ?? '')),
                ] : null,
                'details' => $details ? array_map(fn ($d) => [
                    'x' => round((float) $d['x'], 1),
                    'y' => round((float) $d['y'], 1),
                    'fx' => round((float) ($d['fx'] ?? $d['x']), 1),
                    'fy' => round((float) ($d['fy'] ?? $d['y']), 1),
                    'title' => trim($d['title']),
                    'text' => trim($d['text']),
                    'draft' => (bool) ($d['draft'] ?? false),
                ], $details) : null,
            ];
        }

        return $rows;
    }

    private function differs(CultureItem $item, array $row): bool
    {
        foreach (self::FIELDS as $field) {
            if ($item->{$field} != $row[$field]) {
                return true;
            }
        }

        return false;
    }

    private function copyImages(array $data, string $root): int
    {
        $disk = Storage::disk('public');
        $copied = 0;
        foreach ($data['items'] as $row) {
            $file = $row['image'] ?? null;
            if (!$file) {
                continue;
            }
            $src = rtrim($root, '/\\').DIRECTORY_SEPARATOR.$file;
            $dst = 'culture/'.basename($file);
            if (!is_file($src)) {
                continue;
            }
            $changed = !$disk->exists($dst) || $disk->size($dst) !== filesize($src);
            if ($changed) {
                $disk->put($dst, file_get_contents($src));
                $copied++;
            }
            foreach (CultureItem::SIZES as $kind => $size) {
                $thumb = CultureItem::thumbPathFor($dst, $kind);
                if ($changed || !$disk->exists($thumb)) {
                    $this->makeThumb($src, $thumb, $size);
                }
            }
        }

        return $copied;
    }

    /**
     * Медиа из extras → storage/app/public/culture/: отрывки (audio/), обложки
     * и постеры (covers/), видео (video/). Копирует, только если файл изменился.
     */
    private function copyAudio(array $data, string $root): void
    {
        $disk = Storage::disk('public');
        $copy = function (?string $file, string $dir) use ($disk, $root) {
            if (!$file) {
                return;
            }
            $src = rtrim($root, '/\\').DIRECTORY_SEPARATOR.$file;
            $dst = 'culture/'.$dir.'/'.basename($file);
            if (is_file($src) && (!$disk->exists($dst) || $disk->size($dst) !== filesize($src))) {
                $disk->put($dst, fopen($src, 'r'));
            }
        };
        foreach ($data['extras']['audio'] ?? [] as $tracks) {
            foreach ($tracks as $t) {
                $copy($t['file'], 'audio');
                $copy($t['cover'] ?? null, 'covers');
            }
        }
        foreach ($data['extras']['illustration'] ?? [] as $list) {
            foreach ($list as $t) {
                $copy($t['file'], 'illustrations');
            }
        }
        foreach ($data['extras']['video'] ?? [] as $tracks) {
            foreach ($tracks as $t) {
                $copy($t['file'], 'video');
                $copy($t['poster'] ?? null, 'covers');
            }
        }
    }

    /** Квадратная копия по центру (WebP). Без GD с WebP копии не будет — возьмётся полная картинка. */
    private function makeThumb(string $src, string $thumb, int $size): void
    {
        if (!function_exists('imagecreatefromwebp') || !function_exists('imagewebp')) {
            return;
        }
        $image = @imagecreatefromwebp($src);
        if (!$image) {
            return;
        }
        $small = imagecreatetruecolor($size, $size);
        imagealphablending($small, false);
        imagesavealpha($small, true);
        $side = min(imagesx($image), imagesy($image));
        imagecopyresampled($small, $image, 0, 0, (int) ((imagesx($image) - $side) / 2), (int) ((imagesy($image) - $side) / 2), $size, $size, $side, $side);

        ob_start();
        imagewebp($small, null, 80);
        Storage::disk('public')->put($thumb, ob_get_clean());
        imagedestroy($image);
        imagedestroy($small);
    }
}
