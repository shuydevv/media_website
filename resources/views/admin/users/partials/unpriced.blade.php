{{--
    Активные ученики без закреплённой цены (StudentPricing::unpriced()): одна
    форма на всех, пустые поля пропускаются. $rows, $open
--}}
@php
    $people = $rows->unique(fn ($r) => $r['user']->id)->count();
@endphp
@if($people === 0)
    <p class="text-sm text-zinc-500">Больше активных учеников без цены нет.</p>
@else
    <details @if($open || $errors->has('prices.*')) open @endif>
        <summary class="cursor-pointer text-sm text-zinc-900">Активные ученики без цены <x-ui.badge tone="red" class="ml-1">{{ $people }}</x-ui.badge></summary>
        <p class="text-xs text-zinc-500 mt-2">Проверьте суммы, впишите недостающие и сохраните всё разом. Пустые поля пропускаются.</p>
        @include('admin.users.partials.prices-form', ['rows' => $rows])
    </details>
@endif
