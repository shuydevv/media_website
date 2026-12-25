<?php

/*
 * Онлайн-оплата через ЮKassa (App\Service\Payments). Документация —
 * https://yookassa.ru/developers. Ключи — в личном кабинете ЮKassa:
 * shopId — «Настройки → Магазин», секретный ключ — «Интеграция → Ключи API».
 * Для проверки до договора — тестовый магазин (свои shopId и ключ).
 */
return [
    // Выключено — кнопок «Оплатить» нет, остаётся ручная оплата через CRM.
    'enabled' => (bool) env('YOOKASSA_ENABLED', false),

    // Логин тестового профиля для проверяющих ЮKassa (yookassa:reviewer):
    // ему страница оплаты открыта и при enabled=false, остальным — нет.
    'reviewer_login' => env('YOOKASSA_REVIEWER_LOGIN', 'yookassa@p-ege.ru'),

    'shop_id' => env('YOOKASSA_SHOP_ID'),
    'secret_key' => env('YOOKASSA_SECRET_KEY'),

    'base_url' => 'https://api.yookassa.ru/v3',

    // ЮKassa ждёт ответа до 30 с; дольше — сама отменяет операцию.
    'timeout' => 35,

    // Чек 54-ФЗ. Самозанятым ЮKassa чеки не формирует (с 29.12.2025) — чек
    // в «Мой налог» выбивается вручную, объект receipt не передаём.
    // Если появится ИП/ООО с «Чеками от ЮKassa» — включить и указать vat_code.
    'receipt' => [
        'enabled' => (bool) env('YOOKASSA_RECEIPT', false),
        'vat_code' => (int) env('YOOKASSA_VAT_CODE', 1), // 1 — без НДС
    ],

    // Webhook (HTTP-уведомления) принимается только с адресов ЮKassa —
    // список из документации (раздел «Входящие уведомления»). Статус платежа
    // всё равно перепроверяется запросом в API, IP — вторая защита.
    'webhook_ips' => [
        '185.71.76.0/27',
        '185.71.77.0/27',
        '77.75.153.0/25',
        '77.75.156.11',
        '77.75.156.35',
        '77.75.154.128/25',
        '2a02:5180::/32',
    ],
    'webhook_check_ip' => (bool) env('YOOKASSA_WEBHOOK_CHECK_IP', true),

    // Платёж без ответа дольше этого — считаем брошенным и больше не опрашиваем
    // (ЮKassa сама отменяет неоплаченный платёж примерно через час).
    'pending_give_up_hours' => 24,
];
