{{-- Карточка карты («Мой атлас»): карта с цифрами (наведение / нажатие —
     подпись), легенда, «Запомнить», путь из пяти этапов и кнопка этапа. --}}
@extends('layouts.main')

@section('title', $map->title.' — Карты')

@section('back_url', route('student.maps.index', ['epoch' => $map->epoch]))

@php
  $stages = config('maps.stages');
  $stage = (int) optional($row)->stage;
  $d = $map->data;
  $points = $d['points'] ?? [];
  $when = fn ($x) => $x->isToday() ? 'сегодня' : ($x->isTomorrow() ? 'завтра' : $x->translatedFormat('j F'));
  $variants = $d['variants'] ?? [];
  $tasks = count($d['tasks'] ?? []);
@endphp

@section('content')
@include('student.maps.partials.styles')
<div class="mp-wrap">
  <div class="mp-head">
    <div>
      <div class="mp-muted">{{ config('maps.epochs')[$map->epoch]['emoji'] }} {{ config('maps.epochs')[$map->epoch]['title'] }} · уровень {{ $map->level }} · {{ config('maps.levels')[$map->level] ?? '' }}</div>
      <h1 class="mp-h1">{{ $map->title }}</h1>
      @if ($map->date_label)<div class="mp-muted">{{ $map->date_label }}</div>@endif
    </div>
    <span class="mp-wallet"><img src="{{ auth()->user()->fish_food_icon_url }}" alt="">Корм <b>{{ $cormBalance }}</b></span>
  </div>

  <div class="mp-card">
    <div class="mp-panel">
      @if ($map->imageUrl())
        <div class="mp-map is-tap" id="mp-atlas" style="--mh: 78vh">
          <img src="{{ $map->imageUrl() }}" alt="{{ $map->title }}">
          @foreach ($points as $p)
            @foreach ($p['spots'] ?? [] as [$x, $y, $dd])
              <button type="button" class="mp-spot" data-key="{{ $p['key'] }}" style="left: {{ $x }}%; top: {{ $y }}%; --sd: {{ $dd }}%" aria-label="{{ $p['key'] }}"></button>
            @endforeach
          @endforeach
        </div>
        <div class="mp-tour-cap" id="mp-atlas-cap" hidden></div>
      @endif
      @if ($map->source === 'bank')
        <p class="mp-muted" style="margin-top:10px">Этой карты нет в шпаргалке — она из заданий банка ЕГЭ.</p>
      @endif
    </div>

    <div>
      <div class="mp-panel">
        <div class="mp-sub" style="margin-top:0">Путь карты</div>
        <div class="mp-path">
          @foreach ($stages as $n => $t)
            <div class="mp-step {{ $stage >= $n ? 'is-done' : ($stage + 1 === $n || ($n === 1 && !$row) ? 'is-next' : '') }}"><b>{{ $n }}</b>{{ $t }}</div>
          @endforeach
        </div>
        <div style="margin-top:14px">
          @switch($state)
            @case('start')
              <a href="{{ route('student.maps.run', $map) }}" class="mp-btn">Начать знакомство</a>
              @break
            @case('run')
              <a href="{{ route('student.maps.run', $map) }}" class="mp-btn">{{ $nextStage === \App\Service\Maps\MapTrainer::REVIEW ? 'Повторить' : 'Этап '.$nextStage.': '.$stages[$nextStage] }}</a>
              @break
            @case('wait')
              <div class="mp-muted">{{ $stage >= 5 ? 'Карта освоена ✓ Повторение' : 'Этап '.($stage + 1).' «'.$stages[$stage + 1].'»' }} — {{ $when($row->due_on) }}.</div>
              @break
            @case('locked')
              <div class="mp-muted">🔒 Откроется, когда все карты уровня {{ $map->level - 1 }} этой эпохи пройдут этап «{{ $stages[config('maps.unlock_stage')] }}».</div>
              @break
            @default
              <div class="mp-muted">{{ $newState === 'blocked_due' ? 'Сначала пройди карты, которые ждут сегодня.' : 'Новую карту сегодня уже открыли — эту можно начать завтра.' }}</div>
          @endswitch
        </div>
      </div>

      @php
        // Пояснение к цифре — строки «Запомнить», пояснение к которым на неё ссылается («цифра 3»).
        $notes = $d['notes'] ?? [];
        $pointNote = fn ($key) => collect($notes)->filter(fn ($n) => $n && preg_match('/цифр[аы] '.preg_quote($key, '/').'(?!\d)/u', $n))->implode(' ');
      @endphp
      @if ($points || ($d['keys'] ?? []))
        <div class="mp-sub">Легенда</div>
        <ul class="mp-list" id="mp-legend">
          @foreach ($points as $p)
            <li @if (!empty($p['spots'])) data-key="{{ $p['key'] }}" @endif><span class="mp-key">{{ $p['key'] }}</span><span>{{ $p['label'] }}@if ($pointNote($p['key']))<span class="mp-li-note">{{ $pointNote($p['key']) }}</span>@endif</span></li>
          @endforeach
          @foreach ($d['keys'] ?? [] as $k)
            <li><span class="mp-key">{{ $k['key'] }}</span><span>{{ $k['label'] }}</span></li>
          @endforeach
        </ul>
      @endif

      @if ($d['remember'] ?? [])
        <div class="mp-sub">Запомнить</div>
        <ul class="mp-list" id="mp-remember">
          @foreach ($d['remember'] as $i => $r)
            @php $dig = preg_match('/цифр[аы] (\d+)/u', $notes[$i] ?? '', $mm) ? $mm[1] : null; @endphp
            <li @if (($d['marks'][$i] ?? []) || $dig) data-i="{{ $i }}" @endif><span>{{ $r }}@if ($notes[$i] ?? '')<span class="mp-rem-note">{{ $notes[$i] }}</span>@endif</span></li>
          @endforeach
        </ul>
      @endif

      @if ($variants)
        <div class="mp-sub">Эта тема на других картах ЕГЭ</div>
        <div class="mp-variants">
          @foreach ($variants as $v)
            <a href="{{ \App\Models\HistMap::fileUrl($v['image']) }}" target="_blank" style="background-image:url('{{ \App\Models\HistMap::fileUrl($v['image']) }}')" aria-label="Другая карта"></a>
          @endforeach
        </div>
      @endif
      @if ($tasks)
        <p class="mp-muted" style="margin-top:12px">Заданий ЕГЭ по этой карте в банке: {{ $tasks }} — они будут на экзамене (этап 5).</p>
      @endif
    </div>
  </div>
</div>
@endsection

@push('page-scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
  const box = document.getElementById('mp-atlas');
  if (!box) return;
  const cap = document.getElementById('mp-atlas-cap');
  const labels = @json(collect($points)->mapWithKeys(fn ($p) => [$p['key'] => $p['label']]));
  const pnotes = @json(collect($points)->mapWithKeys(fn ($p) => [$p['key'] => $pointNote($p['key'])]));
  const marks = @json($d['marks'] ?? []);
  const rnotes = @json($notes);
  const legend = document.getElementById('mp-legend');
  const rem = document.getElementById('mp-remember');
  const esc = (t) => String(t || '').replace(/[&<>]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;' }[c]));
  const clear = () => {
    box.querySelectorAll('.mp-mark').forEach((m) => m.remove());
    [legend, rem].forEach((l) => l && l.querySelectorAll('li').forEach((li) => li.classList.remove('is-on')));
  };
  // Телефон: подпись и пояснение — в подсказке под картой; ПК — в легенде справа (подсказка скрыта стилями).
  const show = (key) => {
    clear();
    box.querySelectorAll('.mp-spot').forEach(s => s.classList.toggle('is-on', s.dataset.key === key));
    legend && legend.querySelectorAll('li').forEach(li => li.classList.toggle('is-on', li.dataset.key === key));
    cap.hidden = false;
    cap.innerHTML = '<span class="mp-key">' + esc(key) + '</span> ' + esc(labels[key]) + (pnotes[key] ? '<small class="mp-note">' + esc(pnotes[key]) + '</small>' : '');
  };
  box.querySelectorAll('.mp-spot').forEach(s => s.addEventListener('click', () => show(s.dataset.key)));
  legend && legend.querySelectorAll('li[data-key]').forEach(li => li.addEventListener('click', () => {
    show(li.dataset.key);
    if (window.innerWidth <= 900) box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }));
  // Строка «Запомнить» → её объект на карте: рамка вокруг подписи или цифра.
  rem && rem.querySelectorAll('li[data-i]').forEach(li => li.addEventListener('click', () => {
    const i = +li.dataset.i;
    const dig = ((rnotes[i] || '').match(/цифр[аы] (\d+)/) || [])[1];
    if (dig) show(dig); else { clear(); box.querySelectorAll('.mp-spot').forEach(s => s.classList.remove('is-on')); cap.hidden = true; }
    li.classList.add('is-on');
    (marks[i] || []).forEach(([x, y, w, h]) => {
      const m = document.createElement('i'); m.className = 'mp-mark';
      m.style.left = (x - 1) + '%'; m.style.top = (y - 1) + '%'; m.style.width = (w + 2) + '%'; m.style.height = (h + 2) + '%';
      box.appendChild(m);
    });
    box.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }));
});
</script>
@endpush
