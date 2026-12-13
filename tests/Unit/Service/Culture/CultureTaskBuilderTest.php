<?php

namespace Tests\Unit\Service\Culture;

use App\Service\Culture\CulturePicker;
use App\Service\Culture\CultureTaskBuilder;
use PHPUnit\Framework\TestCase;

/**
 * Сборка заданий по всей базе docs/culture/culture_base.json, без БД
 * (спецификация: «у каждого экспоната каждое возможное задание должно
 * собираться») и правила «похожие, но не спорные».
 */
class CultureTaskBuilderTest extends TestCase
{
    private static ?CultureTaskBuilder $builder = null;

    private function builder(): CultureTaskBuilder
    {
        if (self::$builder === null) {
            $root = dirname(__DIR__, 4);
            $data = json_decode(file_get_contents($root.'/docs/culture/culture_base.json'), true);
            $styles = json_decode(file_get_contents($root.'/docs/culture/styles.json'), true);
            $config = require $root.'/config/culture.php';
            $halls = array_flip(array_column($config['halls'], 'period'));
            $pool = [];
            foreach ($data['items'] as $i => $x) {
                $pool[] = [
                    'id' => $i + 1, 'hall' => $halls[$x['period']], 'kind' => $x['kind'], 'title' => $x['title'],
                    'author' => $x['author'] ?: null, 'date_label' => $x['date'], 'year' => $x['year'],
                    'year_from' => $x['year_from'], 'year_to' => $x['year_to'], 'city' => $x['city'] ?: null,
                    'style_group' => $x['style_group'], 'genre' => $x['genre'], 'fact' => $x['fact'],
                    'image' => (bool) $x['image'], 'level' => $x['level'],
                    'when_q' => $x['when_q'] ?? null, 'ruler_q' => $x['ruler_q'] ?? null,
                    'author_asked' => !in_array($x['author'], $config['unasked_authors'], true),
                ];
            }
            self::$builder = new CultureTaskBuilder(new CulturePicker($pool, $styles['conflicts']), $config['cities']);
        }

        return self::$builder;
    }

    /** @test */
    public function every_item_gets_an_exam_task_and_an_easy_review_task()
    {
        $b = $this->builder();
        foreach ($b->picker()->pool() as $item) {
            $this->assertNotNull($b->examTask($item), $item['title']);
            $this->assertNotEmpty(array_intersect($b->candidates($item, 1, 3), CultureTaskBuilder::EASY), $item['title']);
        }
    }

    /** @test */
    public function options_are_alike_but_never_a_second_right_answer()
    {
        $b = $this->builder();
        $p = $b->picker();
        foreach ($p->pool() as $item) {
            if ($task = $b->build('who', $item)) {
                $others = array_filter($task['options'], fn ($id) => $id !== $item['id']);
                foreach ($others as $id) {
                    $this->assertFalse($p->sameAuthor($p->get($id), $item), $item['title']);
                }
            }
            if ($task = $b->build('what', $item)) {
                $titles = array_map(fn ($id) => $p->titleKey($p->get($id)['title']), $task['options']);
                $this->assertSame(4, count(array_unique($titles)), $item['title']);
                $this->assertSame([$item['kind']], array_values(array_unique(array_map(fn ($id) => $p->get($id)['kind'], $task['options']))));
            }
            if ($task = $b->build('style', $item)) {
                foreach ($task['options'] as $style) {
                    if ($style !== $item['style_group']) {
                        $this->assertFalse($p->stylesConflict($item['kind'], $style, $item['style_group']), $item['title']);
                    }
                }
            }
        }
    }

    /** @test */
    public function judgments_and_contemporaries_follow_the_exam_rules()
    {
        $b = $this->builder();
        $p = $b->picker();
        foreach ($p->pool() as $item) {
            if ($task = $b->build('judge', $item)) {
                $true = count(array_filter($task['statements'], fn ($s) => $s['ok']));
                $this->assertContains(count($task['statements']), [4, 5]);
                $this->assertGreaterThanOrEqual(2, $true);
                $this->assertLessThanOrEqual(3, $true);
            }
            if ($task = $b->build('peers', $item)) {
                foreach ($task['options'] as $id) {
                    $other = $p->get($id);
                    in_array($id, $task['right'], true)
                        ? $this->assertSame($task['century'], $p->centuryOf($other))
                        : $this->assertTrue($p->outsideCentury($other, $task['century']), $item['title'].' / '.$other['title']);
                }
            }
        }
    }

    /** @test */
    public function the_odd_one_never_shares_an_author_with_the_three()
    {
        $b = $this->builder();
        $p = $b->picker();
        foreach ($p->pool() as $item) {
            if ($task = $b->build('odd', $item)) {
                foreach ($task['options'] as $id) {
                    if ($id !== $item['id']) {
                        $this->assertFalse($p->sameAuthor($p->get($id), $item), $item['title']);
                        $this->assertSame($item['kind'], $p->get($id)['kind']);
                    }
                }
            }
        }
    }

    /** @test */
    public function ruler_and_half_century_pairs_are_safe()
    {
        $root = dirname(__DIR__, 4);
        $items = json_decode(file_get_contents($root.'/docs/culture/culture_base.json'), true)['items'];
        $rulers = 0;
        foreach ($items as $x) {
            if ($x['ruler_q'] ?? null) {
                $rulers++;
                $this->assertGreaterThanOrEqual(1462, $x['year_from'], $x['id'].': правитель до Ивана III');
                $this->assertNotContains($x['ruler_q'][0], $x['ruler_q'][1], $x['id'].': неверный правитель = верный');
            }
            if ($x['when_q'] ?? null) {
                $this->assertNotSame($x['when_q'][0], $x['when_q'][1], $x['id']);
            }
        }
        $this->assertGreaterThan(200, $rulers);
    }

    /** @test */
    public function century_is_not_asked_where_it_is_disputable()
    {
        $p = $this->builder()->picker();
        $base = ['date_label' => ''];
        $this->assertSame(18, $p->centuryOf($base + ['year_from' => 1755, 'year_to' => 1757]));
        $this->assertSame(11, $p->centuryOf($base + ['year_from' => 1001, 'year_to' => 1100]));
        $this->assertNull($p->centuryOf($base + ['year_from' => 1900, 'year_to' => 1903]));
        $this->assertNull($p->centuryOf($base + ['year_from' => 1795, 'year_to' => 1805]));
        $this->assertNull($p->centuryOf(['date_label' => '1735, 1802', 'year_from' => 1735, 'year_to' => 1735]));
        $this->assertSame(['бажен', 'казак'], $p->authorKeys('Василий Баженов, Матвей Казаков'));
        $this->assertFalse($p->hasAuthor(['author' => 'при Иване Грозном']));
        // Автора нет в банке ЕГЭ — не спрашивается и в варианты не идёт.
        $this->assertTrue($p->hasAuthor(['author' => 'Карл Росси']));
        $this->assertFalse($p->hasAuthor(['author' => 'Уильям Валькот', 'author_asked' => false]));
    }
}
