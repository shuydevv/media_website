<?php

namespace App\Service\Statements;

use App\Models\Statement;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Заливка базы «Верных суждений» из JSON (формат —
 * docs/statements/Верные суждения — механика.md). Ключ перезаливки —
 * id суждения. Суждение, пропавшее из файла, не удаляется (на него
 * ссылаются ответы учеников), а получает status = removed и скрывается.
 * Прогресс учеников не трогает.
 *
 * image — путь к картинке от корня проекта (суждения истории о культуре
 * берут её из docs/culture/images); при заливке файл копируется на диск
 * public в statements/.
 *
 * Файл — база одного предмета (StatementSubject): «пропавшие» ищутся только
 * среди его суждений, иначе заливка истории скрыла бы всё обществознание.
 */
class StatementImporter
{
    private const IMAGE_DIR = 'statements';

    /** @return string[] ошибки; пусто — файл можно заливать */
    public static function validate(mixed $data, string $subject = StatementSubject::SOCIAL): array
    {
        if (! is_array($data) || ! isset($data['statements']) || ! is_array($data['statements'])) {
            return ['В файле нет списка statements'];
        }

        $errors = [];
        $seen = [];
        $blocks = array_map('strval', array_keys(StatementSubject::blocks($subject)));

        foreach ($data['statements'] as $i => $row) {
            $where = 'statements['.$i.']'.(isset($row['id']) && is_string($row['id']) ? ' ('.$row['id'].')' : '');

            if (! is_array($row)) {
                $errors[] = "{$where}: не объект";

                continue;
            }
            if (! isset($row['id']) || ! is_string($row['id']) || $row['id'] === '' || mb_strlen($row['id']) > 60) {
                $errors[] = "{$where}: нет id (строка до 60 символов)";
            } elseif (isset($seen[$row['id']])) {
                $errors[] = "{$where}: id повторяется";
            } else {
                $seen[$row['id']] = true;
            }
            $block = $row['block'] ?? null;
            if (! (is_string($block) || is_int($block)) || ! in_array((string) $block, $blocks, true)) {
                $errors[] = "{$where}: block должен быть одним из: ".implode(', ', $blocks);
            }
            if (! isset($row['text']) || ! is_string($row['text']) || trim($row['text']) === '') {
                $errors[] = "{$where}: пустой text";
            }
            if (! isset($row['is_true']) || ! is_bool($row['is_true'])) {
                $errors[] = "{$where}: is_true должен быть true или false";
            }
            $status = $row['status'] ?? null;
            if (! in_array($status, Statement::STATUSES, true)) {
                $errors[] = "{$where}: status должен быть одним из: ".implode(', ', Statement::STATUSES);
            }
            if ($status === Statement::STATUS_ACTIVE && trim((string) ($row['explanation'] ?? '')) === '') {
                $errors[] = "{$where}: у active должно быть пояснение (explanation)";
            }
            if (isset($row['level']) && ! in_array($row['level'], [Statement::LEVEL_BASE, Statement::LEVEL_HARD], true)) {
                $errors[] = "{$where}: level — base или hard";
            }
            if (isset($row['image']) && (! is_string($row['image']) || ! is_file(base_path($row['image'])))) {
                $errors[] = "{$where}: нет файла картинки image";
            }
            foreach (['about', 'explanation', 'correction', 'issue'] as $field) {
                if (isset($row[$field]) && ! is_string($row[$field])) {
                    $errors[] = "{$where}: {$field} — строка или null";
                }
            }
        }

        return $errors;
    }

    /**
     * Что изменится, без записи.
     *
     * @return array{added: int, changed: int, removed: int, active: int}
     */
    public function plan(array $data, string $subject = StatementSubject::SOCIAL): array
    {
        return $this->run($data, $subject, false);
    }

    public function apply(array $data, string $subject = StatementSubject::SOCIAL): array
    {
        return $this->run($data, $subject, true);
    }

    /**
     * id, которые уже заняты суждениями другого предмета: upsert по key
     * перенёс бы их в этот предмет вместе с прогрессом учеников.
     *
     * @return string[]
     */
    public static function foreignKeys(array $data, string $subject): array
    {
        $keys = array_column($data['statements'] ?? [], 'id');

        return Statement::query()
            ->whereIn('key', $keys)
            ->where('subject', '!=', $subject)
            ->pluck('key')
            ->all();
    }

    private function run(array $data, string $subject, bool $write): array
    {
        $existing = Statement::query()->ofSubject($subject)->pluck('hash', 'key');
        $rows = [];
        $added = $changed = 0;
        $now = now();

        foreach ($data['statements'] as $row) {
            $attrs = $this->attributes($row, $subject);
            $old = $existing[$attrs['key']] ?? null;
            if ($old === null) {
                $added++;
            } elseif ($old !== $attrs['hash']) {
                $changed++;
            }
            $rows[] = $attrs + ['created_at' => $now, 'updated_at' => $now];
        }

        $keys = array_column($rows, 'key');
        $removed = Statement::query()
            ->ofSubject($subject)
            ->whereNotIn('key', $keys)
            ->where('status', '!=', 'removed')
            ->count();

        if ($write) {
            $this->copyImages($data['statements']);
            DB::transaction(function () use ($rows, $keys, $subject) {
                $update = array_diff(array_keys($rows[0] ?? []), ['key', 'created_at']);
                foreach (array_chunk($rows, 500) as $chunk) {
                    Statement::query()->upsert($chunk, ['key'], $update);
                }
                Statement::query()
                    ->ofSubject($subject)
                    ->whereNotIn('key', $keys)
                    ->update(['status' => 'removed', 'is_active' => false, 'updated_at' => now()]);
            });
        }

        return [
            'added' => $added,
            'changed' => $changed,
            'removed' => $removed,
            'active' => count(array_filter($rows, fn ($r) => $r['is_active'])),
        ];
    }

    private function attributes(array $row, string $subject): array
    {
        $attrs = [
            'key' => $row['id'],
            'subject' => $subject,
            'block' => (string) $row['block'],
            'about' => $this->text($row['about'] ?? null),
            'text' => trim($row['text']),
            'is_true' => $row['is_true'],
            'explanation' => $this->text($row['explanation'] ?? null),
            'correction' => $this->text($row['correction'] ?? null),
            'level' => $row['level'] ?? Statement::LEVEL_BASE,
            'image_path' => isset($row['image']) ? self::IMAGE_DIR.'/'.basename($row['image']) : null,
            'status' => $row['status'],
            'issue' => $this->text($row['issue'] ?? null),
            'is_active' => $row['status'] === Statement::STATUS_ACTIVE,
            'source_task_id' => $row['source']['task'] ?? null,
            'source_line' => $row['source']['line'] ?? null,
            'theme' => isset($row['source']['theme']) ? mb_substr((string) $row['source']['theme'], 0, 500) : null,
        ];
        $attrs['hash'] = sha1(json_encode($attrs, JSON_UNESCAPED_UNICODE));

        return $attrs;
    }

    /** Как HistImporter::copyImages: копируем новые и изменившиеся файлы. */
    private function copyImages(array $rows): void
    {
        $disk = Storage::disk('public');
        foreach ($rows as $row) {
            if (empty($row['image'])) {
                continue;
            }
            $src = base_path($row['image']);
            $dst = self::IMAGE_DIR.'/'.basename($row['image']);
            if (is_file($src) && (! $disk->exists($dst) || $disk->size($dst) !== filesize($src))) {
                $disk->put($dst, file_get_contents($src));
            }
        }
    }

    private function text(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
