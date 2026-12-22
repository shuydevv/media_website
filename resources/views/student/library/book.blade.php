{{-- resources/views/student/library/book.blade.php
     Книга: обложка, главы, финал. Админу — вычитка и кнопка «Открыть ученикам». --}}
@extends('layouts.main')

@section('title', $book->title.' — Библиотека')
@section('back_url', route('student.library.index', ['subject' => $book->subject]))

@section('content')
@include('student.library.partials.styles')
<style>
  .lb-book-head { display: grid; grid-template-columns: 150px 1fr; gap: 20px; align-items: center; margin-bottom: 18px; }
  .lb-book-head .lb-cover { justify-content: center; }
  .lb-book-head .lb-cover-emoji { font-size: 64px; align-self: center; }
  .lb-book-head p { margin: 8px 0 14px; font-size: 16px; line-height: 1.45; }
  /* Переключатель уровня: бегунок ездит под героями, главы ниже обновляются без перезагрузки. */
  .lb-switch { position: relative; display: grid; grid-template-columns: 1fr 1fr; padding: 5px; border-radius: 22px; background: rgb(var(--d-gray-200, 220 234 243)); }
  .lb-switch-thumb { position: absolute; top: 5px; bottom: 5px; left: 5px; width: calc(50% - 5px); border-radius: 17px; box-sizing: border-box; border: 1.5px solid rgb(var(--d-blue-500, 59 130 246)); background: rgb(var(--d-surface, 255 255 255)); box-shadow: 0 3px 10px rgba(15, 30, 41, .16); transition: transform .38s cubic-bezier(.3, 1.35, .5, 1); }
  .lb-switch[data-level="2"] .lb-switch-thumb { transform: translateX(100%); }
  .lb-switch button { position: relative; display: flex; align-items: center; justify-content: center; gap: 12px; min-height: 68px; padding: 8px 10px; border: 0; border-radius: 17px; background: none; font: inherit; color: inherit; text-align: left; cursor: pointer; }
  .lb-switch img { width: 56px; height: 56px; object-fit: contain; transition: transform .38s cubic-bezier(.3, 1.35, .5, 1), opacity .2s; }
  .lb-switch button[aria-pressed="false"] img { transform: scale(.8); opacity: .55; }
  .lb-switch b { display: block; font-size: 17px; font-weight: 600; line-height: 1.25; }
  .lb-switch-about { margin: 10px 4px 18px; font-size: 16px; line-height: 1.4; text-align: center; }
  @media (max-width: 420px) { .lb-switch button { gap: 8px; } .lb-switch img { width: 44px; height: 44px; } .lb-switch b { font-size: 15px; } }
  @media (prefers-reduced-motion: reduce) { .lb-switch-thumb, .lb-switch img { transition: none; } }
  .lb-chapters { margin: 0; padding: 0; list-style: none; display: grid; gap: 10px; }
  .lb-chapter { display: flex; align-items: center; gap: 14px; padding: 14px 16px; border-radius: 16px; text-decoration: none; color: inherit; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 220 234 243)); }
  @media (hover: hover) { a.lb-chapter:hover { border-color: rgb(var(--d-blue-300, 147 197 253)); } }
  .lb-chapter-n { flex: none; width: 36px; height: 36px; border-radius: 11px; display: grid; place-items: center; font-weight: 600; background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); }
  .lb-chapter.is-done .lb-chapter-n { background: rgb(var(--d-green-50, 240 253 244)); color: rgb(var(--d-green-700, 21 128 61)); }
  .lb-chapter-text { flex: 1; min-width: 0; }
  .lb-chapter-text b { display: block; font-size: 16px; font-weight: 600; line-height: 1.3; }
  .lb-final { margin-top: 14px; display: flex; align-items: center; gap: 14px; padding: 16px; border-radius: 16px; background: rgb(var(--d-amber-50, 255 251 235)); border: 1px solid rgb(var(--d-amber-300, 252 211 77)); }
  .lb-final form { flex: none; }
  .lb-staff { margin-top: 24px; padding: 14px 16px; border-radius: 16px; border: 1px dashed rgb(var(--d-gray-300, 203 216 225)); display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }
  .lb-staff span { flex: 1 1 200px; }
  @media (max-width: 560px) {
    .lb-book-head { grid-template-columns: 104px 1fr; gap: 14px; align-items: start; }
    .lb-book-head .lb-cover-emoji { font-size: 44px; }
    .lb-h1 { font-size: 22px; }
    .lb-final { flex-wrap: wrap; }
    .lb-final form, .lb-final .game-btn { width: 100%; }
  }
</style>

<div class="lb lb-narrow">
  <div class="lb-book-head" style="--c1: {{ $cover[0] }}; --c2: {{ $cover[1] }}">
    <div class="lb-cover {{ $progress?->gold_at ? 'is-gold' : '' }}" aria-hidden="true">
      <span class="lb-cover-emoji">{{ $book->emoji }}</span>
    </div>
    <div>
      <h1 class="lb-h1">{{ $book->title }}</h1>
      @if($book->subtitle)<p>{{ $book->subtitle }}</p>@endif
      <div data-live="next">
      @if($next)
        <a class="game-btn game-btn--main" href="{{ route('student.library.chapter', [$book, $next['key']]) }}">{{ $percent > 0 ? 'Читать дальше' : 'Начать читать' }}</a>
      @endif
      </div>
    </div>
  </div>

  <form method="POST" action="{{ route('student.library.level', $book) }}" class="lb-switch" id="lb-switch" data-level="{{ $level }}" aria-label="Уровень">
    @csrf
    <span class="lb-switch-thumb" aria-hidden="true"></span>
    @foreach(config('library.levels') as $n => $l)
      <button name="level" value="{{ $n }}" aria-pressed="{{ $n === $level ? 'true' : 'false' }}">
        <img src="{{ asset($l['icon']) }}" alt="">
        <span><b>{{ $l['title'] }}</b><span class="lb-muted">{{ \App\Support\Text::plural($levelSizes[$n], ['экран', 'экрана', 'экранов']) }}</span></span>
      </button>
    @endforeach
  </form>
  <p class="lb-switch-about" data-live="about" aria-live="polite">{{ config('library.levels.'.$level.'.about') }}</p>

  <ol class="lb-chapters" data-live="chapters">
    @foreach($chapters as $i => $chapter)
      @php
        $state = $progress?->chapters[$chapter['key']] ?? null;
        $done = \App\Service\Library\Library::isDone($progress, $chapter['key'], $level);
        $cards = count(array_filter($chapter['steps'], fn ($s) => $s['kind'] !== 'check'));
      @endphp
      <li>
        <a class="lb-chapter {{ $done ? 'is-done' : '' }}" href="{{ route('student.library.chapter', [$book, $chapter['key']]) }}">
          <span class="lb-chapter-n">{{ $done ? '✓' : $i + 1 }}</span>
          <span class="lb-chapter-text">
            <b>{{ $chapter['title'] }}</b>
            <span class="lb-muted">{{ $done ? 'Прочитана' : ($state ? ($state['done'] ? 'Прочитана, но на этом уровне есть новое' : 'Начата') : \App\Support\Text::plural($cards, ['карточка', 'карточки', 'карточек'])) }}</span>
          </span>
        </a>
      </li>
    @endforeach
  </ol>

  @if($hasFinal)
    <div class="lb-final">
      <div class="lb-chapter-text">
        <b>{{ $progress?->gold_at ? 'Финал сдан — корешок золотой' : 'Финал: '.\App\Support\Text::plural((int) config('library.final.size'), ['задание', 'задания', 'заданий']).' ЕГЭ по теме' }}</b>
        <span class="lb-muted">
          @if($progress?->gold_at)
            Можно пройти ещё раз, уже без корма
          @elseif($progress?->read_at)
            От {{ config('library.final.pass') }}% баллов — золотой корешок и {{ config('library.final.corm') }} корма
          @else
            Откроется, когда прочитаешь все главы
          @endif
        </span>
      </div>
      @if($progress?->read_at)
        <form method="POST" action="{{ route('student.library.final', $book) }}">
          @csrf
          <button class="game-btn {{ $progress->gold_at ? '' : 'game-btn--main' }}">{{ $finalOpen ? 'Продолжить финал' : ($progress->gold_at ? 'Пройти ещё раз' : 'Начать финал') }}</button>
        </form>
      @endif
    </div>
  @endif

  @if($staff)
    <div class="lb-staff">
      <span class="lb-muted">{{ $book->isPublished() ? 'Книга открыта ученикам.' : 'Черновик: ученики эту книгу не видят.' }}</span>
      <a class="game-btn" href="{{ route('student.library.proof', $book) }}">Весь текст с ответами</a>
      @if(auth()->user()->isAdmin())
        <form method="POST" action="{{ route('student.library.publish', $book) }}">
          @csrf
          <button class="game-btn {{ $book->isPublished() ? '' : 'game-btn--yes' }}">{{ $book->isPublished() ? 'Скрыть от учеников' : 'Открыть ученикам' }}</button>
        </form>
      @endif
    </div>
  @endif
</div>
@endsection

@push('page-scripts')
<script>
(function () {
  var form = document.getElementById('lb-switch'), turn = 0;
  form.addEventListener('submit', function (e) {
    var button = e.submitter;
    if (!button || !window.fetch) return;
    e.preventDefault();
    if (form.dataset.level === button.value) return;
    var mine = ++turn, data = new FormData(form);
    data.set('level', button.value);
    form.dataset.level = button.value;
    form.querySelectorAll('button').forEach(function (b) { b.setAttribute('aria-pressed', b === button ? 'true' : 'false'); });
    fetch(form.action, { method: 'POST', body: data, credentials: 'same-origin' }).then(function (r) {
      if (!r.ok) throw new Error(r.status);
      return r.text();
    }).then(function (html) {
      if (mine !== turn) return;   // успели переключить ещё раз
      var page = new DOMParser().parseFromString(html, 'text/html');
      document.querySelectorAll('[data-live]').forEach(function (n) {
        var fresh = page.querySelector('[data-live="' + n.dataset.live + '"]');
        n.innerHTML = fresh.innerHTML;
        window.PTLibrary.animate(n, { y: 8 });
      });
    }).catch(function () { window.location.reload(); });
  });
})();
</script>
@endpush
