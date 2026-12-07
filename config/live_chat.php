<?php

/*
 * Собственный чат трансляций (вместо чата Kinescope). Правила — ТЗ «чат
 * трансляций — этап 1»; числа здесь, чтобы не искать их по коду.
 */
return [
    // false — на странице урока iframe чата Kinescope. По умолчанию выключен:
    // до включения чат пробуют в песочнице /live-chat/sandbox (она работает
    // всегда), потом LIVE_CHAT_ENABLED=true.
    'enabled' => env('LIVE_CHAT_ENABLED', false),

    'opens_before_minutes' => 15,   // чат открывается до начала урока по расписанию
    'break_grace_minutes' => 10,    // после «эфир закончился» ещё можно писать
    'fallback_close_hours' => 4,    // нет сигнала Kinescope — закрыть после конца урока
    'stuck_live_hours' => 8,        // «эфир идёт» дольше — считаем, что сигнал конца потерян

    'message_max' => 500,
    'edit_seconds' => 120,          // своё сообщение можно поправить первые 2 мин
    'name_max' => 32,
    'initial_messages' => 100,

    'poll_visible_ms' => 2000,
    'poll_hidden_ms' => 15000,

    // Медленный режим (App\Service\LiveChat\FloodGuard).
    'flood' => [
        'burst_count' => 5, 'burst_seconds' => 10, // 5 сообщений за 10 с
        'repeat_count' => 3,                        // или 3 одинаковых подряд
        'slow_seconds' => 30,                       // тогда — раз в 30 с
        'calm_seconds' => 120,                      // снимается через 2 мин без флуда
    ],

    // Эмоции учеников («Аня чувствует: 🗿 База · Поддержать»), зумерские.
    // Картинки — Noto svg в
    // public/img/chat-reactions/noto/<code>.svg.
    'emotions' => [
        // половина — сигналы преподавателю, половина — для настроения
        'lol' => ['😂', 'Ору', '1f602'],
        'vibe_up' => ['😎', '+вайб', '1f60e'],
        'vibe_down' => ['💀', '-вайб', '1f480'],
        'cringe' => ['😬', 'Кринж', '1f62c'],
        'based' => ['🗿', 'База', '1f5ff'],
        'imba' => ['🔥', 'Имба', '1f525'],
        'brain' => ['🤯', 'Мозг всё', '1f92f'],
        'lost' => ['🤔', 'Не догоняю', '1f914'],
        'slow' => ['🐢', 'Не успеваю', '1f422'],
        'break' => ['☕', 'Го перерыв', '2615'],
    ],
    // Корм за верный ответ: команда (админ, куратор) отмечает сообщение ученика.
    'reward_corm' => 1,
    // Корм за просмотр эфира: +1 за каждые столько минут, пока эфир идёт
    // (запись в том же плеере после эфира не считается). Потолка нет.
    'watch_corm_minutes' => 10,

    'emotion_level' => 3,        // с какого уровня акулы можно делиться эмоцией
    'emotion_seconds' => 60,     // сколько эмоция висит
    'emotion_cooldown' => 300,   // одна эмоция от ученика раз в 5 минут
    'emotion_max' => 3,          // сколько эмоций на экране одновременно
    'emoji_name_level' => 4,     // с какого уровня можно эмодзи в имени

    // «Пон / Не пон»: сколько идёт опрос и сколько итог висит над лентой.
    'poll_seconds' => 30,
    'poll_result_seconds' => 12,

    // Боты чата (App\Service\LiveChat\Bots). Темп — сколько примерно сообщений
    // за 70 минут урока (target), не чаще раза в gap секунд, с какой
    // вероятностью поддержит эмоцию / реакцию, раз во сколько минут вопрос
    // по теме. Ход бота — не чаще раза в tick секунд.
    'bots' => [
        'tick' => 2,
        // Вопросы ботов по теме урока. Выключены, пока не переделаны
        // формулировки (слишком умные, 07.12.2026).
        'topic_questions' => env('LIVE_CHAT_BOT_QUESTIONS', false),
        'personas' => [
            'bulat' => ['name' => 'Кибер Булат', 'class' => \App\Service\LiveChat\Bots\Bulat\BulatPersona::class],
        ],
        'tempos' => [
            'quiet' => ['label' => 'Тихий', 'target' => 15, 'gap' => 60, 'emotion' => 0.3, 'reaction' => 0.25, 'question_min' => 25],
            'normal' => ['label' => 'Обычный', 'target' => 30, 'gap' => 30, 'emotion' => 0.5, 'reaction' => 0.4, 'question_min' => 16],
            'lively' => ['label' => 'Живой', 'target' => 60, 'gap' => 15, 'emotion' => 0.7, 'reaction' => 0.55, 'question_min' => 11],
            'real' => ['label' => 'Как настоящий', 'target' => 100, 'gap' => 6, 'emotion' => 0.85, 'reaction' => 0.7, 'question_min' => 7],
        ],
    ],

    // Онлайн: страница отмечается раз в 20 с, «в чате» — кто отмечался за 45 с.
    'presence_seconds' => 45,

    // В записи время без эфира между кусками вычитается — если Kinescope
    // склеивает куски записи без паузы. Проверить на тестовом эфире.
    'replay_skip_gaps' => true,

    // Уведомления Kinescope. Точный формат не проверен (документация не
    // открывалась), поэтому каждое пишется в kinescope_webhook_events, а
    // имена событий — здесь: после тестового эфира поправить по журналу.
    'kinescope' => [
        'webhook_secret' => env('KINESCOPE_WEBHOOK_SECRET'),
        'start_events' => ['live.connected', 'live.enabled', 'live.started', 'live.start', 'live.active'],
        'end_events' => ['live.finished', 'live.disconnected', 'live.ended', 'live.stopped', 'live.end'],
    ],
];
