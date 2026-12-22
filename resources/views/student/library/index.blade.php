{{-- resources/views/student/library/index.blade.php
     Библиотека: шкаф предмета — полки-разделы с книгами. Данные — Library::shelf(). --}}
@extends('layouts.main')

@section('title', 'Библиотека — Школа Полтавского')
@section('back_url', route('student.dashboard'))

@section('content')
@include('student.library.partials.styles')
<style>
  .lb-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
  .lb-tabs { display: flex; gap: 4px; padding: 4px; border-radius: 14px; background: rgb(var(--d-gray-100, 235 242 247)); }
  .lb-tabs a { display: flex; align-items: center; justify-content: center; min-height: 40px; padding: 0 16px; border-radius: 11px; font-size: 15px; text-decoration: none; color: rgb(var(--d-gray-600, 72 92 106)); }
  .lb-tabs a[aria-current] { background: rgb(var(--d-surface, 255 255 255)); color: rgb(var(--d-gray-900, 15 30 41)); font-weight: 600; box-shadow: 0 1px 3px rgba(15, 30, 41, .12); }
  .lb-doings { display: grid; grid-template-columns: repeat(auto-fit, minmax(270px, 1fr)); gap: 12px; margin-bottom: 18px; }
  .lb-doing { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 14px 14px 14px 18px; border-radius: 18px; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 220 234 243)); }
  .lb-doing b { display: block; font-weight: 600; font-size: 16px; }
  .lb-doing .game-btn { flex: none; }

  /* Шкаф: каждая полка — раздел, под книгами доска. */
  .lb-case { padding: 18px 18px 4px; border-radius: 22px; background: linear-gradient(180deg, #8A5E3B, #6E482B); box-shadow: inset 0 0 0 6px rgba(0, 0, 0, .12), 0 12px 32px rgba(15, 30, 41, .16); }
  .theme-dark .lb-case { background: linear-gradient(180deg, #3D2C20, #2E2118); }
  .lb-shelf { margin-bottom: 20px; }
  .lb-shelf h2 { margin: 0 0 10px; font-size: 17px; font-weight: 600; color: #FFF6E6; }
  .lb-books { display: grid; grid-template-columns: repeat(6, 1fr); gap: 16px 14px; padding: 14px 14px 0; border-radius: 10px 10px 0 0; background: rgba(0, 0, 0, .2); }
  .lb-plank { height: 12px; border-radius: 0 0 6px 6px; background: linear-gradient(180deg, #B98656, #94643C); box-shadow: 0 6px 10px rgba(0, 0, 0, .25); }
  .theme-dark .lb-plank { background: linear-gradient(180deg, #5C432F, #463222); }
  .lb-books .lb-cover { transition: transform .18s ease; }
  @media (hover: hover) { .lb-books .lb-cover:hover { transform: translateY(-6px); } }
  .lb-books .lb-cover:focus-visible { outline-color: #fff; }
  .lb-cover-foot { display: flex; align-items: flex-end; justify-content: space-between; gap: 6px; }
  .lb-cover-state { font-size: 13px; font-weight: 600; padding: 2px 7px; border-radius: 7px; background: rgba(0, 0, 0, .35); white-space: nowrap; }
  .lb-cover-bar { position: absolute; left: 9px; right: 0; bottom: 0; height: 5px; background: rgba(0, 0, 0, .28); }
  .lb-cover-bar i { display: block; height: 100%; background: #fff; }
  @media (max-width: 1023px) { .lb-books { grid-template-columns: repeat(4, 1fr); } }
  @media (max-width: 639px) {
    .lb-tabs { width: 100%; }
    .lb-tabs a { flex: 1; padding: 0 8px; }
    .lb-case { padding: 14px 12px 2px; }
    .lb-books { grid-template-columns: repeat(2, 1fr); gap: 12px; padding: 12px 12px 0; }
  }
</style>

<div class="lb">
  <div class="lb-head">
    <h1 class="lb-h1">Библиотека</h1>
    @if(count($subjects) > 1)
      <nav class="lb-tabs" aria-label="Предмет">
        @foreach($subjects as $s)
          <a href="{{ route('student.library.index', ['subject' => $s]) }}" @if($s === $subject) aria-current="page" @endif>{{ config("library.subjects.{$s}.title") }}</a>
        @endforeach
      </nav>
    @endif
  </div>

  @if($shelf['last'] || $shelf['due'] || $shelf['bookmarks'])
    <div class="lb-doings">
      @if($shelf['last'])
        <div class="lb-doing">
          <div><b>{{ $shelf['last']['book']->title }}</b><span class="lb-muted">{{ $shelf['last']['chapter']['title'] }}</span></div>
          <a class="game-btn game-btn--main" href="{{ route('student.library.chapter', [$shelf['last']['book'], $shelf['last']['chapter']['key']]) }}">Читать</a>
        </div>
      @endif
      @if($shelf['due'])
        <div class="lb-doing">
          <div><b>Повторить ошибки</b><span class="lb-muted">{{ \App\Support\Text::plural($shelf['due'], ['вопрос', 'вопроса', 'вопросов']) }} на сегодня</span></div>
          <a class="game-btn game-btn--main" href="{{ route('student.library.review', ['subject' => $subject]) }}">Повторить</a>
        </div>
      @endif
      @if($shelf['bookmarks'])
        <div class="lb-doing">
          <div><b>Закладки</b><span class="lb-muted">{{ \App\Support\Text::plural($shelf['bookmarks'], ['карточка', 'карточки', 'карточек']) }}</span></div>
          <a class="game-btn" href="{{ route('student.library.bookmarks', ['subject' => $subject]) }}">Открыть</a>
        </div>
      @endif
    </div>
  @endif

  <div class="lb-case">
    @foreach($shelf['sections'] as $section)
      <section class="lb-shelf" style="--c1: {{ $section['cover'][0] }}; --c2: {{ $section['cover'][1] }}">
        <h2>{{ $section['title'] }}</h2>
        <div class="lb-books">
          @foreach($section['books'] as $item)
            @php
              $state = match (true) {
                  ! $item['book']->isPublished() => 'Черновик',
                  $item['gold'] => '★ Сдана',
                  $item['read'] => 'Прочитана',
                  $item['percent'] > 0 => $item['percent'].'%',
                  default => null,
              };
            @endphp
            <a class="lb-cover {{ $item['gold'] ? 'is-gold' : '' }}" href="{{ route('student.library.book', $item['book']) }}" lang="ru">
              <span class="lb-cover-title">{{ $item['book']->title }}</span>
              <span class="lb-cover-foot">
                <span>@if($state)<span class="lb-cover-state">{{ $state }}</span>@endif</span>
                <span class="lb-cover-emoji" aria-hidden="true">{{ $item['book']->emoji }}</span>
              </span>
              @if($item['percent'] > 0 && ! $item['read'])<span class="lb-cover-bar" aria-hidden="true"><i style="width: {{ $item['percent'] }}%"></i></span>@endif
            </a>
          @endforeach
        </div>
        <div class="lb-plank" aria-hidden="true"></div>
      </section>
    @endforeach
  </div>
</div>
@endsection
