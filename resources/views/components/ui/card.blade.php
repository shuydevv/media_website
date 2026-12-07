{{--
    x-ui.card — статичная карточка-контейнер, эталон — карточка 1 (маскот)
    на дашборде: rounded-2xl border bg-surface p-5. В кабинете тон white
    получает .card-surface (app.css): рамка в тон фона + мягкая синеватая тень. Для кликабельной
    карточки-строки (список/ссылка на всю карточку) см. x-ui.card-link —
    та же геометрия, но с hover-состоянием, отдельный компонент.

    Проп:
      tone: white (по умолчанию) | blue | gray
--}}
@props([
    'tone' => 'white',
])

@php
    $tones = [
        'white' => 'bg-surface border-gray-200 card-surface',
        'blue'  => 'bg-blue-50 border-blue-200',
        'gray'  => 'bg-gray-50 border-gray-200',
    ];

    $toneClasses = $tones[$tone] ?? $tones['white'];
@endphp

<div {{ $attributes->merge(['class' => "rounded-2xl border {$toneClasses} p-4 sm:p-5"]) }}>
    {{ $slot }}
</div>
