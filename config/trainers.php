<?php

// Тренажёры платформы.
//
// 'list' — тренажёры, которые показываются в блоке с рыбой на дашборде
// (кнопка «Тренажёры» и реплика рыбы). Каждый — класс, реализующий
// App\Service\Trainers\Trainer. Новый тренажёр добавляется сюда.
//
// 'halls' — страница «Качалка» (student.trainers.index, собирает
// App\Service\Trainers\TrainerGym). Зал — вкладка, в нём «станции»
// (снаряды). Станция — либо настоящий тренажёр ('trainer' => класс из
// 'list'), либо снаряд «в разработке» (без 'trainer', с 'about').
//
// Станции стоят на полу зала рядами в порядке этого списка (до 13.12.2026
// — по координатам x/y, но на фоне перестало хватать места). Фон зала — из
// двух картинок (фоны 13.12.2026, исходники — папка «фоны залов» в корне):
//   wall       — полоса стены по всей ширине (внизу — плинтус и кромка пола);
//   wall_line  — где на этой полосе начинается пол, доля её высоты: ниже
//                этой линии встаёт первый ряд, на стену станции не залезают;
//   floor      — пол, продолжение полосы стены вниз (стык совпадает);
//   floor_color — цвет пола ниже картинки, если рядов станет много.
//
// Картинки — пути от public/. Пока null — на месте снаряда крупный emoji.
//   image      — снаряд с героем на прозрачном фоне (PNG/WebP), квадрат,
//                лежат в img/trainers/stations/.
//   emoji      — значок перед названием станции.
//   size       — размер снаряда: 1 = 120px на ПК (табличка не растёт);
//   msize      — то же на телефоне, 1 = 76px. Размеры прежней сцены:
//                крупные 1.4 / 1.15, обычные 1.2 / 1.0, скакалка 0.85 / 0.72.
//   tagline    — шуточное название снаряда (сейчас на странице не выводится).

return [
    'list' => [
        App\Service\Trainers\TermsTrainerCard::class,
        App\Service\Trainers\DatesTrainerCard::class,
        App\Service\Trainers\PersonsTrainerCard::class,
        App\Service\Trainers\CultureTrainerCard::class,
        App\Service\Trainers\MapsTrainerCard::class,
        App\Service\Trainers\StatementsTrainerCard::class,
        App\Service\Trainers\HistoryStatementsTrainerCard::class,
        App\Service\Trainers\OgeStatementsTrainerCard::class,
        App\Service\Trainers\TasksTrainerCard::class,
        App\Service\Trainers\HistoryTasksTrainerCard::class,
        App\Service\Trainers\OgeTasksTrainerCard::class,
    ],

    // Показывать ли снаряды «в разработке» (станции без 'trainer'). Пока
    // false — в залах только готовые тренажёры; остальные уже прописаны
    // ниже и появятся, когда снаряд откроется или флаг станет true.
    'show_soon' => false,

    'halls' => [
        'history' => [
            // Экзамен зала: ученик видит только залы своих экзаменов (у ОГЭ
            // тренажёры свои, решение автора 02.12.2026). Без ключа — ege.
            'exam' => 'ege',
            'title' => 'Зал историков',
            'tab' => 'Историки',
            'short' => 'История',
            'accent' => '#C2410C',
            'wall' => 'img/trainers/halls/history_wall.webp',
            'wall_line' => 0.92,
            'floor' => 'img/trainers/halls/history_floor.webp',
            'floor_color' => '#886742',
            'locked_note' => 'Откроется вместе с курсом истории.',
            'stations' => [
                [
                    'trainer' => App\Service\Trainers\DatesTrainerCard::class,
                    'emoji' => '⏳',
                    'tagline' => 'Беговая дорожка времени',
                    'image' => 'img/trainers/stations/dates.webp',
                    'size' => 1.4, 'msize' => 1.15,
                ],
                [
                    // Станция открыта 08.11.2026 (docs/personalities/Тренажёр личностей — механика.md).
                    'trainer' => App\Service\Trainers\PersonsTrainerCard::class,
                    'emoji' => '🎖️',
                    'tagline' => 'Скамья полководцев',
                    'about' => 'Узнаём деятелей по делам и эпохе, как в задании ЕГЭ на соответствие.',
                    // Адмирал Клешня на скамье (из img/characters/admiral_kleshnya_bench_press.png).
                    'image' => 'img/trainers/stations/persons.webp',
                    'size' => 1.4, 'msize' => 1.15,
                ],
                [
                    // Станция открыта 11.12.2026 (docs/maps/Тренажёр карт — механика.md).
                    // Своей картинки (Штурман со штангой-глобусом) пока нет.
                    'trainer' => App\Service\Trainers\MapsTrainerCard::class,
                    // Пока FEATURE_MAPS выключен — станции нет (config/features.php).
                    'feature' => 'maps',
                    'emoji' => '🗺️',
                    'tagline' => 'Штанга-глобус',
                    'about' => 'Находим события и сражения на карте.',
                    'image' => null,
                    'size' => 1.2, 'msize' => 1.0,
                ],
                [
                    // Станция открыта 08.12.2026: те же «Верные суждения», что у
                    // обществоведов (решение автора), суждения — из заданий на
                    // соответствие. Своей картинки пока нет — скакалка из зала
                    // обществоведов.
                    'trainer' => App\Service\Trainers\HistoryStatementsTrainerCard::class,
                    'emoji' => '🃏',
                    'tagline' => 'Скакалка «верно — неверно»',
                    'about' => 'Решаем, верно суждение или нет, и сразу видим, почему.',
                    'image' => 'img/trainers/stations/statements.webp',
                    'size' => 0.85, 'msize' => 0.72,
                ],
                [
                    // Станция открыта 09.12.2026 (docs/culture/Тренажёр культуры — механика.md).
                    // Муза-медуза на турнике-колоннаде (из img/characters/muse_pullup.png).
                    'trainer' => App\Service\Trainers\CultureTrainerCard::class,
                    'emoji' => '🏛️',
                    'tagline' => 'Турник-колоннада',
                    'about' => 'Памятники культуры, их авторы и стили.',
                    'image' => 'img/trainers/stations/culture.webp',
                    'size' => 1.2, 'msize' => 1.0,
                ],
                [
                    // Станция открыта 18.12.2026: та же механика, что у
                    // обществоведов (docs/bank/Задания — механика.md). Своего
                    // героя пока нет — Кеша с грушей оттуда же.
                    'trainer' => App\Service\Trainers\HistoryTasksTrainerCard::class,
                    'emoji' => '🥊',
                    'tagline' => 'Боксёрская груша',
                    'about' => 'Решаем задания ЕГЭ по истории из банка и разбираем накопившиеся ошибки.',
                    'image' => 'img/trainers/stations/tasks.webp',
                    'size' => 1.2, 'msize' => 1.0,
                ],
            ],
        ],

        'social' => [
            'exam' => 'ege',
            'title' => 'Зал обществоведов',
            'tab' => 'Обществоведы',
            'short' => 'Общество',
            'accent' => '#0369A1',
            'wall' => 'img/trainers/halls/social_wall.webp',
            'wall_line' => 0.92,
            'floor' => 'img/trainers/halls/social_floor.webp',
            'floor_color' => '#C1A26B',
            'locked_note' => 'Откроется вместе с курсом обществознания.',
            'stations' => [
                [
                    'title' => 'Конституция',
                    'emoji' => '📜',
                    'tagline' => 'Пресс-скамья права',
                    'about' => 'Статьи, права и полномочия органов власти.',
                    'image' => null,
                    'size' => 1.2, 'msize' => 1.0,
                ],
                [
                    'trainer' => App\Service\Trainers\TermsTrainerCard::class,
                    'emoji' => '📚',
                    'tagline' => 'Гантели понятий',
                    'image' => 'img/trainers/stations/terms.webp',
                    'size' => 1.4, 'msize' => 1.15,
                ],
                [
                    'trainer' => App\Service\Trainers\StatementsTrainerCard::class,
                    'emoji' => '🃏',
                    'tagline' => 'Скакалка «верно — неверно»',
                    'about' => 'Решаем, верно суждение или нет, и сразу видим, почему.',
                    'image' => 'img/trainers/stations/statements.webp',
                    'size' => 0.85, 'msize' => 0.72,
                ],
                [
                    'title' => 'Графики',
                    'emoji' => '📈',
                    'tagline' => 'Эллипс спроса',
                    'about' => 'Сдвиги спроса и предложения на графике.',
                    'image' => null,
                    'size' => 1.2, 'msize' => 1.0,
                ],
                [
                    'title' => 'Планы',
                    'emoji' => '📝',
                    'tagline' => 'Гребля по пунктам',
                    'about' => 'Собираем развёрнутый план по теме.',
                    'image' => null,
                    'size' => 1.2, 'msize' => 1.0,
                ],
                [
                    // Станция открыта 07.11.2026 (docs/bank/Задания — механика.md).
                    'trainer' => App\Service\Trainers\TasksTrainerCard::class,
                    'emoji' => '🥊',
                    'tagline' => 'Боксёрская груша',
                    'about' => 'Задания ЕГЭ: первая часть раундами, вторая — с проверкой куратора.',
                    // Кеша с грушей (из img/characters/kesha_boxer.png).
                    'image' => 'img/trainers/stations/tasks.webp',
                    'size' => 1.2, 'msize' => 1.0,
                ],
            ],
        ],

        // Зал ОГЭ: ученику ЕГЭ не виден, ученику ОГЭ — единственный. Фон —
        // пока общий с обществоведами ЕГЭ.
        'oge_social' => [
            'exam' => 'oge',
            'title' => 'Зал обществоведов',
            'tab' => 'Обществоведы ОГЭ',
            'short' => 'ОГЭ',
            'accent' => '#0369A1',
            'wall' => 'img/trainers/halls/social_wall.webp',
            'wall_line' => 0.92,
            'floor' => 'img/trainers/halls/social_floor.webp',
            'floor_color' => '#C1A26B',
            'locked_note' => 'Откроется вместе с курсом ОГЭ по обществознанию.',
            'stations' => [
                [
                    'trainer' => App\Service\Trainers\OgeStatementsTrainerCard::class,
                    'emoji' => '🃏',
                    'tagline' => 'Скакалка «верно — неверно»',
                    'about' => 'Решаем, верно суждение или нет, и сразу видим, почему.',
                    'image' => 'img/trainers/stations/statements.webp',
                    'size' => 1.4, 'msize' => 1.15,
                ],
                [
                    // Станция открыта 22.12.2026 — банк ОГЭ (docs/bank_oge/tasks.json).
                    'trainer' => App\Service\Trainers\OgeTasksTrainerCard::class,
                    'emoji' => '🥊',
                    'tagline' => 'Боксёрская груша',
                    'about' => 'Задания экзамена: первая часть раундами, вторая — с проверкой куратора.',
                    'image' => 'img/trainers/stations/tasks.webp',
                    'size' => 1.2, 'msize' => 1.0,
                ],
            ],
        ],
    ],
];
