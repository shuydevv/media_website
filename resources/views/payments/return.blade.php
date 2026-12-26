@extends('layouts.main')

@section('title', 'Оплата — Школа Полтавского')

@push('meta')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    @if($waiting)
        {{-- Платёж ещё в пути: страница сама спросит ЮKassa ещё раз. --}}
        <meta http-equiv="refresh" content="4">
    @endif
@endpush

@php
    use App\Models\OnlinePayment;
    use App\Support\Money;
    $succeeded = $payment->status === OnlinePayment::STATUS_SUCCEEDED;
    $failed = in_array($payment->status, [OnlinePayment::STATUS_CANCELED, OnlinePayment::STATUS_ERROR], true);
@endphp

@section('content')
{{-- Возврат из ЮKassa (Payments\ReturnController) — без входа. --}}
<div class="max-w-xl mx-auto px-4 py-10">
    <x-ui.card class="text-center py-8">
        <div class="pay-ret__icon">{{ $succeeded ? '✅' : ($failed ? '⚠️' : '⏳') }}</div>

        @if($succeeded)
            <h1 class="sans-medium text-xl md:text-2xl text-zinc-900 mb-2">Оплата прошла</h1>
            <p class="text-zinc-600 mb-1">{{ Money::format($payment->amount_cents) }} · {{ $courses->pluck('title')->implode(' + ') }}</p>
            <p class="text-zinc-600">Доступ продлён. Спасибо!</p>
            @if($payment->corm() > 0 && $payment->payer !== OnlinePayment::PAYER_LINK)<p class="text-zinc-600 mt-1">Ученику начислено +{{ $payment->corm() }} корма за оплату через СБП.</p>@endif
        @elseif($failed)
            <h1 class="sans-medium text-xl md:text-2xl text-zinc-900 mb-2">Оплата не прошла</h1>
            <p class="text-zinc-600">Деньги не списаны. Попробуйте ещё раз — или другой картой.</p>
        @elseif($waiting)
            <h1 class="sans-medium text-xl md:text-2xl text-zinc-900 mb-2">Проверяем оплату…</h1>
            <p class="text-zinc-600">Обычно это занимает несколько секунд. Страница обновится сама.</p>
        @else
            <h1 class="sans-medium text-xl md:text-2xl text-zinc-900 mb-2">Оплата ещё не подтверждена</h1>
            <p class="text-zinc-600">Если деньги списались, доступ продлится автоматически, как только банк подтвердит платёж. Если что-то пошло не так — напишите нам.</p>
        @endif

        @if($back)
            <div class="mt-6">
                <x-ui.button href="{{ $back }}" :variant="$failed ? 'accent' : 'primary'">{{ $failed ? 'Попробовать ещё раз' : 'Вернуться' }}</x-ui.button>
            </div>
        @endif
    </x-ui.card>
</div>

<style>
    .pay-ret__icon { font-size: 44px; line-height: 1; margin-bottom: 14px; }
</style>
@endsection
