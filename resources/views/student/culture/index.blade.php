{{-- Главная тренажёра культуры: повторение, экскурсия (зал предлагает Муза,
     можно выбрать другой) и «Мой музей». Статусы —
     App\Service\Culture\CultureTrainer::overview(). Сцены с Музой-медузой —
     public/img/trainers/culture/{review,learn,museum}.webp (исходники 1536 px —
     public/img/characters/muse_scene_*.jpg). --}}
@extends('layouts.main')

@section('title', 'Культура — Школа Полтавского')

@php
  $plural = fn (int $n, array $forms) => \App\Support\Text::plural($n, $forms);
  $word = ['экспонат', 'экспоната', 'экспонатов'];
  $review = $overview['review'];
  $learn = $overview['learn'];
  $nextReview = $review['next'] ?? null;
  $when = fn ($date) => $date->isTomorrow() ? 'завтра' : $date->translatedFormat('j F');
  $suggestedTitle = $suggested !== null ? $halls[$suggested]['title'] : null;
  $learnOpen = $learn['status'] === 'available';

  $cards = [
    'review' => [
      'title' => 'Повторение',
      'note' => match ($review['status']) {
        'available' => 'Пора освежить '.$plural($review['count'], $word).'. За это до 3 корма'
            .(($review['carried'] ?? 0) > 0 ? '. Ещё '.$plural($review['carried'], $word).' — завтра' : ''),
        'in_progress' => 'Осталось '.$plural($review['count'], $word),
        'done' => 'Сегодня повторили 👌'.($nextReview ? ' Следующее — '.$when($nextReview['date']) : ''),
        default => $nextReview
            ? 'Пока нечего. Откроется '.$when($nextReview['date']).' ('.$plural($nextReview['count'], $word).')'
            : 'Здесь будут экспонаты, которые ты откроешь на экскурсиях',
      },
      'button' => ['available' => 'Повторить', 'in_progress' => 'Продолжить'][$review['status']] ?? null,
    ],
    'learn' => [
      'title' => 'Экскурсия',
      'note' => match ($learn['status']) {
        'available' => 'Муза советует зал «'.$suggestedTitle.'»: '.$plural($learn['count'], ['новый экспонат', 'новых экспоната', 'новых экспонатов']).'. Или выбери зал ниже',
        'in_progress' => 'Экскурсия идёт — давай досмотрим',
        'blocked_due' => 'Сначала повторим открытое — потом новый зал',
        'done_today' => 'Сегодня уже были на экскурсии 🎉 Следующая — завтра',
        default => 'Все залы открыты. Браво! 🏆',
      },
      'button' => ['available' => 'Начать экскурсию', 'in_progress' => 'Продолжить'][$learn['status']] ?? null,
    ],
  ];
  if ($cards['review']['button'] === null) {
      $cards = ['learn' => $cards['learn'], 'review' => $cards['review']];
  }
@endphp

@section('content')
@include('student.culture.partials.styles')
<div class="max-w-6xl mx-auto px-4 py-6">

  <div class="mb-5">
    <div class="flex items-center justify-between gap-3">
      <h1 class="sans-medium text-2xl md:text-3xl text-zinc-900 min-w-0">Культура</h1>
      <span class="cul-wallet"><img src="{{ auth()->user()->fish_food_icon_url }}" alt="">Корм <b>{{ $cormBalance }}</b></span>
    </div>
    <div class="mt-2 text-sm text-zinc-500">Памятники, авторы и стили — для заданий ЕГЭ по культуре</div>
  </div>

  <div class="grid gap-4 md:grid-cols-3 mb-8">
    @foreach($cards as $kind => $card)
      @php
        $status = $overview[$kind]['status'];
        $isDone = in_array($status, ['done', 'done_today', 'all_learned']);
      @endphp
      <x-ui.card class="flex flex-col min-w-0">
        <div class="aspect-[16/9] rounded-xl bg-gray-100 overflow-hidden mb-4">
          <img src="{{ asset('img/trainers/culture/'.$kind.'.webp') }}" alt="" class="w-full h-full object-cover">
        </div>
        <div class="sans-medium text-lg text-zinc-900">{{ $card['title'] }}</div>
        <div class="text-sm text-zinc-500 mt-1">{{ $card['note'] }}</div>
        <div class="mt-auto pt-4">
          @if($card['button'])
            <form method="POST" action="{{ route('student.culture.start', $kind) }}">
              @csrf
              <x-ui.button type="submit" size="sm" block variant="game-main">{{ $card['button'] }}</x-ui.button>
            </form>
          @else
            <div class="flex items-center justify-center gap-2 rounded-lg bg-gray-50 px-4 py-3 text-sm {{ $isDone ? 'text-emerald-700' : 'text-zinc-400' }}">
              <x-icon name="{{ $isDone ? 'check-circle' : 'lock-01' }}" class="w-4 h-4 shrink-0" />
              {{ $isDone ? 'Готово' : 'Пока закрыто' }}
            </div>
          @endif
        </div>
      </x-ui.card>
    @endforeach

    <x-ui.card class="flex flex-col min-w-0">
      <div class="aspect-[16/9] rounded-xl bg-gray-100 overflow-hidden mb-4">
        <img src="{{ asset('img/trainers/culture/museum.webp') }}" alt="" class="w-full h-full object-cover">
      </div>
      <div class="sans-medium text-lg text-zinc-900">Мой музей</div>
      <div class="text-sm text-zinc-500 mt-1">Открыто {{ $learnedTotal }} из {{ $total }}. Всё открытое висит здесь по залам</div>
      <div class="mt-auto pt-4">
        <x-ui.button href="{{ route('student.culture.museum') }}" size="sm" block variant="game">Открыть музей</x-ui.button>
      </div>
    </x-ui.card>
  </div>

  {{-- Залы-эпохи: экскурсия в любой зал, где есть что открыть на открытых
       уровнях. Пока экскурсия сегодня недоступна — залы только показывают
       прогресс. --}}
  <div class="flex items-baseline justify-between gap-3 mb-3">
    <h2 class="sans-medium text-lg text-zinc-900">Залы</h2>
    <div class="text-sm text-zinc-500">
      @if($openLevel < count(\App\Models\CultureItem::LEVELS))
        Уровень {{ $openLevel + 1 }} откроется после {{ config('culture.level_open_percent') }}% уровня {{ $openLevel }}
      @else
        Открыты все уровни
      @endif
    </div>
  </div>
  <div class="cul-halls">
    @foreach($halls as $n => $hall)
      @php
        $pct = $hall['total'] ? (int) round($hall['learned'] / $hall['total'] * 100) : 0;
        $canStart = $learnOpen && $hall['available'] > 0;
      @endphp
      <form method="POST" action="{{ route('student.culture.start', 'learn') }}">
        @csrf
        <input type="hidden" name="hall" value="{{ $n }}">
        <button type="submit" class="cul-hall {{ $learnOpen && $n === $suggested ? 'is-suggested' : '' }}" @disabled(!$canStart)
                title="{{ $canStart ? 'Экскурсия в этот зал' : '' }}">
          @if($learnOpen && $n === $suggested)<span class="cul-hall-star">⭐ Муза советует</span>@endif
          <span class="cul-hall-t">{{ $hall['title'] }}</span>
          <span class="cul-hall-n">{{ $hall['learned'] }} из {{ $hall['total'] }}</span>
          <span class="cul-hall-bar"><i style="width: {{ $pct }}%"></i></span>
        </button>
      </form>
    @endforeach
  </div>

  @if($weakItems->isNotEmpty())
    <x-ui.card class="mt-8">
      <div class="sans-medium text-xs uppercase tracking-wide text-zinc-400 mb-2">Стоит повторить</div>
      <div class="flex flex-wrap gap-2">
        @foreach($weakItems as $weak)
          <a href="{{ route('student.culture.show', $weak) }}"
             class="inline-flex items-center gap-2 rounded-lg bg-gray-50 px-3 py-1.5 text-sm text-zinc-800 hover:bg-gray-100">
            <span aria-hidden="true">{{ $weak->kindIcon() }}</span>{{ $weak->title }}
          </a>
        @endforeach
      </div>
    </x-ui.card>
  @endif
</div>
@endsection
