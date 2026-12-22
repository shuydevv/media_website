@extends('layouts.main')

@section('title', 'Оплата обучения — Школа Полтавского')

@section('content')
{{-- Оплата из кабинета ученика (Payments\PayController) — тот же блок, что у родителя. --}}
<div class="max-w-3xl mx-auto px-4 py-6 sm:py-8">
    <h1 class="sans-medium text-2xl md:text-3xl text-zinc-900 mb-5 sm:mb-6">Оплата обучения</h1>

    @if ($errors->has('pay'))
        <x-ui.alert tone="red" class="mb-4">{{ $errors->first('pay') }}</x-ui.alert>
    @endif

    @unless($enabled)
        <x-ui.alert tone="gray" class="mb-4">Онлайн-оплата пока не подключена.</x-ui.alert>
    @endunless

    <x-ui.card>
        @include('payments.partials.billing', [
            'courses' => $courses,
            'offers' => $offers,
            'payments' => $history,
            'action' => fn ($key) => route('student.pay.start', $key),
            'closedHint' => 'Уроки и домашки откроются сразу после оплаты.',
        ])
    </x-ui.card>

    <div class="mt-4 text-sm">
        <a href="{{ route('student.billing.show') }}" class="text-zinc-500 hover:text-zinc-800 hover:underline">Настройки оплаты: периодичность, промокод</a>
    </div>
</div>
@endsection
