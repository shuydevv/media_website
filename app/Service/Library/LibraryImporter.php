<?php

namespace App\Service\Library;

use App\Models\LibraryBook;
use App\Service\Bank\TaskSubject;

/**
 * Заливка книг из docs/library/{history,social}/*.json. Ключ — subject + key.
 * Содержание перезаписывается файлом, статус (черновик / открыта) и
 * прогресс учеников не трогаются; книга, которой нет в файлах, остаётся.
 */
class LibraryImporter
{
    /** Блоки карточки => обязательное поле. */
    private const BLOCKS = [
        'p' => 'text', 'trap' => 'text', 'quote' => 'text', 'term' => 'text',
        'list' => 'items', 'chain' => 'items', 'dates' => 'items', 'people' => 'items',
        'compare' => 'columns', 'table' => 'rows',
    ];

    private const FORMS = ['choice', 'order', 'tf', 'map'];

    /** @return string[] ошибки; пусто — книгу можно заливать */
    public static function validate(mixed $book): array
    {
        if (! is_array($book)) {
            return ['не читается как JSON'];
        }
        $errors = [];
        foreach (['key', 'subject', 'title', 'section', 'chapters'] as $field) {
            if (empty($book[$field])) {
                $errors[] = "нет поля {$field}";
            }
        }
        if ($errors) {
            return $errors;
        }
        if (! TaskSubject::exists($book['subject'])) {
            $errors[] = "неизвестный предмет {$book['subject']}";
        }

        $chapters = [];
        $keys = [];
        $cards = [];
        $refs = [];
        foreach ($book['chapters'] as $c => $chapter) {
            $at = 'глава '.($chapter['key'] ?? $c + 1);
            if (empty($chapter['key']) || empty($chapter['title']) || empty($chapter['steps'])) {
                $errors[] = "{$at}: нужны key, title и steps";

                continue;
            }
            if (isset($chapters[$chapter['key']])) {
                $errors[] = "{$at}: ключ главы повторяется";
            }
            $chapters[$chapter['key']] = true;
            foreach ($chapter['steps'] as $i => $step) {
                $where = "{$at}, шаг ".($step['key'] ?? $i + 1);
                if (empty($step['key']) || isset($keys[$step['key']])) {
                    $errors[] = "{$where}: ключ пустой или повторяется";

                    continue;
                }
                $keys[$step['key']] = true;
                $kind = $step['kind'] ?? '';
                if ($kind === 'check') {
                    foreach (self::question($step) as $error) {
                        $errors[] = "{$where}: {$error}";
                    }
                    $refs[$where] = $step['card'] ?? '';

                    continue;
                }
                if ($kind !== 'page' || empty($step['title']) || empty($step['blocks'])) {
                    $errors[] = "{$where}: нужны kind page, title и blocks";

                    continue;
                }
                $cards[$step['key']] = true;
                foreach ($step['blocks'] as $n => $block) {
                    $need = self::BLOCKS[$block['t'] ?? ''] ?? null;
                    if ($need === null || empty($block[$need])) {
                        $errors[] = "{$where}, блок ".($n + 1).': неизвестный вид или нет '.($need ?? 'поля t');
                    }
                }
                // Начальный уровень не должен получить пустую карточку.
                $own = (int) ($step['level'] ?? 1);
                foreach ([$step, ...$step['blocks']] as $x) {
                    if (! in_array($x['level'] ?? 1, array_keys(config('library.levels')), true)) {
                        $errors[] = "{$where}: такого уровня нет";
                    }
                }
                if (! array_filter($step['blocks'], fn ($block) => (int) ($block['level'] ?? 1) <= $own)) {
                    $errors[] = "{$where}: на уровне {$own} в карточке нет ни одного блока";
                }
            }
        }
        foreach ($refs as $where => $card) {
            if (! isset($cards[$card])) {
                $errors[] = "{$where}: card «{$card}» — такой карточки нет";
            }
        }

        return $errors;
    }

    /** @return string[] */
    private static function question(array $q): array
    {
        $errors = [];
        $form = $q['form'] ?? 'choice';
        // У суждений пояснение своё у каждого.
        if (empty($q['question']) || ($form !== 'tf' && empty($q['why']))) {
            $errors[] = 'нужны question и why';
        }
        if (! in_array($form, self::FORMS, true)) {
            return [...$errors, "неизвестная форма вопроса {$form}"];
        }
        $items = $q['items'] ?? [];
        if ($form === 'choice' && (count($q['options'] ?? []) < 2 || ! isset($q['options'][$q['answer'] ?? -1]))) {
            $errors[] = 'answer — номер верного варианта с нуля, вариантов не меньше двух';
        }
        if ($form === 'map' && (empty($q['image']) || ! isset($q['spots'][$q['answer'] ?? -1]))) {
            $errors[] = 'для карты нужны image, spots и answer — номер верной точки с нуля';
        }
        if (in_array($form, ['order', 'tf'], true) && count($items) < 3) {
            $errors[] = 'нужно не меньше трёх items';
        }
        if ($form === 'tf' && array_filter($items, fn ($item) => empty($item['text']) || empty($item['why']) || ! is_bool($item['ok'] ?? null))) {
            $errors[] = 'каждому суждению нужны text, ok (true или false) и why';
        }

        return $errors;
    }

    /**
     * Пути всех картинок книги (media, портреты, карты вопросов).
     *
     * @return string[]
     */
    public static function images(array $book): array
    {
        $found = [];
        array_walk_recursive($book, function ($value, $key) use (&$found) {
            if ($key === 'image') {
                $found[] = $value;
            }
        });

        return array_values(array_unique($found));
    }

    /** @return string created|updated|same */
    public function apply(array $book, bool $dryRun = false): string
    {
        $row = LibraryBook::firstOrNew(['subject' => $book['subject'], 'key' => $book['key']]);
        $row->fill([
            'title' => $book['title'],
            'subtitle' => $book['subtitle'] ?? null,
            'emoji' => $book['emoji'] ?? null,
            'section' => $book['section'],
            'position' => (int) ($book['position'] ?? 0),
        ]);
        $content = ['final' => $book['final'] ?? [], 'chapters' => $book['chapters']];
        // Сравниваем массивы, а не строки: MySQL хранит ключи JSON в своём порядке.
        if (! $row->exists || $row->content != $content) {
            $row->content = $content;
        }
        $result = ! $row->exists ? 'created' : ($row->isDirty() ? 'updated' : 'same');
        if (! $dryRun) {
            $row->save();
        }

        return $result;
    }
}
