{{-- Период оплаты и период цены не совпадают (StudentPricing::wrongPeriod()). $rows --}}
@if($rows->isNotEmpty())
    <details class="mt-3" @if($errors->has('prices.*')) open @endif>
        <summary class="cursor-pointer text-sm text-zinc-900">Проверьте цену: другой период оплаты <x-ui.badge tone="orange" class="ml-1">{{ $rows->count() }}</x-ui.badge></summary>
        <p class="text-xs text-zinc-500 mt-2">Сохраните новую сумму — период переключится вместе с ней. Если период выбран ошибочно, верните его на странице ученика.</p>
        @include('admin.users.partials.prices-form', ['rows' => $rows])
    </details>
@endif
