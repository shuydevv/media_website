# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Что это за проект

Образовательная платформа (подготовка к ЕГЭ/экзаменам): курсы с расписанием сессий/уроков,
банк заданий, домашние работы с автопроверкой + проверкой ментором/ИИ, промокоды и биллинг
по подписке, блог (посты/шпаргалки/упражнения), геймификация (рыба-маскот).

Laravel 10 / PHP 8.1, MySQL, Blade + Tailwind + Vite (без SPA-фреймворка — обычные
контроллеры возвращают Blade-вьюхи, немного vanilla JS). Один монолит `main-app/`.

## Команды

```bash
composer install
npm install
cp .env.example .env && php artisan key:generate

php artisan serve          # backend
npm run dev                # vite dev-сервер (assets)
npm run build               # prod-сборка assets

php artisan migrate
php artisan test                                    # весь набор (PHPUnit)
php artisan test --filter=AutoGraderTest             # один тест/класс
php artisan test tests/Unit/Service/Homework/AutoGraderTest.php
vendor/bin/pint                                     # форматирование (Laravel Pint)
```

Тестов немного и они не покрывают контроллеры/политики — не полагайся на зелёный `test`
как на доказательство корректности авторизации, руками проверяй policy/middleware.

Тесты идут на **SQLite в памяти** (`phpunit.xml`, `force="true"`) с `RefreshDatabase` в
базовом `tests/TestCase.php` — MySQL не нужен и не трогается; `beforeRefreshingDatabase()`
падает, если вдруг подключение не SQLite `:memory:`. Поэтому MySQL-специфичные миграции
(`MODIFY`, `ENGINE`, `IF()` в вычисляемой колонке) имеют ветку для не-MySQL драйвера, а
`GET_LOCK` в `SubmissionReviewController` — фоллбек на `Cache::lock`; новые миграции с
сырым SQL пиши так же. `doctrine/dbal` (dev) нужен для `->change()` на SQLite. Тест
row-lock промокодов на SQLite пропускается. Старые тесты с ручной очисткой в `tearDown()`
работают и так, новые её не требуют.

## Архитектура: как всё связано

Роуты (`routes/web.php`) не сгруппированы по одному признаку — там вперемешку живут группы
по namespace (`admin/*` CRUD) и отдельные плоские `Route::` вызовы, добавленные позже поверх.
При добавлении нового роута сначала найди похожий пример рядом, а не полагайся на общую схему
файла целиком.

**Роли** — `User::role` (int): `ROLE_ADMIN=1`, `ROLE_READER=2` (студент), `ROLE_MENTOR=3`.
Проверяются двумя параллельными механизмами, которые не всегда синхронны:
- middleware-алиасы `admin` / `mentor` (`App\Http\Middleware\AdminMiddleware`,
  `MentorMiddleware`) — вешаются на группы роутов;
- Policies (`app/Policies/*`) — `CoursePolicy`, `HomeworkPolicy`, `LessonPolicy`,
  `SubmissionPolicy` — должны вызываться через `$this->authorize()`/`Gate`, но местами это
  забыто (см. раздел "Известные ловушки" ниже) — не считай наличие Policy доказательством,
  что она реально применяется в конкретном контроллере.

**Домены и модели** (`app/Models`):
- `Course` → `CourseSession` (сессии/даты) → `Lesson` (`hasManyThrough` от Course).
  `Course.users()`/`students()` — pivot `course_user` (`CourseUser`), которая несёт
  billing-состояние (см. ниже), а не просто факт зачисления.
- `Homework` (привязана к `lesson_id`, опционально `mock_number` для пробников) →
  `HomeworkTask` (задания внутри конкретной домашки, могут ссылаться на `Task` из банка
  через `task_id`, либо быть заданы inline).
- `Task` — банк заданий, переиспользуется в трёх местах: домашки (`HomeworkTask.task_id`),
  самостоятельное решение в ЛК (`TaskAttempt`, вне `Submission`), публичная SEO-страница
  (`is_public`). Критерии проверки и максимальный балл живут **не на самом Task**, а в
  `TaskCriteria`, ключ — пара `(category_id, number)`: балл/критерии — свойство *номера
  задания в экзамене*, общее для всех вхождений с этим номером, а не конкретной карточки.
  `Task::criteria_override` — редкое точечное исключение только для критериев (не для
  баллов). См. развёрнутый комментарий в начале `app/Models/Task.php`.
- `Submission` — попытка сдачи домашки студентом. `answers`/`per_task_results`/`ai_drafts` —
  JSON-колонки. Есть pessimistic-lock для проверки ментором (`locked_by`/`lock_expires_at`,
  сервис `ReviewLock`) — чтобы два ментора не проверяли одну работу одновременно; логика
  "все ли ручные задания закрыты" разная для ментора (`allManualTasksClosedForMentor`,
  skip засчитывается) и для админа (`allManualTasksClosedForAdmin`, только реальные данные).
- Автопроверка авто-типов заданий — `App\Service\Homework\AutoGrader` (общий для
  `Submission` и самостоятельного прорешивания `Task`). Ручные типы (сочинение и т.п.)
  идут на проверку ментору/ИИ.
- ИИ-проверка (черновик оценки для ментора, не финальное решение) — `OpenAIService::draftScore()`,
  контроллер `Mentor\ReviewAiController`. Есть моковый режим (`config('openai.use_mock')`)
  и локальный эвристический фоллбек при недоступности API — оба нужны, чтобы UI ментора не
  оставался пустым в dev/при сетевых сбоях. Промпт жёстко требует чистый JSON без markdown.
- Биллинг подписки на курс — `App\Service\BillingService` + pivot `course_user`
  (`billing_interval_days`, `next_payment_due_at`, `promised_payment_*`, `autopay_enabled`).
  "Обещанный платёж" (`promise`) — временная отсрочка при просрочке, не настоящий платёж.
  `recordPayment()` — единая точка записи оплаты: вручную (админом в CRM) или онлайн-оплатой ЮKassa
  (`method = yookassa`, см. «Онлайн-оплата ЮKassa» ниже).
- Промокоды — `PromoCode.kind`: `access` (даёт доступ к курсу) или `discount` (скидка на
  регулярную оплату). Поиск/валидация — `Service/Pricing/PromoLookup`, расчёт цены —
  `Service/Pricing/PromoPricing` (чистая функция, общая для чекаута и биллинга).
  Оба флоу активации (`RedeemController::redeem()`, `BillingService::applyPromoCode()`)
  блокируют строку `promo_codes` через `lockForUpdate()` под `DB::transaction()` перед
  инкрементом `used_count` — см. известную ловушку про MyISAM/InnoDB ниже, без неё это
  ничего не давало. `applyPromoCode()` также не даёт подключить discount-код поверх уже
  подключённого — сначала `removePromoCode()`, иначе `used_count` можно было накручивать
  без per-user лимита в обход UI. Regression-тесты — `tests/Feature/Promo/
  PromoCodeRedemptionTest.php`.
- Геймификация "рыба" — `User.fish_*` поля + `FishFoodService` + `Student\FishController`
  (`POST /student/fish/feed`), настройки уровней в `config/fish.php`. Косметика, намеренно
  не завязана на billing-статус (см. комментарий у роута в `web.php`). Полосы «Сытость»/
  «Радость» — `fish_satiety`/`fish_joy` + `*_at` (значение на момент, текущее считает
  `FishMood` при показе, без крона), числа — `config('fish.mood')`; растут в
  `FishFoodService` (кормление, `awardTermSession`, сдача домашки, покупки, просмотр урока — `addLessonJoy` на каждую отметку плеера), низкие — поза
  `wrong` и реплики `hungry`/`bored`/`mood_low` в `FishSpeech`. Ничего не отнимают. Показ —
  значки на квадрате с рыбой (`student/partials/fish-hud`, OOB-свап при кормлении).

- Тренажёр терминов (задание 18) — `/student/terms`, интервальное повторение 190 понятий
  обществознания. Правила целиком в `docs/terms/Механика тренажёра терминов задание 18.md` —
  читай её перед правкой, почти у каждого числа там есть причина. База терминов —
  `docs/terms/egkh_terms_18.json`, заливается `php artisan terms:import` (`TermImporter`):
  руками в таблицах `terms`/`term_features` ничего не правится, тексты признаков без
  согласования автора не переписываются (правила — в спеке, «Формулировки признаков»). Код — `app/Service/Terms/`: чистая логика
  без БД (`TermSchedule`, `AnswerMatcher`, `SessionReward`, `DistractorPicker`, тесты в
  `tests/Unit/Service/Terms` — на `PHPUnit\Framework\TestCase`, базу не трогают) и
  `TermTrainer` — сессии и запись прогресса (`user_terms`, `term_sessions`). Доступ —
  `TermAccess` + middleware `terms.access`, не `billing.current`. Корм за сессию идёт через
  `FishFoodService::awardTermSession()`. Проверить «следующий день» — `php artisan terms:shift`.
  Админка «Термины» (`/admin/terms/*`): фото, доступ (доп. курсы и отдельные ученики),
  жалобы учеников из квиза.
- Тренажёр дат по истории — `/student/dates`, события и правления с годами. Устроен как
  тренажёр терминов, отличия — `docs/history/Тренажёр дат — механика.md`. База —
  `docs/history/events_base.json` (события + правления, факты из «Супершпоры» автора),
  заливается `php artisan dates:import`; руками в `hist_*` не правится. Код —
  `app/Service/Dates/` (`DateTrainer` — сессии, `YearAnswer` — ввод года, `HistImporter`),
  расписание/корм/дистракторы — общие классы из `Service/Terms`. Таблицы `hist_*`,
  доступ — `HistAccess` + `dates.access`. Скрипт экрана сессии общий с терминами —
  `student/terms/partials/session-script.blade.php` (ищет элементы по id: экраны дат
  держат ту же разметку). «Следующий день» — `php artisan dates:shift`.
- Тренажёр культуры (история) — `/student/culture`, правила — `docs/culture/Тренажёр культуры — механика.md`.
  Экскурсия (6 экспонатов; по умолчанию Муза берёт из разных залов, можно отметить залы галочками; карточки → «экзамен смотрителя», одна в день; уровни 2/3 — после 70 %
  предыдущего), повторение (одно задание на экспонат, вид — давнее всего не выпадавший; в конце — соответствие
  «как в ЕГЭ»), «Мой музей». База — `docs/culture/culture_base.json` + `styles.json` (подсказки стилей), собирается
  `data_culture/tools/build.py` вне репозитория (руками JSON не править), заливка — `php artisan culture:import`
  (картинки → `storage/app/public/culture/`). Код — `app/Service/Culture/`: чистые `CulturePicker` (варианты «похожие,
  но не спорные») и `CultureTaskBuilder` (виды заданий; тест по всей базе — `tests/Unit/Service/Culture`),
  `CultureTrainer` — сессии и прогресс (`user_culture.task_log`). Доступ — `HistAccess` (`culture.access`),
  «следующий день» — `php artisan culture:shift`. Маскот — Муза-медуза (`culture.mascot`, картинки `img/trainers/mascots/muse_*`; `null` → рыба ученика).
- Тренажёр карт (история) — `/student/maps`, правила — `docs/maps/Тренажёр карт — механика.md`. Эпохи → уровни
  (следующий открывается после этапа 3 всех карт уровня) → карта с пятью этапами по дням. База —
  `docs/maps/maps_base.json` (собирает `data_maps/tools/build.py` вне репозитория), заливка — `php artisan maps:import`.
  Код — `app/Service/Maps/` (`MapTrainer`), задания этапа собирает скрипт `student/maps/partials/run-script`.
  Доступ — `HistAccess` (`maps.access`), «следующий день» — `php artisan maps:shift`.
- «Верные суждения» — `/student/statements`, верно/неверно по суждениям из заданий ЕГЭ
  с пояснением после ответа. Правила — `docs/statements/Верные суждения — механика.md`.
  База — `docs/statements/statements.json` (собрана из выгрузки ege-hub скриптом
  `tools/statements/build_from_egehub.py`, дальше правится руками в JSON — сборку не
  перезапускать), заливается `php artisan statements:import`. Ученику — только
  `status = active`. Код — `app/Service/Statements/`: чистая логика `StatementSchedule`,
  `StatementPicker` (тесты — `tests/Unit/Service/Statements`), `StatementTrainer` —
  сессии и прогресс (`user_statements`, `statement_sessions`, лог `statement_answers`).
  Доступ — `TermAccess` через middleware `statements.access`. Корм — `awardTermSession()`.
  Станций две — обществознание и история (с 08.12.2026): один тренажёр, поле `subject` у
  `statements`/`statement_sessions`, настройки предмета — `config('statements.subjects')` +
  `StatementSubject`, тренажёр предмета — `StatementTrainer::forSubject()`. История —
  `/student/history-statements`, доступ `HistAccess`, карточка `HistoryStatementsTrainerCard`,
  база — порции в `docs/statements_history/` → `tools/statements/build_history.py` →
  `statements:import --subject=history` (импорт трогает только свой предмет). Правила базы
  истории — `docs/statements_history/Верные суждения по истории.md`. Третья станция — ОГЭ «Верно — неверно»
  (`/student/oge-statements`, subject `oge`, доступ `OgeAccess`, зал `oge_social`): суждения А/Б из банка ОГЭ,
  `tools/statements/build_oge.py` → `docs/statements_oge/statements.json` → `statements:import --subject=oge`;
  пояснения — только из разборов банка, разложенные вручную — `explanations.json`;
  политика и право добраны из базы ЕГЭ — `from_ege.json`.
- Станция «Задания» — обществознание (`/student/ege`) и история (`/student/history-ege`): один тренажёр
  `TaskTrainer::forSubject()`, предмет — `TaskSubject` + `config('task_trainer.subjects')`, поле `subject` у
  `tasks`/`task_rounds`. Банк истории — `tools/bank/build_history_from_egehub.py` → `docs/bank_history/tasks.json`,
  заливка — `php artisan bank:import --subject=history`. Баллы ЕГЭ 2027 — `TaskTrainer::historyScore()`.
  Третья станция — «Задания» ОГЭ (`/student/oge-tasks`, subject `oge`, банк ОГЭ, доступ `OgeAccess`, зал `oge_social`):
  вторая часть — номера не подряд (`part2_numbers`: 1, 7, 8, 12, 17–20), самопроверка — `config/task_selfcheck_oge.php`.
- Библиотека — `/student/library`, книги-темы с карточками и вопросами по истории и обществознанию. Правила —
  `docs/library/Библиотека — механика.md`, книги — `docs/library/*/*.json` → `php artisan library:import` (новые —
  черновики, статус меняет админ кнопкой). Код — `app/Service/Library/`, карточки — `public/js/library.js`.
  Финал книги — раунд «Заданий» с `kind = book`: в лимиты, повторы и план станции не входит.
- Тренажёры на дашборде — в блоке с рыбой: кнопка «Тренажёры» и реплика рыбы в облачке.
  Тренажёров несколько — кнопка ведёт на общую страницу `/student/trainers`.
  Тренажёр регистрируется в `config/trainers.php` (класс с интерфейсом
  `App\Service\Trainers\Trainer`: сообщает ситуацию и свои слова). Что говорит рыба —
  `FishSpeech` + `config/fish_speech.php` (фразы согласованы с автором, не переписывать).
  Закрытые крестиком реплики помнит браузер; вернуть — `/student/dashboard?fish=reset`.
- «План на сегодня» в «Качалке» — 2–3 тренажёра (по числу активных курсов) под норму в
  минутах, которую выбирает ученик (`users.trainer_daily_minutes`). Правила —
  `docs/trainers/План дня — механика.md`. Сборка — `DailyPlanner` (чистая), снимок дня
  `daily_plans` и отметки «сделано» — `DailyPlanService` (scoped), вызывается из
  `TrainerHub`. Пока пункт не сделан, тренажёр режет сессию квотой плана (`planCap()`);
  счётчики и рыба считают только план. Новый тренажёр — `kind` в статусе,
  `planSessions()`, строка в `config/daily_plan.php`.

- ЕГЭ и ОГЭ — экзамен живёт на категории (`categories.exam`: `ege`/`oge`, по умолчанию `ege`),
  всё остальное узнаёт его через категорию: `App\Support\Exam` (`ofCourse`/`ofHomework`/`forUser`/
  `isOgeOnly`, подписи и числа — `config/exam.php`). «Обществознание ОГЭ» — отдельная категория со
  своими номерами и критериями (`TaskCriteria` по паре категория+номер). Правило автора: ученик, у
  которого только курсы ОГЭ, нигде не видит «ЕГЭ»; тренажёры у экзаменов разные. Поэтому поиск
  предмета по названию категории (`terms/dates.subject_keyword`, `BankImporter::findCategory`) идёт
  только среди категорий ЕГЭ, `Task::forTrainer()` — только банк экзамена станции, залы «Качалки» помечены
  `'exam'` и чужие не показываются (нет залов — редирект на дашборд). Чьи тренажёры видит ученик —
  `Exam::trainerExams`: только ОГЭ — тренажёры ОГЭ, ЕГЭ или ЕГЭ+ОГЭ — только ЕГЭ (решение автора 22.12.2026;
  фильтр в `TrainerHub`/`TrainersController`, `OgeAccess` таким ученикам закрыт). Пробник — время экзамена
  (`Homework::mockTimeLimitMinutes()`: ЕГЭ 210, ОГЭ 180), у пробника ОГЭ — первичный балл и отметка
  2–5 (`Exam::ogeGrade`, шкала в `config/exam.php` — ПРЕДВАРИТЕЛЬНАЯ, до письма Рособрнадзора).
  ИИ-проверка получает `exam` и берёт правила `resources/ai/grading/<предмет>_oge.md` для ОГЭ
  (`obshchestvoznanie_oge.md` — по демоверсии ОГЭ 2027: 20 заданий, 32 балла). Сторож —
  `tests/Feature/Exam/OgeSeparationTest.php` (страницы ученика ОГЭ без «ЕГЭ»): новую страницу
  ученика добавляй в его список.
  Банк ОГЭ — `tools/bank/build_oge_from_egehub.py` → `docs/bank_oge/tasks.json` (`"exam": "oge"`, `"subject": "oge"`),
  заливка — `php artisan bank:import --subject=oge` (категория ОГЭ по названию; или `--category=<id ОГЭ>`) (команда не даст
  залить файл в категорию другого экзамена; импорт считает «своими» только задания своей категории).
  Автопроверка ОГЭ: тип `word` — ответ словом целиком (задание 2), `|` в answer — равноправные
  варианты, каждый с порядком (задание 3: «1324|3124|…»), см. `AutoGrader::ALT/WORD`.

- Демо-ученик для показа курса покупателям — `users.is_demo`, `App\Service\Demo\DemoMode`,
  настройки и лёгкий набор контента — `config/demo.php`. Заводится `php artisan demo:create
  --password=…` (логин по умолчанию `demo@poltavskiy`), курсы — как обычному ученику.
  Лёгкий набор: в терминах, датах, личностях — только выбор новых карточек (`nextBatch`/
  `nearNextLevel`), неверные варианты и соответствия — из всей базы (иначе бессмыслица: Пётр I
  рядом с Лениным); в суждениях и заданиях — scope `Statement::active()`/`Task::forTrainer()`.
  Прогресс стирается при выходе и
  входе через форму (`Listeners\ResetDemoProgress`), уведомления не уходят
  (`SkipDemoNotifications`). Скрыт из CRM, очередей куратора, аналитики активности, баннера
  оплаты. Скрытая страница `/demo` (только из демо-аккаунта): «Наступило завтра», сброс. Новая
  таблица прогресса ученика — добавь её в `DemoMode::PROGRESS_TABLES` (и даты — в `DATED_COLUMNS`).

- Проверяющий ЮKassa — второй демо-ученик (`yookassa:reviewer`, логин — `config/yookassa.php`): оплата
  открыта ему и до включения. «Включена ли оплата» для вошедшего ученика — `OnlinePayments::enabledFor($user)`,
  не `enabled()`. Реквизиты и документы — `config/legal.php`, `views/legal`, `payments/partials/legal`.

- Чат трансляций (вместо iframe чата Kinescope) — страница урока, `live-chat/*`. Логика —
  `app/Service/LiveChat/`: чистые `ChatState` (когда открыт: за 15 мин до урока или пока идёт
  эфир; закрытие — по сигналу Kinescope +10 мин, страховка — 4 ч после урока), `FloodGuard`
  (медленный режим), `ReplayClock` (секунда сообщения в записи); `LiveChatService` — всё
  остальное. Обмен — опрос раз в 2 с «что изменилось после версии N»: `lesson_chats.version`
  растёт под блокировкой строки В ОДНОЙ транзакции с изменением сообщения (`change()`), иначе
  опрос пропустит изменение. Лента — `routes/api.php` без сессии (ключ `?k=`, подпись app.key),
  действия — `web.php` (`LiveChat\ChatController`). Ответы — в ветках (`chat_messages.thread_id`, раскрываются под сообщением, в ленту не
  попадают; у исходного сводка `tc`), реакции команды — отдельно (`tr`, не в счётчике `rx`); кто поставил — до 3 аватарок учеников в `ra`, все имена — `GET reactors?m=` (`reactionList`).
  Показанное сообщение обновляется на месте (`morph` в live-chat.js), иначе теряются клики. Фронт — `public/js/live-chat.js` +
  `public/css/live-chat.css` без сборки; режимы live / replay (рядом с записью, по времени
  видео через событие `kinescope-player` из `watch-tracker`) / console (пульт для OBS,
  `/live-chat/console`). Сигналы эфира — webhook Kinescope (`LiveSignals`, журнал
  `kinescope_webhook_events`, формат не проверен — имена событий в `config/live_chat.php`) или
  `php artisan live-chat:signal`. Реакции — `chat_reaction_types` (Noto в
  `public/img/chat-reactions/noto`, свои — админка «Реакции чата»; не удаляются, выключаются).
  Включается `LIVE_CHAT_ENABLED` (выключен — везде iframe Kinescope) и у каждого урока `lessons.live_chat` (`Lesson::usesLiveChat()`): новые уроки — наш чат, уроки до 28.11.2026 оставлены с Kinescope, галочка в форме урока. Песочница
  `/live-chat/sandbox` (`SandboxController` + `public/js/live-chat-sandbox.js`): тот же
  live-chat.js, сервер подменён в браузере (fetch на `/__sandbox/…`), боты по сценарию — в базу
  ничего не пишется; при изменении JSON ленты правь и её. Пульт эфира, эмоции, опросы, перерыв, тишина, онлайн, итоги —
  `LiveChatRoom` (+ `LiveChat\RoomController`), в ленте — `room`/`emo`/`poll`/`online`; пульт встроен в
  чат команды (страница урока, `/live-chat/console`). Опросы — «Пон / Не пон» (`chat_polls.options = null`), «1 или 2» и
  свои 2–4 варианта; голос — номер варианта `chat_poll_votes.option`, `choice` — только у «Пон / Не пон»: по нему (и только
  по нему) итоги урока и «не понял» в отчёте по ученику. Эмоции — с 3-го уровня акулы, эмодзи в имени — с
  4-го (`FishFoodService::levelFor`), числа и набор эмоций — `config/live_chat.php`. Гостевая ссылка
  `/live/<код>` (`LiveChat\GuestController`, код — `lesson_chats.guest_token`, кнопка в форме урока):
  гость НЕ пользователь — `chat_guests`, в чате id = `LiveChatService::GUEST_BASE` + id гостя.
  Корм за верный ответ — `LiveChatRewards` (+`reward_corm`, команда: меню сообщения или режим «Награждать» в
  пульте; одно сообщение — одна награда, `chat_rewards.message_id` уникален), в ленте — `fd`, уведомление ученику
  рисует браузер. Итоги урока в чат — `LiveChatSummary` (карточка `chat_messages.card`, личная строка `mine` считается
  при показе для каждого ученика).
  Корм за просмотр эфира — +1 за каждые `live_chat.watch_corm_minutes` минут, пока состояние чата open/break (у всех
  уроков с эфиром): `LessonWatchController::liveCorm`, счётчики `lesson_views.live_corm_seconds`/`live_corm`; уведомление —
  `window.lcCormGift` из live-chat.js (без нашего чата — плашка в watch-tracker).
  Активность в чате — в отчёте по ученику (`StudentReport::chatActivity`). Настройка сервера — `deploy/README.md`, раздел 11.
  Боты чата (`app/Service/LiveChat/Bots/`, пульт админа «🤖 Боты»: запуск, темп, стоп) — «Кибер Булат» в манере
  ушедшего ученика (описание стиля — `bulat_style/` в корне папки проекта). Бот — гость (`chat_guests.bot`, плашка
  «Бот»), состояние — `chat_bot_runs`. Отдельного процесса нет: ход бота делает опрос ленты (`ChatBots::tick` из
  `FeedController::feed`, захват хода условным UPDATE по `next_tick_at`). Действия — в очереди с задержкой «на набор»
  (`BotTick`). Что за сообщение — правила `ChatReader`; вопросы по теме — из баз терминов/личностей/дат (`TopicKnowledge`).
  Обращение к боту (имя, цитата его сообщения, ветка под ним) — через ИИ: `BotTick::answer` → задача
  `Jobs\LiveChat\BotAiReply` (очередь `default`, не в опросе ленты) → `BotBrain` (манера — `resources/ai/bots/<бот>.md`,
  настройки — `live_chat.bots.ai`); ИИ недоступен — ответ правилами по смыслу (`ChatReader::intent`). Задача память
  бота не пишет — свои сообщения бот ищет в базе (`BotTick::isToBot`).
  Ребята учат бота (`BotMemory`, `chat_bot_learnings`): ИИ в ответе добавляет служебные строки ЗАПОМНИТЬ/ЗАМЕНА/ЗАБЫТЬ,
  правило работает сразу (замены слов — во всех репликах, и правил тоже), слабое и давнее забывается
  (`live_chat.bots.learning`), админ удаляет в пульте «🤖 Боты» → «🎓 Чему научили ребята».
  В опросах боты не голосуют (решение автора: сбивает «пон / не пон»), из героев/итогов/статистики исключены
  (`ChatBots::ids`). Личность — класс `ChatBotPersona` + строка в `config/live_chat.php` (`bots.personas`, темпы — `bots.tempos`).
  «Тикток» (`app/Service/LiveChat/Clips/`, числа — `live_chat.clips`): ученик выбирает категорию (скрепка), ролик выпадает
  случайный (`ChatClips::pick`, без повторов на уроке; категория — строка `chat_clips.category`), остальные
  скидываются по 1 корму; набрали — ролик минуту идёт у всех слоем поверх видео. `ChatClips` — сбор, показ, возврат
  (корм списывается сразу, вернуть — один раз, `chat_clip_pledges.refunded_at`); сроки двигает `tick()` в опросе ленты и
  `live-chat:settle-clips`. Время браузеру — «осталось / идёт N-я секунда», не часами. Карточка — `chat_messages.card`
  `{type: clip}`, содержимое — из `chat_clip_rounds` при показе. Фронт — `public/js/live-chat-clips.js` (подключать до
  live-chat.js). Ролики — админка «Тиктоки чата»: загрузка кусками, сжатие ffmpeg в очереди (`CompressClip`),
  пропорции кадра — как у исходника (`chat_clips.ratio`, в браузере — `r`).
  Показанный ролик не удаляется — он нужен записи урока. Ученик перетаскивает ролик; место помнит браузер (`lc-clip-pos`) —
  отдельно для страницы, полного экрана, телефона вертикально и боком, долей свободного места.
  Размер — двумя пальцами или мышью за уголок (`.lc-clipbox-rs`), множитель `--s` в CSS, помнится в `lc-clip-size` по тем же видам;
  больше свободного места не растёт.
  Стикеры — набор `live_chat.stickers` (код → подпись), картинки `public/img/stickers/<код>.webp` (собирает `стикеры/рисованный пак/собрать.py`
  вне репозитория). Сообщение — `card` `{type: sticker, code}`, в `body` — подпись для цитат; коды не переименовывать.

- Отчёт по ученику — `/admin/users/{id}` (`Admin\User\ShowController` → `Service\StudentReport`,
  только читает). Данные для него собираются в других местах: просмотр уроков —
  `lesson_views` (скрипт плеера Kinescope `student/lessons/partials/watch-tracker.blade.php` →
  `Student\LessonWatchController`), активность по дням — `user_activity_days`
  (middleware `TrackStudentActivity`: минута считается, если был запрос, отметка плеера или
  `partials/activity-ping` — вкладка на экране и ученик что-то делает; `session.heartbeat` не в счёт;
  до 18.12.2026 — завышающие `active_slots`), открытие урока и «плеер без учёта» — `lesson_views.kind`
  `page`/`untracked`, время/неверные проверки/подсказки по заданию —
  `submissions.task_meta` (`Student\SubmissionController`), момент сдачи —
  `submissions.submitted_at`, кто проверял — `reviewed_by`/`reviewed_at` в `per_task_results`,
  тема задания — `tasks.topic_id`, цель ученика — `course_user.target_score`/`entry_score`,
  журнал голосовых — `student_feedback`. Всё это копится только с момента выкладки — для
  более старых работ и уроков отчёт показывает «нет данных», а не ноль. Вход админа под
  учеником (`impersonator_id` в сессии) в эту аналитику не пишется.

- Страница родителя — `/p/<токен>` без входа (`Parent\ParentPageController` → `Service\ParentReport`
  поверх `StudentReport`: дни на платформе без минут, домашки/пробники, уроки, доступ до какого числа,
  последняя оплата). Токен — `users.parent_token` (48 символов), выдаёт/меняет/отключает админ на
  странице ученика (`Admin\User\ParentLinkController`); новая ссылка отключает старую. Демо-ученику — 404.
- Онлайн-оплата ЮKassa — `app/Service/Payments/`: `YooKassaClient` (API v3 без SDK, Basic shopId:ключ,
  Idempotence-Key; повтор после 500 — с тем же ключом), `OnlinePayments` (предложения `offers()`, `start()`,
  `refresh()`, `handleNotification()`, `apply()`), `Tariffs`. Цена ученика — `student_tariffs` (вводит
  админ; курсы тарифа — `course_user.tariff_id`, несколько курсов — пакет: сумма пишется на первый курс,
  остальные `recordPayment` за 0 ₽, как пакет в CRM); курс без тарифа — `priceForEnrollment()`. Сумма
  считается только на сервере, из формы приходит ключ предложения (`t<id>`/`c<id>`). Статус — всегда
  запросом в API (webhook `/api/yookassa/webhook` — только «проверь платёж», плюс фильтр IP), продление —
  один раз (`online_payments.applied_at` под `lockForUpdate`), страховка — `payments:sync-pending`
  каждые 5 мин. Платят ученик (`/student/pay`, маршруты `student.pay.*`, вне `billing.current`) и родитель (`/p/<токен>/pay/...`);
  блок «Оплата и доступ» у обоих один — `payments/partials/billing` (доступ и история — `Payments\AccessSummary`),
  возврат — `/pay/return/<uuid>` без входа. Самозанятый: ЮKassa чеки в «Мой налог» не делает —
  объект `receipt` не шлём (`yookassa.receipt.enabled`), оплата уходит в тему «💳 Оплаты», чек
  отмечают в `/admin/payments/online`. Включение — `YOOKASSA_ENABLED`, настройка — `deploy/README.md`,
  раздел 13. Автоплатежей нет (решение 22.12.2026: сначала разовые оплаты). Тесты —
  `tests/Feature/Payments/OnlinePaymentsTest.php`.

- Способ оплаты выбирают на сайте (`yookassa.methods`, первый — СБП, главная кнопка): `payment_method_data`
  ведёт сразу на его страницу; отклонённый способ — на общую. Чем заплатили — `online_payments.payment_method`.
- Ссылка на оплату — `/pay/<токен>` без входа (`Payments\PayLink`, `users.pay_token`): имя, срок, сумма, без
  отчёта об учёбе. Постоянная; токен заводится сам, админ копирует её на странице и в форме ученика.
- Цена ученика закрепляется на весь год, поднимается только руками (решение 26.12.2026) —
  `Service\Payments\StudentPricing`: при выдаче курса (форма ученика, поле «Цена за месяц») или первой
  записанной оплатой. Обычная цена: один курс — `price_cents`, два — пакет `legal.prices[2]`. Свою (старую)
  цену при смене курсов не угадываем — ученик попадает в «Активные ученики без цены» (только статус CRM «Активный ученик»; блок «Родителям и оплата»,
  `/admin/payments/online`). У цены есть период (`student_tariffs.interval_days`):
  30 — месяц, 14 — «2 недели», то есть ровно половина календарного месяца (`BillingService::nextHalfMonth()`,
  5-е и 20-е); переводит только админ. Онлайн продлевает на период цены, а не на период из `course_user`;
  расхождения — `StudentPricing::wrongPeriod()`. Цены админ ведёт и при выключенной онлайн-оплате. Тесты — `StudentPricingTest`.

- Telegram-бот воронки пробного урока (@poltavskiy_ege_bot) — `app/Service/Telegram/`:
  `FunnelBot` (путь пользователя — в его шапке, полностью — «TG инструкция.md» в корне
  папки проекта), `AdminTopics` (админ-группа с темами: одна тема на человека, ответ
  админа в теме уходит человеку от бота как есть, без подписи). Webhook —
  `routes/api.php` (не web: иначе строка в `sessions` на каждый апдейт), разбор и
  отправки — в очереди `telegram` (`App\Jobs\Telegram\*`, по одной отправке на задачу).
  Таймеры не удаляются из очереди: отложенный шаг сам проверяет состояние контакта
  (`TelegramContact::automationAllowed()`); суточное напоминание — поле
  `reminder_due_at` + `telegram:send-reminders` раз в минуту, а не delayed job (сутки в
  `jobs` `queue:monitor-health` счёл бы зависанием). Bot API не отдаёт историю — вся
  переписка только в `telegram_messages`. Персональная ссылка `/go/{token}/{урок}` даёт
  «открыл урок» в аналитике `/admin/telegram`; тексты автосообщений — там же
  (`telegram_texts` поверх дефолтов `config/telegram_funnel.php`). Настройка сервера —
  `deploy/README.md`, раздел 8. Тема человека заводится только когда он написал сам (или
  запустил бота из заявки) — создание темы всегда даёт уведомление; до этого — строка без
  звука в служебной теме «📥 Старты» (`telegram_service_topics`). Пересылка сообщения
  человека в тему отмечается `telegram_messages.forwarded_at`; неотмеченное через 15 мин
  досылает `telegram:resend-unforwarded` (алерт — в «⚠️ Сбои»). Блокировки тем — в БД, не
  `Cache::lock`: файловый кэш ломается от папок root (23.10.2026), итог дня —
  `telegram:digest` в 21:00. Форма «Записаться» на пробных уроках (`partials/lead-modal` →
  `SiteLeadController` → `site_leads` → тема «📝 Заявки с сайта»): логин или телефон
  (`LeadContact`); со страницы «Спасибо» — `?start=lead_<token>`, чтобы с человеком можно
  было говорить через бота (бот не пишет первым). `/rep` — перенесённый лендинг: свои формы → `RepLeadController` → `inbound_leads` (site `rep`), `lead-modal` туда не подключать.
- Ботов несколько — `TelegramBots` (`lesson` — воронка выше, `diag` — диагностика,
  ТЗ — `docs/diagnostic/`). Контакт — человек в конкретном боте (`telegram_contacts.bot`,
  уникальность `(telegram_user_id, bot)`): любой поиск контакта — через `forBot()`.
  Webhook — `/api/telegram/webhook/{bot}` (бот воронки — без ключа), токен и секрет —
  `services.telegram_<бот>`, сценарий — `BotScenario` (`FunnelBot` — сценарий `lesson`).
  Админ-группа общая, апдейты из неё видят все боты: тему чужого бота пропускать, на
  команды в группе (`/chatid`, `/emoji`) и служебные темы — только `lesson`.
- Рассылки — тема «📣 Рассылка» (заводится `/broadcast` в группе), `Telegram\Broadcast\`:
  `BroadcastDesk` (карточка черновика, кнопки `bc:*`, ответы на карточку — исключить/вернуть/
  время; `/norassylka @ник id …`/`/rassylka …` в любом месте группы, без ников — в теме
  человека про него), `BroadcastAudience` (кому: один
  получатель на человека — бот, которым пользовался последним; исключения —
  `telegram_contacts.broadcast_opt_out_at` на человека и `excluded_user_ids` рассылки),
  `BroadcastSender` (порции `SendBroadcast`, захват получателя pending→sending против
  дублей, `copyMessages` ботом контакта). Рассылка не считается ответом админа —
  автоматика воронки идёт дальше, только близкие `*_due_at` сдвигаются на 2 ч. Копий в
  темы людей нет (лимит группы ~20 сообщений/мин) — история в `telegram_messages`
  (`kind = broadcast`). Ответ в течение 3 дней — `replied_at` получателя и 📣 в названии
  темы. План и сторож зависших — `telegram:broadcasts` раз в минуту. Админка —
  `/admin/telegram/broadcasts`.
- Авито → та же админ-группа, своя тема на каждый чат (`avito_chats.topic_id`,
  `Service\Avito\AvitoTopics`; новые чаты — строкой в служебной «🛒 Авито»): webhook
  мессенджера `/api/avito/webhook/{secret}` (`Avito\WebhookController`, подписи у Авито
  нет — секрет в адресе) → `avito_messages` (уникальный `message_id` против повторов;
  `direction = out` — наш ответ, данный в самом Авито, задача на него — с задержкой) →
  `Jobs\Avito\SendAvitoMessage`. Аккаунтов несколько — `avito_accounts` (`AvitoAccount`,
  админка `/admin/telegram/avito`, секрет — cast `encrypted`), аккаунт сообщения — по
  `user_id` (`AvitoAccount::forUser`). Клиент API — `Service\Avito\AvitoApi` на аккаунт
  (client_credentials, токен в кэше). Ответ — сообщение админа в теме чата
  (`FunnelBot::relayAvitoChat()`; старые уведомления в ленте — реплаем, `relayAvitoReply()`)
  → `Jobs\Avito\ReplyToAvito` (одна попытка — против дублей клиенту; итог — 👍 или ошибка
  в теме; ушедшее пишется с `from_bot`, его эхо от webhook-а не показывается). Проверка
  аккаунтов — `avito:check` в 10:00 (сбои — в «⚠️ Сбои»), ручная подписка —
  `avito:webhook`, настройка — `deploy/README.md`, раздел 10.
- Диагностика по обществознанию — Mini App бота `diag`: страница `/diag`
  (`diagnostic/app.blade.php` + `public/js/diagnostic.js`, без сборки), API —
  `Diagnostic\DiagnosticController`. Чистая логика без БД — `app/Service/Diagnostic/`
  (`BlockRun` — адаптивный путь блока, `AnswerChecker` — проверка по механике,
  `ScoreModel` — прогноз, `QuestionBank`), прохождение — `DiagnosticRunner`
  (`diagnostic_attempts`/`diagnostic_answers`). Банк вопросов — JSON
  `docs/diagnostic/questions.json` (начальный тест для новичков — свой банк
  `questions_beginner.json` и свои правила, ТЗ 5.8; уровень — `diagnostic_attempts.track`),
  правит автор, после правки —
  `php artisan diagnostic:validate`. Числа модели прогноза — заглушки в
  `config/diagnostic.php`. Кто проходит — подпись `initData` токеном бота `diag`
  (`Telegram\WebAppInitData`); без Telegram — только `DIAG_ALLOW_ANONYMOUS` (локально).
  Бот — `Telegram\DiagBot` (путь — в его шапке): контроллер теста сообщает ему
  события (`opened`/`answered`/`finished`/`improved`), отправка — `ContactMessenger`.
  Тексты — `config/telegram_diag.php`, ключи `diag_*` в той же `telegram_texts`
  (`FunnelTexts::definitions()`). Аналитика — `/admin/telegram/diagnostic`
  (`DiagnosticStats`), настройка сервера — `deploy/README.md`, раздел 9. Ошибки у
  ученика (JS, файлы, ответы API) страница шлёт в `/diag/api/log` →
  `storage/logs/diag-client-*.log` (новая — строкой в «🧪 Диагностики»). Метка рекламы —
  `?start=<метка>` или прямая ссылка на Mini App `?startapp=<метка>` (`start_param`). После правок `public/js/diagnostic.js` —
  `node tests/e2e/diagnostic-correct.mjs` (локальный сервер, см. шапку файла): проходит тест
  через интерфейс правильными ответами и ловит расхождения страницы и сервера.

**Auth** — не стандартный Breeze-флоу целиком: вход по телефону (OTP, `PhoneAuthController`,
`Service/Sms/*`) и по email-коду/подписанной ссылке (`EmailAuthController`, `EmailOtpService`),
классическая `/register` отключена (`Auth::routes(['register' => false])`) в пользу
`/auth/email`. `OtpService`/`EmailOtpService` — отдельные сервисы, не путать.

## Схема данных (ER)

Диаграмма охватывает учебное ядро и биллинг — контентный блог (`Post`/`Shpargalka`/`Exercise`/
`Tag`/`PostTag`) не показан, это отдельный, слабо связанный с остальным домен (только
`Category` у них общая с заданиями). Мermaid не умеет показывать составные логические ключи —
связь `Task`/`HomeworkTask` → `TaskCriteria` реально идёт через пару `(category_id, number)`,
а не через FK, это отмечено в аннотации.

```mermaid
erDiagram
    User ||--o{ CourseUser : "зачислен (pivot)"
    Course ||--o{ CourseUser : ""
    CourseUser ||--o{ Payment : "платежи"
    CourseUser }o--o| PromoCode : "discount-промокод (скидка на подписку)"

    Category ||--o{ Course : ""
    Category ||--o{ Task : ""
    Category ||--o{ TaskCriteria : "ключ (category_id, number)"

    Course ||--o{ CourseSession : "даты/расписание"
    CourseSession ||--o| Lesson : "занятие"
    Lesson ||--o| Homework : "домашка к уроку"

    Homework ||--o{ HomeworkTask : ""
    HomeworkTask }o--o| Task : "опционально: задание из банка"
    Task ||..o| TaskCriteria : "критерии/баллы (category_id, number)"

    Homework ||--o{ Submission : "попытки сдачи"
    User ||--o{ Submission : ""
    User ||--o{ TaskAttempt : "самостоятельное решение"
    Task ||--o{ TaskAttempt : ""

    PromoCode ||--o{ PromoRedemption : "access-промокод (доступ к курсу)"
    User ||--o{ PromoRedemption : ""

    User {
        int role "1=admin 2=student 3=mentor"
        int fish_corm_balance
    }
    CourseUser {
        string status
        int billing_interval_days
        datetime next_payment_due_at
        datetime promised_payment_expires_at
        bool autopay_enabled
    }
    Task {
        int category_id
        string number "номер задания в экзамене"
        string criteria_override "редкое исключение, только критерии"
    }
    TaskCriteria {
        int category_id
        string number
        int max_score
    }
    Submission {
        string status
        json per_task_results
        int locked_by "pessimistic lock ментора"
    }
```

Ключевые не-очевидные из диаграммы моменты:
- `HomeworkTask` может существовать без `Task` (inline-задание, содержание в своих колонках)
  или с `task_id` (тогда содержание/баллы проксируются из банка — `HomeworkTask::getAttribute()`
  переопределён именно ради этого).
- Балл и критерии не хранятся ни на `Task`, ни на `HomeworkTask` — источник истины всегда
  `TaskCriteria` по паре `(category_id, number)`.
- `CourseUser` — не просто pivot зачисления, а полноценная billing-запись (см. `BillingService`).
- `PromoCode.kind = 'access'` даёт разовый доступ к курсу и учитывается через `PromoRedemption`;
  `kind = 'discount'` не создаёт `PromoRedemption` — вместо этого просто пишется
  `course_user.promo_code_id` (см. `BillingService::applyPromoCode()`).

## Глоссарий

Термины из продукта/кода, которые не всегда очевидны по названиям классов:

- **Пробник** — тренировочный экзамен с фиксированным таймером: время экзамена курса (ЕГЭ 3ч30м,
  ОГЭ 3ч — `Homework::mockTimeLimitMinutes()`), `Homework.mock_number` отличает его от обычной домашки.
- **Визард (домашки)** — пошаговый флоу сдачи: один вопрос на страницу
  (`student/submissions/{submission}/questions/{position}`), см.
  `Student\SubmissionController::question/check/save/finish`.
- **Повторная попытка** — статус домашки у ученика считается по последней *сданной* попытке;
  начатая повторная (`in_progress`) её не перекрывает и может быть отменена
  (`SubmissionController::cancel()`, корм за неё забирается). Пустая истёкшая попытка
  пробника удаляется, а не засчитывается. «Перерешать ошибки» — `Service\Homework\MistakesRetry`:
  верные задания переносятся в новую попытку с флагом `per_task_results[..]['carried']`.
  Куратору старая попытка не показывается, если есть более новая сданная
  (`Submission::withoutSuperseded()`).
- **Банк заданий** — переиспользуемые задания (`Task`), не привязанные к конкретной домашке;
  редактируются в `admin/tasks`, могут решаться самостоятельно в ЛК студента (`student/tasks`)
  или показываться публично (`is_public`, `/exercises`).
- **Куратор** — роль ментора (`User::ROLE_MENTOR`), проверяет письменные части домашек
  (`mentor/review/*`, `mentor/submissions/*`).
- **Ручные типы заданий** — `HomeworkTask::MANUAL_TYPES` (`written`, `image_written`,
  `image_manual`) — не проверяются автоматически, идут на ревью ментору/ИИ.
- **Черновик ИИ-проверки** — оценка от `OpenAIService::draftScore()`, которую видит ментор
  перед подтверждением; не финальный результат, ментор может изменить.
- **Обещанный платёж (promise)** — временная 5-дневная отсрочка доступа при просрочке оплаты
  курса, не настоящий платёж (`BillingService::grantPromisedPayment()`, `Payment.is_promise`).
- **Автоплатёж (autopay)** — сейчас чисто косметический флаг (переключает уведомления),
  реального списания нет: онлайн-оплата ЮKassa пока только разовая.
- **Корм / рыба-маскот** — игровая валюта геймификации (`fish_corm_balance`), зарабатывается за
  верные ответы/достижения в визарде, тратится на кормление маскота на дашборде
  (`FishFoodService`, `config/fish.php`); подробности стадий — в памяти/roadmap геймификации,
  не в коде.
- **Шпаргалка** — отдельный от курсов тип публичного контента (конспект/памятка),
  модель `Shpargalka`, роут-префикс `/materials`.
- **План (ЕГЭ по обществознанию)** — обычный `Post` с тегом «Планы» (`Post::PLAN_TAG`,
  скоупы `plans()`/`articles()`). Живёт на `/plans/{path}` (со старого `/posts/{path}` —
  301), в ленту `/posts` не попадает. Список `/plans` группируется по `posts.topic_id` →
  `Topic` → `Section` (те же разделы/темы, что у упражнений), см. `Service\PlanCatalog`.
  Категория «Планы по обществознанию» больше признаком плана не считается.
- **Промокод access vs discount** — `access` даёт прямой доступ к курсу (создаёт
  `PromoRedemption`), `discount` только снижает цену регулярной оплаты уже зачисленного
  студента (пишется в `course_user.promo_code_id`, без `PromoRedemption`).

## Известные ловушки (см. `SECURITY_AUDIT.md` в корне репозитория для полного списка)

Если трогаешь что-то из этого — не считай текущее поведение образцом для копирования:

- **`Blade::render()` на пользовательском контенте** (`course/show`,
  `shpargalka/show`, `exercise/show`) — поля `content`/`text_spoiler`/`comment` компилируются
  как живой Blade-шаблон, а не просто выводятся с экранированием. Это RCE-вектор, если
  когда-либо скомпрометирован админ-аккаунт или контент попадёт туда не только от админов.
  Не копируй этот паттерн для новых полей контента. Посты (`post/show`) уже переведены на
  `App\Support\PostContent\ContentRenderer` — белый список `<x-…>`-компонентов, свой разбор
  атрибутов, картинки передаются явно и ищутся по имени файла (`<x-img src="kalka-1" …>`,
  старый `img="0"` — порядковый номер — пока поддерживается). Переводить остальные страницы
  — тем же рендерером.
- **(Исправлено, было в `SECURITY_AUDIT.md`) `Student\SubmissionController::create()`
  вызывает `authorize('view', $homework)`** против `HomeworkPolicy` — проверено тестами
  (`tests/Feature/Student/HomeworkSubmissionFlowTest.php`). Метода `store()` в контроллере
  нет вовсе. Если добавляешь новый способ открыть сдачу домашки — просто не забудь такой же
  вызов там, а не полагайся на billing-middleware в одиночку.
- **`Mentor\SubmissionReviewController::resolveTaskMaxScore()` игнорировал реальный
  max_score задания** (было `is_array($tasks) ? $tasks : []` — `$submission->homework->tasks`
  это Eloquent-коллекция, не `array`, проверка всегда была `false`, метод всегда возвращал
  `null`) — из-за этого `saveTask()` не клампил оценку куратора к максимуму задания, и
  `FishFoodService::syncTaskCorm()` в `awardManualTaskCorm()` начислял корм по этой
  нескламленной оценке (итоговый `total_score` при этом клампился отдельно и правильно в
  `recalculateScores()`, так что баг был не виден в UI). Исправлено — заменено на
  `collect($tasks)`, тест `mentor_cannot_award_more_than_the_task_max_score` в том же файле
  ловит регресс.
- Семь моделей объявлены с `$guarded = false` (`Course`, `Category`, `Exercise`, `PostTag`,
  `Section`, `Shpargalka`, `Topic`) — сейчас безопасно, потому что контроллеры используют
  `validated()`, но `Model::create($request->all())` на любой из них будет mass-assignment
  дырой без предупреждения.
- `admin/tasks/*` защищены нормальным middleware `admin` — но соседние `Mentor/
  SubmissionReviewController` и `ReviewAiController` проверяют роль вручную
  (`assertMentorOrAdmin()`) вместо `SubmissionPolicy`/`locked_by`, в отличие от
  `Mentor/SubmissionController`, где lock проверяется правильно.
- `routes/web.php` — не редактируй бездумно порядок в группе `mentor/review`: там
  специфичные пути (`/task/{taskId}/regen`, `/skip`, `/unskip`) намеренно объявлены раньше
  общего `/task/{taskId}` — иначе роутер перехватит их как значение `{taskId}`. Тот же приём
  в `admin/tasks` (`/import`, `/preview`, `/lookup/{task}` до `/{task}`).
- `/dev/ip-https` — незащищённый debug-роут без auth, отключает проверку TLS-сертификата.
  Похоже на забытый dev-код, а не на нужную функциональность.
- **БД переводится с MyISAM на InnoDB (проверяй, реально ли это уже
  применено на текущей среде — миграция могла быть ещё не накачена).**
  MyISAM не поддерживает ни транзакции (`DB::transaction()` не откатывает
  ничего при исключении), ни row-level locking (`lockForUpdate()` — no-op,
  ничего не блокирует). Именно из-за этого "исправленная" гонка за
  `max_uses` в промокодах изначально не была исправлена по-настоящему — код
  выглядел защищённым, но защита ничего не блокировала на уровне БД. Из-за
  того же класса бага ученики жаловались на зависания и потерю ответов в
  визарде домашки (`submissions` была MyISAM — таблица блокировалась
  целиком на каждую запись, плюс `persistAnswerAndAdvance()` вообще не
  полагался ни на какую БД-блокировку — см. `Cache::lock` там же).
  Миграции по порядку: `2026_08_03_190000` — `promo_codes`/
  `promo_redemptions`/`course_user`; `2026_08_13_000001` — `sessions`;
  `2026_09_24_000001` — `submissions`/`users` (под жалобу на визард);
  `2026_09_24_000002` — все остальные таблицы разом (динамически, через
  `information_schema.TABLES`, без хардкода списка). Если все четыре
  миграции реально прогнаны на среде, с которой работаешь, — вся БД на
  InnoDB, и `DB::transaction()`/`lockForUpdate()` работают как ожидается.
  Если сомневаешься, накачены ли они, — проверь `information_schema.TABLES`
  (`ENGINE`) для конкретной таблицы, не полагайся на этот файл вслепую.

## Соглашения в коде

- **Неготовые разделы** — выключатели `config/features.php` (`FEATURE_MAPS`, `FEATURE_LIBRARY`; страница родителя включена с 26.12.2026;
  онлайн-оплата — `YOOKASSA_ENABLED`), проверка `App\Support\Feature::on()`, маршруты — middleware `feature:<имя>` (404),
  станция в зале — ключ `'feature'` в `config/trainers.php`. В тестах разделы включены (`phpunit.xml`), выключенные —
  `tests/Feature/FeatureFlagsTest.php`.

- **Тёмная тема** (кабинеты; включение — `THEME_ROLLOUT` = off/admins/all, `config/theme.php`):
  класс `theme-dark` на `<html>` ставит `partials/theme-head` до отрисовки (Авто — по часам
  устройства, выбор — `users.theme`, переключатель `partials/theme-switch`). Цвета — через
  переменные: шкалы Tailwind переопределены в `tailwind.config.js` (тёмные значения
  вычисляются там же), серые и поверхности — блок «Тёмная тема» в `app.css`. В кабинете
  **не** `bg-white`, а `bg-surface`; в своих `<style>` — не голый hex: прогони
  `python tools/theme/tokenize_colors.py <файл>` (пишет `rgb(var(--d-…, исходный))` —
  днём цвет прежний), нераспознанное доведи руками. Новую цветовую шкалу в кабинете —
  в `THEMED_TW`. Проверка — скриншот экрана в обеих темах.

- Контроллеры admin-CRUD разбиты по одному классу на действие (`IndexController`,
  `CreateController`, `StoreController`, `ShowController`, `EditController`,
  `UpdateController`, `DestroyController`/`DeleteController`) в подпапке по сущности —
  не single-resource-controller. Следуй этому паттерну для новых admin-сущностей.
- Комментарии в коде объясняют *почему* (история бага, неочевидный инвариант), а не *что* —
  читай их перед правкой соседнего кода, там часто зафиксирована причина, по которой что-то
  сделано не самым очевидным способом.
- Плановые задачи — `App\Console\Kernel::schedule()` (просрочка зачислений, биллинг-
  напоминания, уведомления об уроках/домашках). Новые периодические джобы регистрируются там же.
