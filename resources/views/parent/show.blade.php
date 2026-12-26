@extends('layouts.main')

@php
    use App\Service\ParentReport;
    use App\Support\Money;
    $name = ParentReport::firstName($student);
    $lastSeen = $data['lastSeen'];
    $lastSeenText = match (true) {
        $lastSeen === null => 'ещё не заходил(а)',
        $lastSeen->isToday() => 'сегодня',
        $lastSeen->isYesterday() => 'вчера',
        default => $lastSeen->format('d.m.Y'),
    };
    $workBadges = [
        'checked' => ['Проверено', 'green'],
        'pending' => ['Сдано, на проверке', 'blue'],
        'in_progress' => ['Начато, не сдано', 'orange'],
        'overdue' => ['Не сдано, срок прошёл', 'red'],
        'not_started' => ['Ещё не сдано', 'gray'],
    ];
    $lessonBadges = [
        'watched' => ['Посмотрел(а)', 'green'],
        'partial' => ['Посмотрел(а) часть', 'orange'],
        'opened' => ['Открывал(а)', 'gray'],
        'missed' => ['Не смотрел(а)', 'red'],
    ];
    $leading = $data['days']->first()['date']->dayOfWeekIso - 1;
@endphp

@section('title', ParentReport::fullName($student).' — Школа Полтавского')

@push('meta')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
{{--
    Страница родителя по ссылке без входа (Parent\ParentPageController →
    Service\ParentReport). Только чтение + онлайн-оплата.
--}}
<div class="pp max-w-3xl mx-auto px-4 py-6 sm:py-8">
    <h1 class="sans-medium text-2xl md:text-3xl text-zinc-900 mb-5 sm:mb-6">{{ ParentReport::fullName($student) }}</h1>

    @if ($errors->has('pay'))
        <x-ui.alert tone="red" class="mb-4">{{ $errors->first('pay') }}</x-ui.alert>
    @endif

    {{-- ── Оплата и доступ ─────────────────────────────────────────── --}}
    <section class="pp-pay">
        <h2 class="pp-h2">💳 Оплата и доступ</h2>

        @include('payments.partials.billing', [
            'courses' => $data['courses'],
            'offers' => $offers,
            'payments' => $data['payments'],
            'action' => fn ($key) => route('parent.pay', [$token, $key]),
            'closedHint' => 'Ученик не может заниматься, пока обучение не оплачено.',
        ])
    </section>

    {{-- ── Как часто заходит ───────────────────────────────────────── --}}
    <section class="pp-card">
        <h2 class="pp-h2">📅 Заходит на платформу</h2>
        <div class="pp-stats">
            <div><div class="pp-stat__num">{{ $data['activeDays7'] }}<span> из 7</span></div><div class="pp-stat__label">дней за неделю</div></div>
            <div><div class="pp-stat__num">{{ $data['activeDays30'] }}<span> из 30</span></div><div class="pp-stat__label">дней за месяц</div></div>
            <div><div class="pp-stat__num pp-stat__num--text">{{ $lastSeenText }}</div><div class="pp-stat__label">последний раз</div></div>
        </div>

        <div class="pp-cal" role="img" aria-label="Дни, когда {{ $name }} занимался(ась) за 30 дней: {{ $data['activeDays30'] }}">
            @foreach(['пн', 'вт', 'ср', 'чт', 'пт', 'сб', 'вс'] as $wd)
                <div class="pp-cal__wd">{{ $wd }}</div>
            @endforeach
            @for($i = 0; $i < $leading; $i++)
                <div></div>
            @endfor
            @foreach($data['days'] as $d)
                <div class="pp-cal__day {{ $d['active'] ? 'pp-cal__day--on' : '' }} {{ $d['date']->isToday() ? 'pp-cal__day--today' : '' }}"
                     title="{{ $d['date']->format('d.m') }} — {{ $d['active'] ? 'занимался(ась)' : 'не заходил(а)' }}">{{ $d['date']->day }}</div>
            @endforeach
        </div>
        <div class="pp-legend">
            <span><i class="pp-cal__dot pp-cal__dot--on"></i>занимался(ась)</span>
            <span><i class="pp-cal__dot"></i>не заходил(а)</span>
        </div>
    </section>

    {{-- ── По курсам ──────────────────────────────────────────────── --}}
    @foreach($data['courses'] as $c)
        <section class="pp-card">
            <h2 class="pp-h2">📚 {{ $c['course']->title }}</h2>

            <div class="pp-stats">
                <div>
                    <div class="pp-stat__num">{{ $c['done'] }}<span> из {{ $c['total'] }}</span></div>
                    <div class="pp-stat__label">домашек сдано</div>
                </div>
                <div>
                    <div class="pp-stat__num">{{ $c['avgPercent'] !== null ? $c['avgPercent'].'%' : '—' }}</div>
                    <div class="pp-stat__label">средний результат</div>
                </div>
                <div>
                    <div class="pp-stat__num">{{ $c['lessonsWatched'] }}<span> из {{ $c['lessonsTotal'] }}</span></div>
                    <div class="pp-stat__label">уроков посмотрено</div>
                </div>
            </div>
            @if($c['overdue'] > 0)
                <div class="pp-note pp-note--bad">Не сдано вовремя: {{ ParentReport::plural($c['overdue'], ['домашка', 'домашки', 'домашек']) }}.</div>
            @endif

            {{-- Пробники --}}
            @if($c['mocks']->isNotEmpty())
                <h3 class="pp-h3">Пробники</h3>
                <div class="pp-list">
                    @foreach($c['mocks'] as $w)
                        @include('parent.partials.work-row', ['w' => $w, 'badges' => $workBadges])
                    @endforeach
                </div>
            @endif

            {{-- Домашки --}}
            <h3 class="pp-h3">Домашние работы</h3>
            @if($c['works']->isEmpty())
                <div class="text-sm text-zinc-500">Домашек пока не было.</div>
            @else
                <div class="pp-list">
                    @foreach($c['works']->take(ParentReport::ROWS_VISIBLE) as $w)
                        @include('parent.partials.work-row', ['w' => $w, 'badges' => $workBadges])
                    @endforeach
                </div>
                @if($c['works']->count() > ParentReport::ROWS_VISIBLE)
                    <details class="pp-more">
                        <summary>Показать все ({{ $c['works']->count() }})</summary>
                        <div class="pp-list">
                            @foreach($c['works']->slice(ParentReport::ROWS_VISIBLE) as $w)
                                @include('parent.partials.work-row', ['w' => $w, 'badges' => $workBadges])
                            @endforeach
                        </div>
                    </details>
                @endif
            @endif

            {{-- Уроки --}}
            <h3 class="pp-h3">Уроки</h3>
            @if($c['lessons']->isEmpty())
                <div class="text-sm text-zinc-500">Прошедших уроков пока нет.</div>
            @else
                <div class="pp-list">
                    @foreach($c['lessons']->take(ParentReport::ROWS_VISIBLE) as $l)
                        @include('parent.partials.lesson-row', ['l' => $l, 'badges' => $lessonBadges])
                    @endforeach
                </div>
                @if($c['lessons']->count() > ParentReport::ROWS_VISIBLE)
                    <details class="pp-more">
                        <summary>Показать все ({{ $c['lessons']->count() }})</summary>
                        <div class="pp-list">
                            @foreach($c['lessons']->slice(ParentReport::ROWS_VISIBLE) as $l)
                                @include('parent.partials.lesson-row', ['l' => $l, 'badges' => $lessonBadges])
                            @endforeach
                        </div>
                    </details>
                @endif
            @endif
        </section>
    @endforeach

    <p class="pp-foot">Ссылка личная — не пересылайте её посторонним. Данные обновляются сразу, страницу можно открыть в любой момент.</p>
</div>

<style>
    .pp-card {
        background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 228 228 231)); border-radius: 18px;
        padding: 18px; margin-bottom: 16px;
    }
    @media (min-width: 640px) { .pp-card { padding: 22px 24px; } }
    .pp-pay { margin-bottom: 28px; }
    .pp-h2 { font-family: "sans", sans-serif; font-size: 18px; font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); margin-bottom: 14px; }
    .pp-h3 { font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); margin: 20px 0 8px; }


    .pp-stats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; margin-bottom: 16px; }
    .pp-stat__num { font-size: 24px; font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); line-height: 1.2; }
    .pp-stat__num span { font-size: 15px; font-weight: 400; color: rgb(var(--d-gray-400, 161 161 170)); }
    .pp-stat__num--text { font-size: 18px; padding-top: 4px; }
    .pp-stat__label { font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); }
    .pp-note { font-size: 14px; border-radius: 10px; padding: 8px 12px; margin-top: -4px; }
    .pp-note--bad { background: rgb(var(--d-red-50, 254 242 242)); color: rgb(var(--d-red-600, 220 38 38)); }

    .pp-cal { display: grid; grid-template-columns: repeat(7, minmax(0, 1fr)); gap: 5px; max-width: 360px; }
    .pp-cal__wd { font-size: 11px; color: rgb(var(--d-gray-400, 161 161 170)); text-align: center; }
    .pp-cal__day {
        height: 34px; border-radius: 8px; display: flex; align-items: center; justify-content: center;
        font-size: 12px; color: rgb(var(--d-gray-500, 113 113 122)); background: rgb(var(--d-gray-100, 244 244 245));
    }
    .pp-cal__day--on { background: rgb(var(--d-green-500, 34 197 94)); color: #ffffff; }
    .pp-cal__day--today { box-shadow: inset 0 0 0 2px rgb(var(--d-gray-900, 24 24 27)); }
    .pp-legend { display: flex; gap: 16px; margin-top: 10px; font-size: 12px; color: rgb(var(--d-gray-500, 113 113 122)); }
    .pp-legend span { display: inline-flex; align-items: center; gap: 6px; }
    .pp-cal__dot { display: inline-block; width: 12px; height: 12px; border-radius: 4px; background: rgb(var(--d-gray-100, 244 244 245)); }
    .pp-cal__dot--on { background: rgb(var(--d-green-500, 34 197 94)); }

    .pp-list { display: flex; flex-direction: column; gap: 6px; }
    .pp-row {
        display: flex; align-items: center; justify-content: space-between; gap: 12px;
        padding: 10px 12px; border-radius: 12px; background: rgb(var(--d-gray-100, 244 244 245));
    }
    .pp-row__main { min-width: 0; }
    .pp-row__title { font-size: 14px; color: rgb(var(--d-gray-900, 24 24 27)); overflow-wrap: anywhere; }
    .pp-row__sub { font-size: 12px; color: rgb(var(--d-gray-500, 113 113 122)); margin-top: 1px; }
    .pp-row__side { display: flex; align-items: center; gap: 10px; flex-shrink: 0; }
    .pp-row__score { font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); text-align: right; white-space: nowrap; }
    .pp-row__score small { display: block; font-size: 11px; font-weight: 400; color: rgb(var(--d-gray-500, 113 113 122)); }
    .pp-more { margin-top: 6px; }
    .pp-more summary { cursor: pointer; font-size: 14px; color: rgb(var(--d-blue-600, 37 99 235)); padding: 6px 2px; list-style: none; }
    .pp-more summary::-webkit-details-marker { display: none; }
    .pp-more[open] summary { margin-bottom: 4px; }

    .pp-foot { font-size: 12px; color: rgb(var(--d-gray-400, 161 161 170)); text-align: center; margin-top: 8px; }
</style>
@endsection
