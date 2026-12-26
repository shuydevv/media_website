<?php

namespace App\Service;

use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Начисление и трата «корма» маскота-рыбы (растёт в акулу по мере роста
 * fish_total_fed). Одна рыба на аккаунт ученика (не на курс) — все поля
 * плоские, прямо на User. Суммы и пороги — в config/fish.php.
 *
 * fish_milestones (json на User) сейчас этим сервисом не пишется — поле
 * зарезервировано под будущие разовые бонусы (по тому же принципу, что и
 * notification_preferences: флаг в json, а не отдельная колонка под каждый).
 */
class FishFoodService
{
    /**
     * Блокирует строку пользователя (SELECT ... FOR UPDATE, users — InnoDB)
     * внутри транзакции и прогоняет $mutator по свежей копии — общая точка
     * для всех операций, трогающих fish_corm_balance/fish_total_fed/
     * fish_unlocked_* (кормление, начисление за домашку/задание/визит, обе
     * покупки в ProfileController). Без этого два параллельных запроса
     * (двойной клик «Покормить», покупка фона и аксессуара одновременно,
     * начисление корма за домашку в момент кормления и т.п.) читают баланс
     * каждый из своей копии $user, и последний save() затирает изменение
     * другого (lost update) — баланс расходится с фактически произошедшими
     * событиями.
     *
     * $mutator получает свежую заблокированную модель, сам решает, что и
     * сохранять, и возвращает результат, который отдаётся вызывающему коду.
     * После выполнения атрибуты копируются обратно в $user, чтобы вызывающий
     * код видел актуальное состояние на уже имеющемся у него объекте.
     */
    private function withLockedUser(User $user, \Closure $mutator)
    {
        return DB::transaction(function () use ($user, $mutator) {
            $locked = User::whereKey($user->id)->lockForUpdate()->first();

            $result = $mutator($locked);

            $user->setRawAttributes($locked->getAttributes(), true);
            $user->syncOriginal();

            return $result;
        });
    }

    /**
     * Поддерживает инвариант «корм за задание = балл за задание»: считает
     * дельту между новым баллом ($row['score']) и уже начисленным за это же
     * задание ($row['fish_awarded']) и корректирует баланс на разницу — не
     * разовое начисление, а пересчёт, который одинаково работает и на
     * первую простановку балла, и на любую последующую правку (переответ в
     * визарде, куратор/админ поправил оценку). Баланс не уходит в минус:
     * если оценку снизили уже после того, как корм потрачен на кормление,
     * долг просто не образуется — при следующем повышении баллы досчитаются
     * заново от нуля, а не «в минус».
     *
     * $row — ссылка на строку per_task_results[$taskId]; вызывающий код сам
     * сохраняет submission после того, как разложит изменённые строки обратно.
     */
    public function syncTaskCorm(User $user, array &$row, bool $part1 = false): void
    {
        $newScore = (int) ($row['score'] ?? 0);
        $already  = (int) ($row['fish_awarded'] ?? 0);
        // Первая часть — config('fish.corm.part1_task_max') только за
        // полностью верный ответ (балл = max), за частично верный — 0
        // (решение автора 02.12.2026). Начисленное раньше сверх лимита не
        // отнимаем: $already тоже режем, иначе переответ на старое задание
        // за 2 балла списал бы лишний корм.
        if ($part1) {
            $cap = (int) config('fish.corm.part1_task_max', 1);
            $max = (int) ($row['max'] ?? 0);
            $newScore = ($max > 0 && $newScore >= $max) ? $cap : 0;
            $already  = min($already, $cap);
        }
        $delta    = $newScore - $already;

        if ($delta !== 0) {
            $this->withLockedUser($user, function (User $locked) use ($delta) {
                $locked->fish_corm_balance = max(0, (int) $locked->fish_corm_balance + $delta);
                $locked->save();
            });
        }

        $row['fish_awarded'] = $newScore;
    }

    /**
     * Ученик отменил незаконченную попытку — забираем корм, начисленный за
     * задания внутри неё (syncTaskCorm() при ответах в визарде). Иначе
     * «начал → ответил верно → отменил → начал заново» давал бы корм за одни
     * и те же задания сколько угодно раз. Перенесённые из прошлой попытки
     * задания (carried) не трогаем — их корм заработан в той попытке.
     */
    public function revokeSubmissionCorm(User $user, Submission $submission): void
    {
        $total = collect($submission->per_task_results ?? [])
            ->filter(fn ($row) => is_array($row) && empty($row['carried']))
            ->sum(fn ($row) => max(0, (int) ($row['fish_awarded'] ?? 0)));

        if ($total <= 0) {
            return;
        }

        $this->withLockedUser($user, function (User $locked) use ($total) {
            $locked->fish_corm_balance = max(0, (int) $locked->fish_corm_balance - $total);
            $locked->save();
        });
    }

    /**
     * Единая точка начисления бонуса за завершённую домашку (сверх корма за
     * отдельные задания, см. syncTaskCorm()) — вызывается ровно один раз на
     * сабмишен (см. SubmissionController::finishSubmit(), там это
     * гарантированно one-shot: ensureInProgress() не пускает сюда повторно
     * после смены статуса), поэтому доп. флага "уже начислено" на уровне
     * сабмишена не требуется.
     *
     * Нет ни флэта за сам факт сдачи, ни разового бонуса за первую домашку —
     * единственная награда здесь — homework_on_time_bonus, и только при
     * сдаче не позже due_at. Просрочка (status === 'expired') не даёт ничего
     * сверх уже начисленных баллов за задания. Радость (fish_joy) — за любую
     * сдачу, см. ниже.
     */
    public function awardHomeworkCompletion(User $user, Submission $submission): void
    {
        $this->withLockedUser($user, function (User $locked) use ($submission) {
            // Радость — за любую сданную домашку, и после дедлайна тоже
            // (решение автора 15.11.2026: для слабого ученика сдать хоть
            // как-то — уже повод). Опоздание и так стоит бонуса ниже.
            $this->addJoy($locked, (float) config('fish.mood.joy_homework', 100));

            if ($submission->status !== 'expired') {
                $locked->fish_corm_balance = (int) $locked->fish_corm_balance + config('fish.corm.homework_on_time_bonus');
            }
            $locked->save();
        });
    }

    /**
     * Корм (и радость акулы) за законченную сессию тренажёра — через этот
     * метод идут все тренажёры, не только термины. Сумму (0–3) считает
     * App\Service\Terms\SessionReward, one-shot гарантирует вызывающий код:
     * TermTrainer начисляет под блокировкой строки сессии и сразу пишет
     * term_sessions.corm_awarded.
     */
    public function awardTermSession(User $user, int $corm): void
    {
        if ($corm <= 0) {
            return;
        }

        $this->withLockedUser($user, function (User $locked) use ($corm) {
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance + $corm;
            // Радость — только за сессии с кормом: те же дневные лимиты, что
            // и у корма (повтор ошибок, сверхлимит без корма её не дают).
            $this->addJoy($locked, (float) config('fish.mood.joy_per_session', 35));
            $locked->save();
        });
    }

    /**
     * Радость за просмотр урока — доля от joy_per_lesson_10min за $seconds
     * секунд видео. Вызывается на каждую отметку плеера (~30 с), поэтому
     * начисляем плавно и остаток нигде не храним. Корма за это нет.
     */
    public function addLessonJoy(User $user, int $seconds): void
    {
        $joy = $seconds / 600 * (float) config('fish.mood.joy_per_lesson_10min', 10);
        if ($joy <= 0) {
            return;
        }

        $this->withLockedUser($user, function (User $locked) use ($joy) {
            $this->addJoy($locked, $joy);
            $locked->save();
        });
    }

    /** Взнос на ролик в чате трансляции (ChatClips). false — корма не хватает, ничего не списано. */
    public function spendOnClip(User $user, int $corm): bool
    {
        return $this->withLockedUser($user, function (User $locked) use ($corm) {
            if ((int) $locked->fish_corm_balance < $corm) {
                return false;
            }
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $corm;
            $locked->save();

            return true;
        });
    }

    /** Сбор на ролик не удался — вернуть взнос. Один раз — по chat_clip_pledges.refunded_at. */
    public function refundClip(User $user, int $corm): void
    {
        $this->awardChatAnswer($user, $corm);
    }

    /**
     * Корм за верный ответ в чате трансляции (LiveChatRewards). One-shot
     * гарантирует уникальный chat_rewards.message_id; забрали награду —
     * revokeChatAnswer(), баланс не уходит в минус (как revokeSubmissionCorm()).
     */
    public function awardChatAnswer(User $user, int $corm): void
    {
        if ($corm <= 0) {
            return;
        }
        $this->withLockedUser($user, function (User $locked) use ($corm) {
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance + $corm;
            $locked->save();
        });
    }

    /** Оплата обучения через СБП; один раз на платёж следит OnlinePayments::apply(). */
    public function awardSbpPayment(User $user): void
    {
        $this->withLockedUser($user, function (User $locked) {
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance + (int) config('fish.corm.sbp_payment');
            $locked->save();
        });
    }

    public function revokeChatAnswer(User $user, int $corm): void
    {
        if ($corm <= 0) {
            return;
        }
        $this->withLockedUser($user, function (User $locked) use ($corm) {
            $locked->fish_corm_balance = max(0, (int) $locked->fish_corm_balance - $corm);
            $locked->save();
        });
    }

    /**
     * Начисляет бонус за визит не чаще раза в календарный день.
     */
    public function awardDailyVisit(User $user): bool
    {
        if ($user->fish_last_active_date !== null && $user->fish_last_active_date->isToday()) {
            return false;
        }

        return $this->withLockedUser($user, function (User $locked) {
            // Перепроверяем guard уже под блокировкой строки — без этого два
            // параллельных захода на дашборд в первый визит за день (гонка,
            // не эксплуатируемая для повторного бонуса в тот же день, т.к.
            // оба запроса стартуют от одной и той же 'ещё не сегодня'-базы и
            // пишут одинаковый итог, но по-прежнему lost update по балансу,
            // если между ними влезло кормление/начисление за домашку).
            if ($locked->fish_last_active_date !== null && $locked->fish_last_active_date->isToday()) {
                return false;
            }

            // Плоское присваивание + save(), не increment(): increment() пишет
            // только свою колонку отдельным запросом и молча не подхватывает
            // другие dirty-атрибуты — fish_last_active_date иначе никогда не
            // попал бы в БД, и guard выше никогда бы не сработал.
            $locked->fish_last_active_date = now()->toDateString();
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance + config('fish.corm.daily_visit');
            $locked->save();

            return true;
        });
    }

    /**
     * «Покормить» — тратит 1 корм за нажатие (не весь баланс разом), значит
     * ощутимый прогресс на несколько уровней требует нескольких нажатий.
     * Баланс 0 — no-op (кнопка на фронте тоже должна быть недоступна, но
     * контроллер не полагается только на это).
     */
    public function feed(User $user): array
    {
        if ((int) $user->fish_corm_balance <= 0) {
            $levelBefore = $this->levelFor((int) $user->fish_total_fed);

            return ['fed' => 0, 'level_before' => $levelBefore, 'level_after' => $levelBefore, 'leveled_up' => false];
        }

        return $this->withLockedUser($user, function (User $locked) {
            // Баланс и уровень «до» — тоже под блокировкой, а не из уже
            // загруженного объекта: иначе при гонке (двойной клик, две
            // вкладки) второй запрос мог бы списать корм ниже нуля или
            // посчитать level_before от устаревшего total_fed.
            $levelBefore = $this->levelFor((int) $locked->fish_total_fed);

            if ((int) $locked->fish_corm_balance <= 0) {
                return ['fed' => 0, 'level_before' => $levelBefore, 'level_after' => $levelBefore, 'leveled_up' => false];
            }

            $fed = 1;
            $locked->fish_total_fed = (int) $locked->fish_total_fed + $fed;
            $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $fed;
            // На 100% кормить можно дальше — опыт растёт, полоса стоит.
            $this->addSatiety($locked, $fed * (float) config('fish.mood.satiety_per_feed', 10));
            $locked->save();

            $levelAfter = $this->levelFor((int) $locked->fish_total_fed);

            return [
                'fed' => $fed,
                'level_before' => $levelBefore,
                'level_after' => $levelAfter,
                'leveled_up' => $levelAfter > $levelBefore,
            ];
        });
    }

    /**
     * URL картинки маскота для уровня и состояния (default/correct/
     * partly_correct/wrong/eating). $career — $user->fish_career: с 6 уровня
     * картинку выбирает профессия. Реальный арт грузится по частям, поэтому
     * это с запасом на неполные комплекты:
     *  1) запрошенное состояние для этого уровня;
     *  2) 'wrong' → пробуем алиас 'incorrect' (на 3 уровне файл так и назван —
     *     расхождение в присланных исходниках);
     *  3) 'default' для этого же уровня, если конкретное состояние не нашлось;
     *  4) с 6 уровня — выпускник (профессия не выбрана или её арт ещё не
     *     загружен), дальше — младшие формы, у которых арт уже есть;
     *  5) старая SVG-заглушка fish-level-{N}.svg — если для уровня вообще
     *     нет персонажа в config('fish.characters') или папка ещё пустая.
     */
    public function mascotImageUrl(int $level, string $state = 'default', ?string $career = null): string
    {
        $careerLevel = (int) config('fish.career_level', 5);
        $candidates = [];

        if ($level > $careerLevel) {
            $level = min($level, $this->maxLevel());
            if ($slug = $this->careerStage($career, $level)['slug'] ?? null) {
                $candidates[] = [$level, $slug];
            }
            $level = $careerLevel;
        }
        // Арт уровня ещё не загружен — показываем ближайшую младшую форму
        // с картинкой, а не пустую заглушку.
        for ($lower = $level; $lower >= 1; $lower--) {
            if ($slug = config("fish.characters.{$lower}")) {
                $candidates[] = [$lower, $slug];
            }
        }

        $states = [$state];
        if ($state === 'wrong') {
            $states[] = 'incorrect';
        }
        if ($state !== 'default') {
            $states[] = 'default';
        }

        foreach ($candidates as [$dirLevel, $slug]) {
            foreach ($states as $candidate) {
                if ($url = $this->imageUrl("img/mascot/level-{$dirLevel}/{$slug}_{$candidate}", ['webp', 'png'])) {
                    return $url;
                }
            }
        }

        return asset("img/fish-level-{$level}.svg");
    }

    /** Название формы акулы: 1–5 — общие, 6+ — по профессии (без неё — выпускник). */
    public function levelName(int $level, ?string $career = null): string
    {
        return $this->levelNameFrom('name', 'fish.level_names', $level, $career);
    }

    /** То же в родительном падеже — «Ещё 23 корма до Большой акулы». */
    public function levelNameGenitive(int $level, ?string $career = null): string
    {
        return $this->levelNameFrom('genitive', 'fish.level_names_genitive', $level, $career);
    }

    private function levelNameFrom(string $field, string $baseKey, int $level, ?string $career): string
    {
        $careerLevel = (int) config('fish.career_level', 5);
        if ($level > $careerLevel) {
            $stage = $this->careerStage($career, min($level, $this->maxLevel()));
            if ($stage) {
                return $stage[$field];
            }
            $level = $careerLevel;
        }

        $names = config($baseKey);

        return $names[$level - 1] ?? $names[count($names) - 1];
    }

    public function maxLevel(): int
    {
        return count(config('fish.levels')) + 1;
    }

    /*
    |--------------------------------------------------------------------------
    | Профессия акулы — после «Акулы-выпускника» (config('fish.career_level'))
    | ученик выбирает ветку (config('fish.careers')); с 6 уровня картинка и
    | название идут от неё. Первый выбор бесплатный, смена — за корм.
    |--------------------------------------------------------------------------
    */

    /** @return array<string, array{label: string, emoji: string, description: string}> */
    public function careers(): array
    {
        return config('fish.careers', []);
    }

    /** Ступень профессии на уровне: slug/name/genitive или null. */
    private function careerStage(?string $career, int $level): ?array
    {
        if (!$career) {
            return null;
        }

        return config("fish.careers.{$career}.levels.{$level}");
    }

    /** Дорос ли до выбора профессии. */
    public function canChooseCareer(User $user): bool
    {
        return $this->levelFor((int) $user->fish_total_fed) >= (int) config('fish.career_level', 5);
    }

    /** Дорос, но ещё не выбрал — показывать окно выбора. */
    public function needsCareerChoice(User $user): bool
    {
        return !$user->fish_career && $this->canChooseCareer($user);
    }

    /** Картинка профессии для окна выбора — первая ступень, без неё — выпускник. */
    public function careerPreviewUrl(string $career): string
    {
        $first = array_key_first(config("fish.careers.{$career}.levels", [])) ?? ((int) config('fish.career_level', 5) + 1);

        return $this->mascotImageUrl($first, 'default', $career);
    }

    /**
     * Выбор или смена профессии. Первый выбор бесплатный, смена — за
     * config('fish.career_change_price'); уровень и опыт не меняются.
     *
     * @return string 'level'|'unknown'|'same'|'insufficient'|'chosen'|'changed'
     */
    public function chooseCareer(User $user, string $career): string
    {
        if (!array_key_exists($career, $this->careers())) {
            return 'unknown';
        }
        if (!$this->canChooseCareer($user)) {
            return 'level';
        }

        $price = (int) config('fish.career_change_price', 50);

        return $this->withLockedUser($user, function (User $locked) use ($career, $price) {
            $current = $locked->fish_career;

            if ($current === $career) {
                return 'same';
            }
            if ($current) {
                if ((int) $locked->fish_corm_balance < $price) {
                    return 'insufficient';
                }
                $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $price;
            }

            $locked->fish_career = $career;
            $this->addJoy($locked, (float) config('fish.mood.joy_purchase', 100));
            $locked->save();

            return $current ? 'changed' : 'chosen';
        });
    }

    /**
     * Фон за маскотом. $slug — обычно $user->fish_background; null (ещё не
     * выбирал) — общий дефолт из config('fish.default_background').
     */
    public function backgroundImageUrl(?string $slug = null): string
    {
        $slug = $slug ?? config('fish.default_background');

        return $this->imageUrl("img/mascot/background/{$slug}", ['webp', 'jpg']) ?? asset("img/mascot/background/{$slug}.jpg");
    }

    /**
     * Первый существующий вариант картинки. WebP рядом с исходником
     * (PNG/JPG) в 5–20 раз легче — на слабом интернете это заметно;
     * исходник — запасной, пока WebP не положили.
     */
    private function imageUrl(string $base, array $extensions): ?string
    {
        foreach ($extensions as $ext) {
            if (file_exists(public_path("{$base}.{$ext}"))) {
                return asset("{$base}.{$ext}");
            }
        }

        return null;
    }

    /**
     * Слаги фонов, реально лежащих на диске (public/img/mascot/background/*.jpg)
     * — не только те, что уже описаны в config('fish.background_labels'), чтобы
     * новый файл сразу появлялся в выборе без правки конфига. Подпись — из
     * конфига, если есть, иначе сам слаг с большой буквы.
     *
     * Порядок: сначала бесплатные (дефолтный фон — первым среди них), затем
     * платные по возрастанию цены — ученик сразу видит, что доступно даром,
     * а дальше понятную лестницу "дешевле → дороже", а не вперемешку по
     * алфавиту.
     *
     * @return array<string, string> slug => подпись
     */
    public function availableBackgrounds(?User $user = null): array
    {
        $labels = config('fish.background_labels', []);
        $files = glob(public_path('img/mascot/background/*.jpg')) ?: [];
        $free = config('fish.free_backgrounds', []);
        $default = config('fish.default_background');
        $purchased = $user?->fish_unlocked_backgrounds ?? [];

        $backgrounds = [];
        foreach ($files as $file) {
            $slug = pathinfo($file, PATHINFO_FILENAME);

            // Сезонный фон вне своего периода не показывается вообще (не
            // просто заблокирован) — кроме тех, кто его уже купил: купленное
            // остаётся навсегда. Без $user (проверка покупки) — только в
            // сезон: купить вне сезона нельзя.
            if (!$this->isBackgroundInSeason($slug) && !in_array($slug, $purchased, true)) {
                continue;
            }

            $backgrounds[$slug] = $labels[$slug] ?? ucfirst(str_replace('_', ' ', $slug));
        }

        uksort($backgrounds, function (string $a, string $b) use ($free, $default) {
            $aFree = in_array($a, $free, true);
            $bFree = in_array($b, $free, true);

            if ($aFree !== $bFree) {
                return $aFree ? -1 : 1;
            }

            if ($a === $default || $b === $default) {
                return $a === $default ? -1 : 1;
            }

            if (!$aFree) {
                $priceDiff = $this->backgroundPrice($a) <=> $this->backgroundPrice($b);
                if ($priceDiff !== 0) {
                    return $priceDiff;
                }
            }

            return strcmp($a, $b);
        });

        return $backgrounds;
    }

    /**
     * Не сезонный фон — всегда; сезонный — только в свой период
     * (config('fish.seasonal_backgrounds'), даты 'мм-дд' включительно;
     * период может переходить через Новый год).
     */
    public function isBackgroundInSeason(string $slug): bool
    {
        $season = config("fish.seasonal_backgrounds.{$slug}");
        if (!$season) {
            return true;
        }

        $today = now()->format('m-d');

        return $season['from'] <= $season['to']
            ? $today >= $season['from'] && $today <= $season['to']
            : $today >= $season['from'] || $today <= $season['to'];
    }

    /**
     * Фон бесплатный (config('fish.free_backgrounds')) или уже куплен этим
     * пользователем (User::$fish_unlocked_backgrounds).
     */
    public function isBackgroundUnlocked(User $user, string $slug): bool
    {
        if (in_array($slug, config('fish.free_backgrounds', []), true)) {
            return true;
        }

        return in_array($slug, $user->fish_unlocked_backgrounds ?? [], true);
    }

    /**
     * Слаги фонов, доступные этому пользователю прямо сейчас (бесплатные +
     * купленные) — для рендера выбора в профиле.
     *
     * @return string[]
     */
    public function unlockedBackgroundsFor(User $user): array
    {
        $free = config('fish.free_backgrounds', []);
        $purchased = $user->fish_unlocked_backgrounds ?? [];

        return array_values(array_unique(array_merge($free, $purchased)));
    }

    /**
     * Цена фона по тирам (config('fish.background_prices')) — фолбэк 20
     * (тир "обычный") на случай, если добавили новый фон на диск, но ещё
     * не прописали ему цену в конфиге.
     */
    public function backgroundPrice(string $slug): int
    {
        return (int) (config("fish.background_prices.{$slug}") ?? 20);
    }

    /**
     * Покупка фона — атомарно под блокировкой строки пользователя:
     * ProfileController раньше делал check-then-act (читал баланс из уже
     * загруженной модели, проверял в PHP, потом save()) без транзакции и
     * без лока — два параллельных запроса (например, покупка фона и
     * аксессуара одновременно, или два клика по разным фонам) оба видели
     * один и тот же баланс, оба проходили проверку и оба списывали от одной
     * базы: итог — оба предмета разблокированы, хотя денег хватало на один.
     *
     * @return string 'already_unlocked'|'insufficient'|'purchased'
     */
    public function purchaseBackground(User $user, string $slug): string
    {
        if ($this->isBackgroundUnlocked($user, $slug)) {
            return 'already_unlocked';
        }

        $price = $this->backgroundPrice($slug);

        return $this->withLockedUser($user, function (User $locked) use ($slug, $price) {
            $unlocked = $locked->fish_unlocked_backgrounds ?? [];

            if (in_array($slug, config('fish.free_backgrounds', []), true) || in_array($slug, $unlocked, true)) {
                return 'already_unlocked';
            }

            if ((int) $locked->fish_corm_balance < $price) {
                return 'insufficient';
            }

            $unlocked[] = $slug;

            $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $price;
            $locked->fish_unlocked_backgrounds = array_values(array_unique($unlocked));
            // Сразу выбираем купленный фон — если покупаешь, явно хочешь его применить.
            $locked->fish_background = $slug;
            $this->addJoy($locked, (float) config('fish.mood.joy_purchase', 100));
            $this->markPurchased($locked);
            $locked->save();

            return 'purchased';
        });
    }

    /*
    |--------------------------------------------------------------------------
    | Аксессуары рыбы — вторая косметическая категория, тот же принцип, что
    | и у фонов выше (бесплатный дефолт + платные по тирам), но список задан
    | прямо в конфиге (fish.accessories), а не сканированием диска: реального
    | арта ещё нет, картинок в public/ под них не существует.
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<string, string> slug => подпись
     */
    public function availableAccessories(): array
    {
        return collect(config('fish.accessories', []))
            ->map(fn (array $a) => $a['label'] ?? ucfirst($a))
            ->all();
    }

    public function accessoryEmoji(string $slug): string
    {
        return (string) (config("fish.accessories.{$slug}.emoji") ?? '❔');
    }

    public function accessoryPrice(string $slug): int
    {
        return (int) (config("fish.accessories.{$slug}.price") ?? 0);
    }

    /**
     * Аксессуар бесплатный (config('fish.free_accessories')) или уже куплен
     * этим пользователем (User::$fish_unlocked_accessories).
     */
    public function isAccessoryUnlocked(User $user, string $slug): bool
    {
        if (in_array($slug, config('fish.free_accessories', ['none']), true)) {
            return true;
        }

        return in_array($slug, $user->fish_unlocked_accessories ?? [], true);
    }

    /**
     * Покупка аксессуара — та же атомарная схема под блокировкой строки
     * пользователя, что и у purchaseBackground() выше (см. комментарий там
     * про lost update при параллельных покупках).
     *
     * @return string 'already_unlocked'|'insufficient'|'purchased'
     */
    public function purchaseAccessory(User $user, string $slug): string
    {
        if ($this->isAccessoryUnlocked($user, $slug)) {
            return 'already_unlocked';
        }

        $price = $this->accessoryPrice($slug);

        return $this->withLockedUser($user, function (User $locked) use ($slug, $price) {
            $unlocked = $locked->fish_unlocked_accessories ?? [];

            if (in_array($slug, config('fish.free_accessories', ['none']), true) || in_array($slug, $unlocked, true)) {
                return 'already_unlocked';
            }

            if ((int) $locked->fish_corm_balance < $price) {
                return 'insufficient';
            }

            $unlocked[] = $slug;

            $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $price;
            $locked->fish_unlocked_accessories = array_values(array_unique($unlocked));
            // Сразу выбираем купленный аксессуар — та же логика, что и у фонов.
            $locked->fish_accessory = $slug;
            $this->addJoy($locked, (float) config('fish.mood.joy_purchase', 100));
            $this->markPurchased($locked);
            $locked->save();

            return 'purchased';
        });
    }

    /**
     * @return string[]
     */
    public function unlockedAccessoriesFor(User $user): array
    {
        $free = config('fish.free_accessories', ['none']);
        $purchased = $user->fish_unlocked_accessories ?? [];

        return array_values(array_unique(array_merge($free, $purchased)));
    }

    /*
    |--------------------------------------------------------------------------
    | Еда для акулы — третья косметическая категория, тот же принцип, что и
    | у аксессуаров выше (список в конфиге fish.foods, бесплатные + платные).
    | Выбранная еда — это иконка корма во всём UI и падающие при кормлении
    | кусочки, на экономику (суммы корма) не влияет.
    |--------------------------------------------------------------------------
    */

    /**
     * @return array<string, string> slug => подпись
     */
    public function availableFoods(): array
    {
        return collect(config('fish.foods', []))
            ->map(fn (array $f) => $f['label'] ?? '')
            ->all();
    }

    public function foodPrice(string $slug): int
    {
        return (int) (config("fish.foods.{$slug}.price") ?? 0);
    }

    /**
     * С какого уровня акулы еду можно купить (config 'min_level'), 1 — сразу.
     */
    public function foodMinLevel(string $slug): int
    {
        return (int) (config("fish.foods.{$slug}.min_level") ?? 1);
    }

    /**
     * Неизвестный/удалённый из конфига слаг (или null — ещё не выбирал)
     * отрисуется едой по умолчанию.
     */
    public function foodImageUrl(?string $slug = null): string
    {
        $slug = $this->resolveFood($slug);

        return asset('img/food/'.(config("fish.foods.{$slug}.image") ?? $slug).'.svg');
    }

    /**
     * Картинка в самом выборе еды (профиль → «Еда») — всегда {slug}.svg,
     * без подмены через 'image': у снюса там банка, а иконка корма в
     * остальном UI — пакетик (см. foodImageUrl()).
     */
    public function foodPickerImageUrl(string $slug): string
    {
        return asset('img/food/'.$slug.'.svg');
    }

    public function foodCrumbUrl(?string $slug = null): string
    {
        $slug = $this->resolveFood($slug);

        return asset('img/food/'.(config("fish.foods.{$slug}.crumb") ?? config("fish.foods.{$slug}.image") ?? $slug).'.svg');
    }

    private function resolveFood(?string $slug): string
    {
        return $slug && config("fish.foods.{$slug}") ? $slug : config('fish.default_food', 'burger');
    }

    public function isFoodUnlocked(User $user, string $slug): bool
    {
        if (in_array($slug, config('fish.free_foods', []), true)) {
            return true;
        }

        return in_array($slug, $user->fish_unlocked_foods ?? [], true);
    }

    /**
     * Покупка еды — та же атомарная схема под блокировкой строки
     * пользователя, что и у purchaseBackground()/purchaseAccessory() выше.
     *
     * @return string 'already_unlocked'|'level'|'insufficient'|'purchased'
     */
    public function purchaseFood(User $user, string $slug): string
    {
        if ($this->isFoodUnlocked($user, $slug)) {
            return 'already_unlocked';
        }

        // Уровень только растёт (fish_total_fed не уменьшается), поэтому
        // проверки до блокировки строки достаточно.
        if ($this->levelFor((int) $user->fish_total_fed) < $this->foodMinLevel($slug)) {
            return 'level';
        }

        $price = $this->foodPrice($slug);

        return $this->withLockedUser($user, function (User $locked) use ($slug, $price) {
            $unlocked = $locked->fish_unlocked_foods ?? [];

            if (in_array($slug, config('fish.free_foods', []), true) || in_array($slug, $unlocked, true)) {
                return 'already_unlocked';
            }

            if ((int) $locked->fish_corm_balance < $price) {
                return 'insufficient';
            }

            $unlocked[] = $slug;

            $locked->fish_corm_balance = (int) $locked->fish_corm_balance - $price;
            $locked->fish_unlocked_foods = array_values(array_unique($unlocked));
            // Сразу выбираем купленную еду — та же логика, что и у фонов.
            $locked->fish_food = $slug;
            $this->addJoy($locked, (float) config('fish.mood.joy_purchase', 100));
            $this->markPurchased($locked);
            $locked->save();

            return 'purchased';
        });
    }

    /**
     * @return string[]
     */
    public function unlockedFoodsFor(User $user): array
    {
        $free = config('fish.free_foods', []);
        $purchased = $user->fish_unlocked_foods ?? [];

        return array_values(array_unique(array_merge($free, $purchased)));
    }

    /*
    |--------------------------------------------------------------------------
    | Полосы «Сытость» и «Радость» (App\Service\FishMood, config fish.mood).
    | В БД — значение на момент *_at; текущее считается здесь. *_at null —
    | новый ученик, отсчёт с регистрации (у старых migration проставила
    | момент выкладки).
    |--------------------------------------------------------------------------
    */

    public function satiety(User $user): float
    {
        return FishMood::fromConfig()->current((float) ($user->fish_satiety ?? 100), $this->moodSince($user, 'fish_satiety_at'), now());
    }

    public function joy(User $user): float
    {
        return FishMood::fromConfig()->current((float) ($user->fish_joy ?? 100), $this->moodSince($user, 'fish_joy_at'), now());
    }

    /**
     * Обе полосы для UI, целыми процентами; hungry/sad — ниже порога
     * fish.mood.low (тогда маскот в позе wrong и своя реплика).
     *
     * full_* — от fish.mood.full (сердечки бьются, обе полные — поза correct).
     *
     * @return array{satiety: int, joy: int, hungry: bool, sad: bool, full_satiety: bool, full_joy: bool}
     */
    public function moodFor(User $user): array
    {
        $low = (float) config('fish.mood.low', 30);
        $satiety = $this->satiety($user);
        $joy = $this->joy($user);

        return [
            'satiety' => (int) round($satiety),
            'joy' => (int) round($joy),
            'hungry' => $satiety < $low,
            'sad' => $joy < $low,
            'full_satiety' => $satiety >= (float) config('fish.mood.full', 90),
            'full_joy' => $joy >= (float) config('fish.mood.full', 90),
        ];
    }

    /** Картинка маскота в покое с учётом полос: голодная/грустная — wrong, обе полные — correct. */
    public function restingImageUrl(User $user, ?int $level = null): string
    {
        $level ??= $this->levelFor((int) $user->fish_total_fed);
        $mood = $this->moodFor($user);

        // Обе полосы полные — радостная поза, как при верном ответе
        // (решение автора 16.11.2026).
        $state = match (true) {
            $mood['hungry'] || $mood['sad'] => 'wrong',
            $mood['full_satiety'] && $mood['full_joy'] => 'correct',
            default => 'default',
        };

        return $this->mascotImageUrl($level, $state, $user->fish_career);
    }

    /**
     * Покупка была — на дашборде рыба один раз скажет «Обновка!» (см.
     * FishSpeech). Кэш, а не колонка: реакция разовая и не страшно её
     * потерять.
     */
    private function markPurchased(User $user): void
    {
        \Illuminate\Support\Facades\Cache::put('fish-bought:'.$user->id, true, now()->addDays(3));
    }

    /** Была ли покупка, о которой рыба ещё не сказала; сбрасывает отметку. */
    public function pullPurchased(User $user): bool
    {
        return (bool) \Illuminate\Support\Facades\Cache::pull('fish-bought:'.$user->id);
    }

    // Вызываются внутри withLockedUser() — save() делает вызывающий код.
    private function addSatiety(User $locked, float $amount): void
    {
        $locked->fish_satiety = FishMood::fromConfig()->add((float) ($locked->fish_satiety ?? 100), $this->moodSince($locked, 'fish_satiety_at'), now(), $amount);
        $locked->fish_satiety_at = now();
    }

    private function addJoy(User $locked, float $amount): void
    {
        $locked->fish_joy = FishMood::fromConfig()->add((float) ($locked->fish_joy ?? 100), $this->moodSince($locked, 'fish_joy_at'), now(), $amount);
        $locked->fish_joy_at = now();
    }

    private function moodSince(User $user, string $column): ?\Carbon\CarbonInterface
    {
        return $user->{$column} ?? $user->created_at;
    }

    public function levelFor(int $totalFed): int
    {
        $levels = config('fish.levels');
        $level = 1;

        foreach ($levels as $threshold) {
            if ($totalFed >= $threshold) {
                $level++;
            }
        }

        return $level;
    }

    /**
     * @return array{level: int, current: int, needed: int|null, isMax: bool}
     */
    public function progressFor(int $totalFed): array
    {
        $levels = config('fish.levels');
        $level = $this->levelFor($totalFed);

        if ($level > count($levels)) {
            return ['level' => $level, 'current' => $totalFed, 'needed' => null, 'isMax' => true];
        }

        $prevThreshold = $level > 1 ? $levels[$level - 2] : 0;
        $nextThreshold = $levels[$level - 1];

        return [
            'level' => $level,
            'current' => $totalFed - $prevThreshold,
            'needed' => $nextThreshold - $prevThreshold,
            'isMax' => false,
        ];
    }
}
