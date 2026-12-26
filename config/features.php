<?php

/*
 * Выключатели неготовых разделов (решение автора 22.12.2026): код уже в main,
 * но, пока раздел выключен, на его страницы не попасть (404, middleware
 * `feature:<имя>`), и ссылок на них нигде нет. Онлайн-оплата ЮKassa —
 * свой выключатель YOOKASSA_ENABLED (config/yookassa.php), имя — payments.
 * Проверка — App\Support\Feature::on().
 */
return [
    // Тренажёр карт по истории (/student/maps, станция в зале историков).
    'maps' => (bool) env('FEATURE_MAPS', false),
    // Библиотека (/student/library, кнопка в «Качалке»).
    'library' => (bool) env('FEATURE_LIBRARY', false),
    // Страница родителя (/p/<токен>) и выдача ссылки в карточке ученика.
    // Включена для всех 26.12.2026, в .env ничего не нужно.
    'parent_page' => true,
];
