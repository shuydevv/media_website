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
        'available' => 'Муза собрала '.$plural($learn['count'], ['новый экспонат', 'новых экспоната', 'новых экспонатов']).' из разных залов. Или отметь залы ниже',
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
          <img src="{{ asset('img/trainers/culture/'.$kind.'.webp') }}" alt="" decoding="async" class="img-load w-full h-full object-cover">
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
        <img src="{{ asset('img/trainers/culture/museum.webp') }}" alt="" decoding="async" class="img-load w-full h-full object-cover">
      </div>
      <div class="sans-medium text-lg text-zinc-900">Мой музей</div>
      <div class="text-sm text-zinc-500 mt-1">Открыто {{ $learnedTotal }} из {{ $total }}. Всё открытое висит здесь по залам</div>
      <div class="mt-auto pt-4">
        <x-ui.button href="{{ route('student.culture.museum') }}" size="sm" block variant="game">Открыть музей</x-ui.button>
      </div>
    </x-ui.card>
  </div>

  {{-- Залы-эпохи. Можно отметить несколько залов, где есть что открыть на
       открытых уровнях, и начать экскурсию по ним кнопкой под залами (без
       отметок кнопка «Начать экскурсию» выше — Муза берёт из всех залов).
       Пока экскурсия сегодня недоступна — залы только показывают прогресс. --}}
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
  <form method="POST" action="{{ route('student.culture.start', 'learn') }}" id="cul-halls-form">
    @csrf
    <div class="cul-halls">
      @foreach($halls as $n => $hall)
        @php
          $pct = $hall['total'] ? (int) round($hall['learned'] / $hall['total'] * 100) : 0;
          $canStart = $learnOpen && $hall['available'] > 0;
        @endphp
        <label class="cul-hall {{ $canStart ? 'is-pickable' : 'is-off' }}">
          @if($canStart)
            <input type="checkbox" name="halls[]" value="{{ $n }}" class="cul-hall-check">
            <span class="cul-hall-box" aria-hidden="true"></span>
          @endif
          <span class="cul-hall-t">{{ $hall['title'] }}</span>
          <span class="cul-hall-n">{{ $hall['learned'] }} из {{ $hall['total'] }}</span>
          <span class="cul-hall-bar"><i style="width: {{ $pct }}%"></i></span>
        </label>
      @endforeach
    </div>
    @if($learnOpen)
      <div class="cul-halls-go">
        <x-ui.button type="submit" size="sm" variant="game-main" id="cul-halls-go" disabled>Отметь залы для экскурсии</x-ui.button>
      </div>
      <script>
        (function () {
          var form = document.getElementById('cul-halls-form');
          var btn = document.getElementById('cul-halls-go');
          var plural = function (n, f) { var a = n % 10, b = n % 100; return f[(a === 1 && b !== 11) ? 0 : (a >= 2 && a <= 4 && (b < 10 || b >= 20)) ? 1 : 2]; };
          function sync() {
            var n = form.querySelectorAll('.cul-hall-check:checked').length;
            btn.disabled = n === 0;
            btn.textContent = n === 0 ? 'Отметь залы для экскурсии'
              : 'Начать экскурсию: ' + n + ' ' + plural(n, ['зал', 'зала', 'залов']);
          }
          form.addEventListener('change', sync);
          sync(); // браузер мог восстановить галочки при «Назад»
        })();
      </script>
    @endif
  </form>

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
