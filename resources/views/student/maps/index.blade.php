{{-- Главная тренажёра карт: что ждёт сегодня, эпохи (выбирает ученик),
     уровни эпохи (следующий открывается, когда карты прошлого прошли этап 3). --}}
@extends('layouts.main')

@section('title', 'Карты — Школа Полтавского')

@php
  $plural = fn (int $n, array $f) => \App\Support\Text::plural($n, $f);
  $stages = config('maps.stages');
  $levelsCfg = config('maps.levels');
  $when = fn ($d) => $d->isToday() ? 'сегодня' : ($d->isTomorrow() ? 'завтра' : $d->translatedFormat('j F'));
  $newNote = [
    'available' => 'Можно открыть новую карту — выбери эпоху и карту ниже.',
    'blocked_due' => 'Сначала пройди карты, которые ждут, — потом новая.',
    'done_today' => 'Новую карту сегодня уже открыли. Следующая — завтра.',
  ][$overview['new']];
@endphp

@section('content')
@include('student.maps.partials.styles')
<div class="mp-wrap">
  <div class="mp-head">
    <h1 class="mp-h1">Карты</h1>
    <span class="mp-wallet"><img src="{{ auth()->user()->fish_food_icon_url }}" alt="">Корм <b>{{ $cormBalance }}</b></span>
  </div>

  <div class="mp-panel mp-today">
    <div class="mp-emoji">🧭</div>
    <div>
      @if ($due->isNotEmpty())
        <div class="mp-title">Сегодня ждут {{ $plural($due->count(), ['карта', 'карты', 'карт']) }}</div>
        <div class="mp-due">
          @foreach ($due as $r)
            @php $st = $r->stage >= 5 ? 'Повторение' : ($stages[$r->stage + 1] ?? ''); @endphp
            <a href="{{ route('student.maps.run', $r->map) }}">{{ $r->map->title }} · {{ $st }}</a>
          @endforeach
        </div>
      @else
        <div class="mp-title">{{ $overview['started'] ? 'На сегодня этапов нет 👌' : 'Учим карты ЕГЭ по этапам' }}</div>
        <div class="mp-muted" style="margin-top:4px">
          {{ $newNote }}
          @if ($overview['next']) Следующий этап — {{ $when($overview['next']) }}. @endif
        </div>
      @endif
      @if ($overview['started'])
        <div class="mp-muted" style="margin-top:6px">Начато {{ $overview['started'] }}, освоено {{ $overview['mastered'] }}</div>
      @endif
    </div>
  </div>

  <nav class="mp-epochs" aria-label="Эпохи">
    @foreach ($epochs as $n => $e)
      <a href="{{ route('student.maps.index', ['epoch' => $n]) }}" class="mp-epoch {{ $n === $epoch ? 'is-on' : '' }}">
        <span>{{ $e['emoji'] }} {{ $e['title'] }}</span>
        <small>освоено {{ $epochStats[$n]['mastered'] }} из {{ $epochStats[$n]['total'] }}</small>
      </a>
    @endforeach
  </nav>

  @foreach ($levels as $level => $items)
    @php $locked = $level > $openLevel; @endphp
    <section class="mp-level">
      <div class="mp-level-head">
        <h2>Уровень {{ $level }} · {{ $levelsCfg[$level] ?? '' }}</h2>
        @if ($locked)
          <span class="mp-muted">🔒 Откроется, когда все карты уровня {{ $level - 1 }} пройдут этап «{{ $stages[config('maps.unlock_stage')] }}»</span>
        @endif
      </div>
      <div class="mp-grid">
        @foreach ($items as $m)
          @php
            $row = $progress->get($m->id);
            $state = $states[$m->id];
            $stage = (int) optional($row)->stage;
          @endphp
          <a href="{{ route('student.maps.show', $m) }}" class="mp-tile {{ $state === 'locked' ? 'is-locked' : '' }}">
            <div class="mp-thumb">@if ($m->imageUrl())<img src="{{ $m->imageUrl() }}" alt="" loading="lazy">@endif</div>
            <div>
              <div class="mp-tile-title">{{ $m->title }}</div>
              @if ($m->date_label)<div class="mp-tile-date">{{ $m->date_label }}</div>@endif
            </div>
            <div class="mp-status">
              @switch($state)
                @case('locked') <span class="mp-chip">🔒 Закрыта</span> @break
                @case('start') <span class="mp-chip mp-chip--go">Новая · начать</span> @break
                @case('new_blocked') <span class="mp-chip">Новая</span> @break
                @case('run') <span class="mp-chip mp-chip--go">{{ $stage >= 5 ? 'Повторить' : 'Этап '.($stage + 1) }} · сегодня</span> @break
                @default
                  @if ($stage >= 5)
                    <span class="mp-chip mp-chip--done">Освоена ✓</span>
                  @else
                    <span class="mp-chip">Этап {{ $stage + 1 }} · {{ $when($row->due_on) }}</span>
                  @endif
              @endswitch
              <span class="mp-dots" title="Пройдено этапов: {{ min($stage, 5) }} из 5">
                @for ($i = 1; $i <= 5; $i++)<i class="{{ $stage >= $i ? 'on' : '' }}"></i>@endfor
              </span>
            </div>
          </a>
        @endforeach
      </div>
    </section>
  @endforeach
</div>
@endsection
