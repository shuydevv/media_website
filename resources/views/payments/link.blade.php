@extends('layouts.main')

@section('title', 'Оплата обучения — Школа Полтавского')

@push('meta')
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
@endpush

@section('content')
{{-- Оплата по личной ссылке без входа (Payments\PayLinkController). --}}
<div class="max-w-xl mx-auto px-4 py-6 sm:py-8">
    <h1 class="sans-medium text-2xl md:text-3xl text-zinc-900">Оплата обучения</h1>
    <p class="text-zinc-600 mt-1 mb-5">Ученик: {{ \App\Service\ParentReport::firstName($student) }}</p>

    @if ($errors->has('pay'))
        <x-ui.alert tone="red" class="mb-4">{{ $errors->first('pay') }}</x-ui.alert>
    @endif

    <x-ui.card>
        @if($offers->isEmpty())
            <p class="text-zinc-600">Сейчас оплачивать нечего. Если это не так, напишите преподавателю.</p>
            @include('payments.partials.legal')
        @else
            @include('payments.partials.billing', [
                'courses' => $courses,
                'offers' => $offers,
                'payments' => collect(),
                'action' => fn ($key) => route('pay.link.start', [$token, $key]),
                'closedHint' => 'Уроки и домашки откроются сразу после оплаты.',
            ])
        @endif
    </x-ui.card>
</div>
@endsection
