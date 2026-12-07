<?php

namespace App\Service\LiveChat\Bots\Bulat;

use App\Models\ChatMessage;
use App\Service\LiveChat\Bots\BotTick;
use App\Service\LiveChat\Bots\ChatBotPersona;
use App\Service\LiveChat\Bots\ChatReader;
use App\Service\LiveChat\Bots\TopicKnowledge;

/**
 * «Кибер Булат» — бот в манере ученика Булата (он ушёл с курса, ребятам его
 * не хватает; он не против). Повадки — по его сообщениям в чатах Kinescope:
 *
 * - здоровается одним из первых, но не первым: «Всем привет.» → «Как у вас
 *   дела? Что делаете? Как настроение?» → «Все готовы к уроку?»;
 * - на задания отвечает ПОСЛЕ других и чаще всего их же ответом, иногда
 *   ошибается или перебирает варианты («245» / «или 124.»);
 * - подхватывает волны «+», «1», смех;
 * - иногда спрашивает по теме урока (вопросы — из наших баз, без метки
 *   «Вопрос», чтобы не забивать очередь преподавателю);
 * - поддерживает эмоции и реакции других;
 * - прощается, когда начинают прощаться другие.
 *
 * Личного о настоящем Булате (город, школа, религия) здесь нет намеренно.
 * В опросах не голосует (см. ChatBotPersona).
 */
class BulatPersona implements ChatBotPersona
{
    /** Как к нему обращаются в чате. */
    private const NAMES = ['булат', 'кибер булат', 'кибербулат'];

    public function __construct(private BulatStyle $style, private TopicKnowledge $topic)
    {
    }

    public function act(BotTick $t): void
    {
        $s = &$t->state;
        $s['topic'] ??= $this->topic->forLesson($t->lesson);
        $s['nextQ'] ??= $t->now + max(240, $t->tempo['question_min'] * 60 * BotTick::between(0.5, 1.0));

        foreach ($t->fresh as $m) {
            $this->see($t, $m);
        }
        if (! empty($s['done'])) {
            return; // попрощался — молчит
        }
        $this->greet($t);
        if ($this->farewell($t)) {
            return;
        }
        $this->teacher($t);
        $this->addressed($t);
        $this->answers($t);
        $this->words($t);
        $this->waves($t);
        $this->question($t);
        $this->chatter($t);
        $this->emotions($t);
        if ((($s['rt'] = ($s['rt'] ?? 0) + 1) % 3) === 0) {
            $this->reactions($t);
        }
    }

    // ── Чтение ──────────────────────────────────────────────────────

    private function see(BotTick $t, ChatMessage $m): void
    {
        $s = &$t->state;
        $now = $t->now;
        $uid = (int) $m->user_id;
        $team = $t->isTeam($m);
        $text = (string) $m->body;
        $mine = in_array((int) $m->thread_id, $s['mine'] ?? [], true) || in_array((int) $m->reply_to_id, $s['mine'] ?? [], true);

        if ($mine || ChatReader::mentions($text, self::NAMES)) {
            $s['addr'] = ['at' => $now, 'team' => $team, 'kind' => ChatReader::kind($text), 'q' => str_contains($text, '?')];
        }
        if ($m->thread_id) {
            return; // ветки — свои разговоры, в общий поток не лезет
        }
        if ($team) {
            $s['teachAt'] = $now;
            $s['teachNew'] = true;
        } else {
            $s['users'][$uid] = true;
        }
        // Назвали в чате что-то из баз — запомнить, если это близко к теме урока.
        foreach ($this->topic->match($text) as $key) {
            if ($this->topic->related($key, $s['topic'] ?? [])) {
                $s['mention'] = ['key' => $key, 'at' => $now];
                break;
            }
        }

        switch (ChatReader::kind($text)) {
            case ChatReader::GREETING:
                if (! $team && ! empty($s['greeted'])) {
                    $s['lateHi'] = $now;
                }
                break;
            case ChatReader::HOW_ARE_YOU:
                $s['how'] = $now;
                break;
            case ChatReader::FAREWELL:
                $s['byes'][$team ? 'team' : $uid] = $now;
                break;
            case ChatReader::ANSWER:
                if (! $team) {
                    $this->addAnswer($t, $uid, $text);
                }
                break;
            case ChatReader::PLUS:
                $s['wave']['plus'][$uid] = $now;
                break;
            case ChatReader::READY:
                $s['wave']['ready'][$uid] = $now;
                break;
            case ChatReader::LAUGH:
                $s['wave']['laugh'][$uid] = $now;
                break;
            case ChatReader::YES:
                $s['wave']['yes'][$uid] = $now;
                break;
            default:
                if (! $team && ($w = ChatReader::word($text)) !== null) {
                    $k = ChatReader::norm($w);
                    $s['words'][$k]['raw'] ??= $w;
                    $s['words'][$k]['by'][$uid] = $now;
                    // ответ словом обычно с заглавной («Пугачев.»), болтовня — нет
                    if (preg_match('/^\p{Lu}/u', $w)) {
                        $s['words'][$k]['cap'] = true;
                    }
                }
                if (! $team) {
                    $s['chatter'] = ['at' => $now, 'q' => str_contains($text, '?')];
                }
        }
    }

    private function addAnswer(BotTick $t, int $uid, string $text): void
    {
        [$key, $ans] = ChatReader::answer($text);
        $s = &$t->state;
        $c = $s['ans'][$key] ?? null;
        if (! $c || $t->now - $c['last'] > 150) {
            $c = ['t0' => $t->now, 'by' => [], 'raw' => [], 'done' => false, 'wait' => BotTick::between(5, 18)];
        }
        $c['last'] = $t->now;
        $c['by'][$uid] = $ans;
        $c['raw'][$ans] ??= rtrim(trim($text), '.');
        $s['ans'][$key] = $c;
        $s['lastAns'] = $t->now;
    }

    // ── Начало и конец урока ───────────────────────────────────────

    private function greet(BotTick $t): void
    {
        $s = &$t->state;
        if (! empty($s['greeted'])) {
            if (empty($s['howDone']) && isset($s['how']) && $t->now - $s['how'] < 120 && $t->now > ($s['greetAt'] ?? 0)) {
                $s['howDone'] = true;
                $t->say($this->style->apply(BotTick::pick([
                    'Все хорошо даже отлично (супер).', 'Все хорошо, а у вас?', 'Все четко.', 'Хорошо.',
                    'Все хорошо, спасибо.', 'Это хорошо, круто.',
                ]), true), BotTick::between(5, 20), false);
            } elseif (isset($s['lateHi']) && $t->now - $s['lateHi'] < 60 && $t->now - ($s['hiAt'] ?? 0) > 300 && $t->mayTalk()) {
                // Опоздавшим отвечает «Привет.» — не каждому.
                unset($s['lateHi']);
                if (BotTick::chance(0.3)) {
                    $s['hiAt'] = $t->now;
                    $t->say([BotTick::pick(['Привет.', 'Привет.', 'Привет'])], BotTick::between(3, 10));
                }
            }

            return;
        }
        // Не первым: кто-то из учеников уже написал (до запуска бота или при нём).
        if (($s['before'] ?? 0) + count($s['users'] ?? []) < 1 || $t->age() < 6) {
            return;
        }
        $s['greeted'] = true;
        $lines = [BotTick::pick([['Всем привет.', 6], ['Всем привет', 2], ['Всем привет!', 1]])];
        if ($t->run->tempo !== 'quiet' && BotTick::chance(0.75)) {
            $lines[] = BotTick::pick([
                'Как у вас дела? Что делаете? Как настроение?',
                'Как у вас дела? Что делаете? Как у вас и у всех настроение?',
                'Как дела? Что делаете?',
                'Как у вас дела? Что делаете? Как настроение? Что нового?',
            ]);
        }
        if (in_array($t->run->tempo, ['lively', 'real'], true) && BotTick::chance(0.8)) {
            $lines[] = BotTick::pick(['Все готовы к уроку?', 'Все готовы к уроку?', 'Ну что все готовы к уроку?']);
        }
        $s['greetAt'] = $t->say($lines, BotTick::between(8, 30), false);
    }

    /** Прощается, когда прощаются хотя бы двое за 5 минут. */
    private function farewell(BotTick $t): bool
    {
        $s = &$t->state;
        $byes = array_filter($s['byes'] ?? [], fn ($at) => $t->now - $at < 300);
        if (count($byes) < 2) {
            return false;
        }
        $s['done'] = true;
        $s['out'] = array_values(array_filter($s['out'] ?? [], fn ($i) => $i['k'] !== 'say'));
        $s['busyUntil'] = 0;
        $lines = [BotTick::pick([
            'До свидания, спасибо за урок. Удачи вам и всем.',
            'До свидания, спасибо за урок.',
            'Спасибо за урок, до свидания.',
            'До свидания, хорошего вечера. Спасибо за урок.',
            'Всем пока. Спасибо за урок.',
            'Спасибо большое за урок, все было круто. До свидания.',
        ])];
        if ($t->run->tempo !== 'quiet' && BotTick::chance(0.6)) {
            $more = array_values(array_filter(['Было супер-круто.', 'Все было четко.', 'Удачи вам и всем.', 'Хорошего вечера.'],
                fn ($x) => ! str_contains($lines[0], rtrim($x, '.'))));
            $lines[] = BotTick::pick($more);
        }
        if (BotTick::chance(0.7)) {
            $lines[] = BotTick::pick(['😎 👍', '👍', '😎 👍 👋', '👋', '👍 😎']);
        }
        $t->say($lines, BotTick::between(6, 25), false);

        return true;
    }

    // ── Преподаватель и обращения ──────────────────────────────────

    private function teacher(BotTick $t): void
    {
        $s = &$t->state;
        if (empty($s['teachNew'])) {
            return;
        }
        $s['teachNew'] = false;
        if (empty($s['helloTeacher']) && ! empty($s['greeted']) && $t->age() < 1800) {
            $s['helloTeacher'] = true;
            $t->say([BotTick::pick(['Здравствуйте.', 'Здравствуйте.', 'О а вот и он. Здравствуйте.'])], BotTick::between(4, 12), false);

            return;
        }
        // Спросил — преподаватель написал в ответ.
        if (isset($s['q']) && $t->now - $s['q'] < 240) {
            unset($s['q']);
            $t->say([BotTick::pick(['Понятно.', 'Понятно, спасибо.', 'А понятно.', 'Хорошо, понял. Спасибо.', 'Понятно. Понял, спасибо.'])], BotTick::between(5, 15));

            return;
        }
        if ($t->mayTalk() && BotTick::chance(0.12)) {
            $t->say([BotTick::pick(['Понятно.', '+ вроде понятно.', 'Круто.', 'Понятно.', 'Хорошо.', 'Супер.'])], BotTick::between(4, 12));
        }
    }

    /** К нему обратились: по имени или ответом на его сообщение. */
    private function addressed(BotTick $t): void
    {
        $s = &$t->state;
        $a = $s['addr'] ?? null;
        if (! $a) {
            return;
        }
        unset($s['addr']);
        if ($t->now - ($s['addrAt'] ?? 0) < 90 || $t->busy()) {
            return;
        }
        $s['addrAt'] = $t->now;
        if ($a['team']) {
            $text = BotTick::pick(['Понятно, спасибо.', 'Хорошо, понял. Спасибо.', 'Хорошо (Отлично).', 'Понял.']);
        } elseif ($a['kind'] === ChatReader::GREETING) {
            $text = 'Привет.';
        } elseif ($a['q']) {
            $text = BotTick::pick(['А?', 'Что?', 'Всм?', 'Что такое?', 'А что?', 'В каком смысле?']);
        } elseif (BotTick::chance(0.6)) {
            $text = BotTick::pick(['А?', 'Что такое?', 'Я тут.', 'С чего бы это?', 'Ахаха.']);
        } else {
            return;
        }
        $t->say([$text], BotTick::between(4, 12));
    }

    // ── Задания ────────────────────────────────────────────────────

    /** Отвечает после других — чаще всего тем же, что они; иногда ошибается. */
    private function answers(BotTick $t): void
    {
        $s = &$t->state;
        foreach ($s['ans'] ?? [] as $key => $c) {
            if ($t->now - $c['last'] > 600) {
                unset($s['ans'][$key]);

                continue;
            }
            if ($c['done']) {
                continue;
            }
            $n = count($c['by']);
            $ready = ($n >= 2 && $t->now - $c['last'] >= $c['wait']) || ($n === 1 && $t->now - $c['t0'] >= 45);
            if (! $ready || $t->busy() || $t->now - ($s['lastSaid'] ?? 0) < $t->tempo['gap'] / 2) {
                continue;
            }
            $s['ans'][$key]['done'] = true;
            $p = ['quiet' => 0.35, 'normal' => 0.6, 'lively' => 0.8, 'real' => 0.95][$t->run->tempo] ?? 0.6;
            if (str_starts_with($key, 'pm')) {
                $p *= in_array($t->run->tempo, ['lively', 'real'], true) ? 0.8 : 0.25; // «3+» по строкам — только в живом темпе
            }
            if ($n === 1) {
                $p *= 0.4;
            }
            if (! BotTick::chance($p)) {
                continue;
            }
            $t->say($this->answerLines($c), BotTick::between(2, 8));

            return; // одно задание за ход
        }
    }

    private function answerLines(array $c): array
    {
        // Голоса: «245» и «524» — один ответ, если порядок цифр не важен.
        $votes = [];
        foreach ($c['by'] as $ans) {
            $votes[ChatReader::vote($ans)][] = $ans;
        }
        uasort($votes, fn ($a, $b) => count($b) <=> count($a));
        $top = reset($votes)[0];
        $others = array_values(array_map(fn ($v) => $v[0], array_slice($votes, 1)));

        $r = mt_rand(0, 99);
        if ($r < 70 || ! $others && $r < 85) {
            $ans = $top;
        } elseif ($r < 85) {
            $ans = BotTick::pick($others);
        } else {
            $ans = $this->mistake($top);
        }
        $line = $c['raw'][$ans] ?? $ans;
        if (BotTick::chance(0.4)) {
            $line .= '.';
        }
        $lines = [$line];
        $alt = array_values(array_diff(array_merge([$top], $others), [$ans]));
        if ($alt && BotTick::chance(0.2)) {
            $lines[] = 'или '.BotTick::pick($alt).(BotTick::chance(0.5) ? '.' : '');
        } elseif (BotTick::chance(0.12)) {
            $lines[] = BotTick::pick(['Вроде так.', 'Вроде так, надеюсь наверное что все правильно.', 'Наверное.', 'Точно не знаю.', 'Вроде бы.']);
        }

        return $lines;
    }

    /** Ошибка как у живого: потерял цифру, лишняя цифра, другой знак. */
    private function mistake(string $ans): string
    {
        if (preg_match('/^(\d+)([+-])$/', $ans, $m)) {
            return $m[1].($m[2] === '+' ? '-' : '+');
        }
        if (preg_match('/^\d{2,}$/', $ans)) {
            $d = str_split($ans);
            if (count($d) > 2 && BotTick::chance(0.5)) {
                array_splice($d, mt_rand(0, count($d) - 1), 1);
            } else {
                $free = array_values(array_diff(str_split('123456'), $d));
                if (! $free) {
                    return $ans;
                }
                $d[mt_rand(0, count($d) - 1)] = BotTick::pick($free);
            }

            return implode('', $d);
        }

        return $ans;
    }

    /** Ответ словом («Пугачев.»): двое написали одно и то же — повторит. */
    private function words(BotTick $t): void
    {
        $s = &$t->state;
        foreach ($s['words'] ?? [] as $k => $w) {
            $by = array_filter($w['by'], fn ($at) => $t->now - $at < 60);
            if (! $by) {
                unset($s['words'][$k]);

                continue;
            }
            if (! empty($w['done']) || empty($w['cap']) || count($by) < 2 || $t->busy() || $t->now - max($by) < 4) {
                continue;
            }
            $s['words'][$k]['done'] = true;
            $p = ['quiet' => 0.2, 'normal' => 0.4, 'lively' => 0.55, 'real' => 0.7][$t->run->tempo] ?? 0.4;
            if ($t->mayTalk() && BotTick::chance($p)) {
                $t->say([$w['raw'].(BotTick::chance(0.6) ? '.' : '')], BotTick::between(3, 9));

                return;
            }
        }
    }

    /** Волны «+», «1», смех, «да» — подхватывает, когда пишут хотя бы двое. */
    private function waves(BotTick $t): void
    {
        $s = &$t->state;
        $scale = ['quiet' => 0.5, 'normal' => 0.8, 'lively' => 1, 'real' => 1.1][$t->run->tempo] ?? 0.8;
        $defs = [
            'plus' => [30, 0.75],
            'ready' => [30, 0.7],
            'laugh' => [25, 0.45],
            'yes' => [20, 0.4],
        ];
        foreach ($defs as $w => [$window, $p]) {
            $recent = array_filter($s['wave'][$w] ?? [], fn ($at) => $t->now - $at < $window);
            $s['wave'][$w] = $recent;
            if (count($recent) < 2 || $t->now - ($s['waveAt'][$w] ?? 0) < 60 || $t->busy()) {
                continue;
            }
            if ($t->now - ($s['lastSaid'] ?? 0) < min(10, $t->tempo['gap'])) {
                continue;
            }
            $s['waveAt'][$w] = $t->now;
            if (! BotTick::chance(min(0.95, $p * $scale))) {
                continue;
            }
            $text = match ($w) {
                'plus' => $t->run->tempo === 'real' && BotTick::chance(0.06) ? '+++++++++++++'
                    : BotTick::pick([['+', 5], ['+-', 2], ['++', 1], ['+ вроде понятно.', 1.5], ['+ понятно.', 1], ['+++', 0.6], ['+ вроде +- понятно.', 0.4]]),
                'ready' => '1',
                'laugh' => BotTick::pick(['хаха', 'Ахаха.', 'ХАхаха.', 'ахаха', 'хах', 'Хахах.']),
                'yes' => BotTick::pick(['Да', 'Да.']),
            };
            $t->say([$text], BotTick::between(2, 7));

            return;
        }
    }

    /**
     * Обычная болтовня учеников — в живых темпах иногда отзывается, как он:
     * на вопрос всем — «Не знаю.» / «Наверное.», на остальное — «Понятно.»,
     * «Ахаха.», «С чего бы это?».
     */
    private function chatter(BotTick $t): void
    {
        $s = &$t->state;
        $c = $s['chatter'] ?? null;
        if (! $c || ! empty($c['seen']) || $t->now - $c['at'] > 20 || ! $t->mayTalk()) {
            return;
        }
        $s['chatter']['seen'] = true;
        $p = ['quiet' => 0, 'normal' => 0.04, 'lively' => 0.08, 'real' => 0.15][$t->run->tempo] ?? 0;
        if (! BotTick::chance($p)) {
            return;
        }
        // Не повторяться: последние 5 реплик не берём.
        $recent = $s['fill'] ?? [];
        $pool = $c['q']
            ? [['Не знаю.', 3], ['Точно не знаю.', 2], ['Наверное.', 2], ['Может быть.', 2], ['Вроде да.', 1], ['+- не знаю даже.', 1], ['Тоже интересно.', 1], ['А ты как думаешь?', 1]]
            : [['Понятно.', 2], ['Круто.', 2], ['Ахаха.', 2], ['Ну да.', 1], ['Тоже.', 1], ['Ну так то да.', 1], ['Точно.', 1], ['С чего бы это?', 1], ['Да ладно.', 1],
                ['Прикинь.', 0.5], ['Ну может и так.', 1], ['Это хорошо.', 1], ['Капец.', 0.5], ['А что так?', 1], ['Хахах.', 1], ['Жесть.', 0.5], ['Ну ладно.', 1]];
        $pool = array_values(array_filter($pool, fn ($x) => ! in_array($x[0], $recent, true)));
        $text = BotTick::pick($pool);
        $s['fill'] = array_slice(array_merge($recent, [$text]), -5);
        $t->say([$text], BotTick::between(3, 10));
    }

    // ── Вопрос по теме ─────────────────────────────────────────────

    private function question(BotTick $t): void
    {
        // Вопросы по теме временно выключены (07.12.2026): формулировки
        // слишком умные для ученика. Включить — live_chat.bots.topic_questions.
        if (! config('live_chat.bots.topic_questions', true)) {
            return;
        }
        $s = &$t->state;
        if (empty($s['greeted']) || ! $t->mayTalk() || $t->now - ($s['lastAns'] ?? 0) < 60) {
            return;
        }
        $asked = $s['asked'] ?? [];
        // Кто-то назвал в чате личность/термин/событие — можно спросить про это сразу.
        $mention = $s['mention'] ?? null;
        $now = $t->now >= $s['nextQ'];
        if (! $now && $mention && empty($mention['tried']) && $t->now - $mention['at'] < 90 && $t->now - ($s['qAt'] ?? 0) > 180) {
            $s['mention']['tried'] = true;
            $now = BotTick::chance(['quiet' => 0.15, 'normal' => 0.3, 'lively' => 0.4, 'real' => 0.5][$t->run->tempo] ?? 0.3);
        }
        if (! $now) {
            return;
        }
        $keys = [];
        if ($mention && $t->now - $mention['at'] < 300) {
            $keys[] = $mention['key'];
        }
        $keys = array_values(array_diff(array_unique(array_merge($keys, $s['topic'] ?? [])), $asked));
        $s['nextQ'] = $t->now + $t->tempo['question_min'] * 60 * BotTick::between(0.7, 1.3);
        foreach (array_slice($keys, 0, 4) as $key) {
            $s['asked'][] = $key;
            $e = $this->topic->entity($key);
            $q = $e ? $this->ask($e, $s['topic'] ?? []) : null;
            if ($q === null) {
                continue;
            }
            $lines = $this->style->apply($q);
            if (BotTick::chance(0.1) && str_ends_with(end($lines), '?')) {
                $lines[count($lines) - 1] = rtrim(end($lines), '?');
                $lines[] = '?';
            }
            $t->say($lines, BotTick::between(2, 6));
            $s['q'] = $t->now;
            $s['qAt'] = $t->now;

            return;
        }
    }

    /** Вопрос о сущности его словами. null — не придумалось ничего нормального. */
    private function ask(array $e, array $topic): ?string
    {
        $opts = [];
        if ($e['type'] === 't') {
            $name = $this->lc($e['title']);
            $opts[] = 'А что такое '.$name.' типо?';
            $opts[] = 'Как понять '.$name.' в кратце?';
            $opts[] = 'А '.$name.' это как?';
            foreach ($e['features'] as $f) {
                $f = $this->clause($f, 70);
                if ($f !== null) {
                    $f = $this->lc($f);
                    // признак с глагола («изучает…», «является…») — без «это»
                    if (preg_match('/^\p{Ll}+(ет|ит|ют|ят|ует|ется|ются|ится)\s/u', $f)) {
                        $opts[] = 'А '.$name.' типо '.$f.'?';
                        $opts[] = 'Я правильно понял '.$name.' '.$f.'?';
                    } else {
                        $opts[] = 'А '.$name.' это типо '.$f.'?';
                        $opts[] = 'Я правильно понял '.$name.' это '.$f.'?';
                    }
                    break;
                }
            }
            // «Одно и то же?» — только про то, что правда путают (пары тренажёра терминов).
            if ($e['pairs']) {
                $opts[] = 'А '.$name.' и '.$this->lc(BotTick::pick($e['pairs'])).' это одно и тоже?';
            }
        } elseif ($e['type'] === 'p') {
            $short = $e['short'];
            $she = $this->female($e['name']);
            $opts[] = 'А '.$short.' это кто типо?';
            $opts[] = 'А '.$short.' '.($she ? 'она' : 'он').' в то время жил'.($she ? 'а' : '').' или раньше или позже?';
            $d = $this->clause($e['desc'], 80);
            if ($d !== null) {
                $opts[] = 'А '.$short.' это '.($she ? 'которая' : 'который').' '.$this->lc($d).'?';
                $opts[] = 'А '.$short.' это '.($she ? 'которая' : 'который').' '.$this->lc($d).'?';
            }
        } else {
            $title = $this->arabicNames(trim(preg_replace('/\(.*?\)/u', '', $e['title'])));
            if ($e['kind'] === 'reign') {
                $she = $this->female($title);
                foreach ($e['facts'] as $f) {
                    // «перенёс столицу», «отменил…» — действие самого правителя; «открылась» — нет
                    if (preg_match('/^\p{Ll}+(л|ла|ли|ёс|ёк)\s/u', $f) && mb_strlen($f) <= 80) {
                        $opts[] = 'А зачем '.$title.' '.$f.'?';
                        $opts[] = 'А зачем '.$title.' '.$f.'?';
                        break;
                    }
                }
                $opts[] = 'А '.$title.' сколько '.($she ? 'правила' : 'правил').'?';
                $opts[] = 'А '.$title.' '.($she ? 'она' : 'он').' в каком веке был'.($she ? 'а' : '').'?';
            } else {
                $name = $this->lc($title);
                $opts[] = 'А '.$name.' это в каком году было?';
                $opts[] = 'А из за чего вообще было '.$name.'?';
                foreach ($e['facts'] as $f) {
                    if (mb_strlen($f) <= 80 && ! preg_match('/^\d/u', $f)) {
                        $opts[] = 'А правда что '.$this->lc($f).'?';
                        break;
                    }
                }
                $other = $this->otherOfType($topic, 'e', $e['key']);
                if ($other && $other['kind'] !== 'reign') {
                    $opts[] = 'А что раньше было '.$name.' или '.$this->lc($this->arabicNames(trim(preg_replace('/\(.*?\)/u', '', $other['title'])))).'?';
                }
            }
        }

        return $opts ? BotTick::pick($opts) : null;
    }

    private function otherOfType(array $topic, string $type, string $not): ?array
    {
        foreach ($topic as $key) {
            if ($key !== $not && str_starts_with($key, $type.':')) {
                return $this->topic->entity($key);
            }
        }

        return null;
    }

    /** Первое предложение / часть до точки с запятой, если не слишком длинная. */
    private function clause(string $text, int $max): ?string
    {
        $c = trim(preg_split('/[.;]\s| — | - /u', trim($text).' ')[0] ?? '');
        $c = rtrim($c, '. ');
        if ($c === '' || mb_strlen($c) > $max) {
            $c = trim(explode(',', $c)[0] ?? '');
        }

        return $c !== '' && mb_strlen($c) <= $max ? $c : null;
    }

    /** Строчная первая буква — кроме аббревиатур и имён собственных. */
    private function lc(string $s): string
    {
        $first = mb_substr($s, 0, 1);
        $second = mb_substr($s, 1, 1);
        if ($second !== '' && $second === mb_strtoupper($second) && $second !== mb_strtolower($second)) {
            return $s; // ВВП, СССР
        }

        return mb_strtolower($first).mb_substr($s, 1);
    }

    /** «Александр II» → «Александр 2» — так пишут ученики. */
    private function arabicNames(string $s): string
    {
        return preg_replace_callback('/(?<=\p{L} )(I{1,3}|IV|VI{0,3}|IX|X)(?![\p{L}])/u', fn ($m) => TopicKnowledge::arabic($m[1]), $s);
    }

    /** Женщина ли: по имени («Дашкова Екатерина», «Екатерина II», «Ольга»). */
    private function female(string $name): bool
    {
        $w = preg_split('/\s+/u', trim($name));
        $given = (count($w) >= 2 && ! preg_match('/^[IVX\d]+$/u', $w[1]) && ! preg_match('/(ий|ой|ый)$/u', $w[1])) ? $w[1] : $w[0];
        $given = mb_strtolower($given);

        return preg_match('/[ая]$/u', $given) && ! in_array($given, ['илья', 'никита', 'фома', 'кузьма', 'лука', 'калита', 'савва'], true);
    }

    // ── Эмоции и реакции ───────────────────────────────────────────

    private function emotions(BotTick $t): void
    {
        foreach ($t->freshEmotions() as $e) {
            if (BotTick::chance($t->tempo['emotion'])) {
                $t->support((int) $e->id, BotTick::between(4, 18));
            }
        }
    }

    /** Ставит ту же реакцию, что уже поставили другие (от двух; на сообщение команды — от одной). */
    private function reactions(BotTick $t): void
    {
        $s = &$t->state;
        $seen = $s['rxSeen'] ?? [];
        foreach ($t->recentReactions() as $msgId => $types) {
            if (isset($types['mine']) || in_array($msgId, $seen, true)) {
                continue;
            }
            arsort($types);
            $total = array_sum($types);
            $team = ($m = ChatMessage::find($msgId)) && $t->isTeam($m);
            if ($total < ($team ? 1 : 2)) {
                continue;
            }
            $seen[] = $msgId;
            if (BotTick::chance($t->tempo['reaction'])) {
                $t->react((int) $msgId, (int) array_key_first($types), BotTick::between(3, 12));
            }
        }
        $s['rxSeen'] = array_slice($seen, -60);
    }
}
