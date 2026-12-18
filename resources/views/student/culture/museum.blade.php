{{-- «Мой музей»: 12 залов-эпох, листаются по порядку. В зале — рамки по
     числу экспонатов: открытые с картинкой (или табличкой) и подписью,
     неоткрытые — пустая рамка с «?» (ответов не выдаёт). Нажатие —
     карточка экспоната. Раскладку ученик сам пока не меняет (вторая версия). --}}
@extends('layouts.main')

@section('title', 'Мой музей — Школа Полтавского')

@section('back_url', route('student.culture.index'))

@php
  $current = $halls[$hall];
  $prev = $hall > 0 ? $hall - 1 : null;
  $next = $hall < count($halls) - 1 ? $hall + 1 : null;
@endphp

@section('content')
@include('student.culture.partials.styles')
<div class="max-w-6xl mx-auto px-4 py-6">
  <div class="flex items-center justify-between gap-3">
    <h1 class="sans-medium text-2xl md:text-3xl text-zinc-900">🖼️ Мой музей</h1>
    <div class="text-sm text-zinc-500 whitespace-nowrap">Открыто {{ $learnedTotal }} из {{ $total }}</div>
  </div>

  <div class="cul-halls mt-5">
    @foreach($halls as $n => $one)
      <a href="{{ route('student.culture.museum', ['hall' => $n]) }}" class="cul-hall {{ $n === $hall ? 'is-active' : '' }}">
        <span class="cul-hall-t">{{ $one['title'] }}</span>
        <span class="cul-hall-n">{{ $one['learned'] }} из {{ $one['total'] }}</span>
      </a>
    @endforeach
  </div>

  <x-ui.card class="mt-6">
    <div class="flex items-center justify-between gap-3 mb-5">
      <div class="min-w-0">
        <div class="sans-medium text-lg text-zinc-900">{{ $current['title'] }}</div>
        <div class="text-sm text-zinc-500">{{ $current['dates'] }} · открыто {{ $current['learned'] }} из {{ $current['total'] }}</div>
      </div>
      <div class="flex gap-2 shrink-0">
        @if($prev !== null)<x-ui.button href="{{ route('student.culture.museum', ['hall' => $prev]) }}" variant="game" size="xs" aria-label="Предыдущий зал">←</x-ui.button>@endif
        @if($next !== null)<x-ui.button href="{{ route('student.culture.museum', ['hall' => $next]) }}" variant="game" size="xs" aria-label="Следующий зал">→</x-ui.button>@endif
      </div>
    </div>

    <div class="cul-wall">
      @foreach($items as $item)
        @if($progress->has($item->id))
          <a href="{{ route('student.culture.show', $item) }}" class="cul-frame">
            <span class="cul-frame-pic">
              @if($item->wallUrl())
                <img src="{{ $item->wallUrl() }}" alt="" class="img-load" loading="lazy" decoding="async">
              @else
                <span class="cul-frame-plaque"><b aria-hidden="true">{{ $item->kindIcon() }}</b>{{ $item->kindLabel() }}</span>
              @endif
            </span>
            <span class="cul-frame-cap">{{ $item->title }}<span class="cul-frame-sub">{{ $item->author ? $item->author.', ' : '' }}{{ $item->date_label }}</span></span>
          </a>
        @else
          <div class="cul-frame is-empty" aria-label="Ещё не открыт">
            <span class="cul-frame-pic"><div>?</div></span>
          </div>
        @endif
      @endforeach
    </div>
  </x-ui.card>
</div>
@endsection
