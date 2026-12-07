@extends('layouts.main')

@section('title', $lesson->title.' — Школа Полтавского')

@section('back_url', route('student.courses.show', $course))

@section('content')
<div class="max-w-6xl mx-auto md:px-6 px-4 py-6">
  <h1 class="sans-medium text-xl md:text-3xl mt-6 mb-3 text-zinc-900">{{ $lesson->title }}</h1>
  @if($lesson->description)
    <p class="mt-2 mb-6 md:mb-12 text-zinc-700 text-sm md:text-lg">{{ $lesson->description }}</p>
  @endif

  @if ($lesson->recording_link || $lesson->meet_link || $lesson->short_class)
    @include('partials.video-dim-toggle')
  @endif

  @if ($lesson->recording_link)
  <div class="inline-block py-2 px-4 md:py-4 md:px-5 rounded-2xl text-base md:text-xl mb-4 bg-blue-50 border border-blue-200 text-blue-900"><x-icon name="video-recorder" class="inline-block relative bottom-0.5 mr-2 w-5 h-5" />Запись трансляции</div>
  @if ($chatReplay)
    {{-- Чат эфира в записи: сообщения появляются по времени видео. --}}
    <div class="lc-layout">
      <div>
        <div class="lc-video border-4 border-blue-100 rounded-xl" style="position: relative; padding-top: 56.25%; width: 100%">@include('student.lessons.partials.kinescope-player', ['videoId' => $lesson->recording_link, 'kind' => 'recording'])</div>
      </div>
      <div>@include('live-chat.panel', ['config' => $chatReplay])</div>
    </div>
  @else
  <div class="border-4 border-blue-100 rounded-xl" style="position: relative; padding-top: 56.25%; width: 100%">@include('student.lessons.partials.kinescope-player', ['videoId' => $lesson->recording_link, 'kind' => 'recording'])</div>
  @endif
  @endif

  @if ($lesson->short_class)
  <div class="inline-block py-2 px-4 md:py-4 md:px-5 rounded-2xl text-base md:text-xl mb-4 mt-8 md:mt-12 bg-blue-50 border border-blue-200 text-blue-900"><x-icon name="video-recorder" class="inline-block relative bottom-0.5 mr-2 w-5 h-5" />"Сок" — Выжимка урока</div>
  <div class="border-4 border-blue-100 rounded-xl" style="position: relative; padding-top: 56.25%; width: 100%">@include('student.lessons.partials.kinescope-player', ['videoId' => $lesson->short_class, 'kind' => 'short'])</div>
  @endif

  {{-- Здесь позже добавим материалы и домашку --}}
</div>

  @if ($lesson->meet_link)
  {{-- Чат у плеера эфира: во время эфира — живой; после эфира без отдельной
       записи — по времени видео (в плеере эфира Kinescope проигрывает запись). --}}
  @php $chatSide = $chatLive ?: ($lesson->recording_link ? null : $chatReplay); @endphp
  {{-- С нашим чатом — видео и чат во всю ширину экрана (.lc-layout, public/css/live-chat.css). --}}
  <div class="{{ $chatSide ? 'lc-layout px-3 md:px-4 mb-6' : 'grid grid-cols-1 md:grid-cols-7 gap-4 md:px-12 px-4 mb-6' }}">
   
    {{-- Чат уже в записи выше — здесь только плеер эфира на всю ширину. --}}
    <div class="{{ $chatSide ? '' : 'md:col-span-5' }}" @if ($chatEnabled && !$chatSide) style="grid-column: 1 / -1" @endif>
      <div class="">
        <div class="lc-video border-4 rounded-2xl border-blue-200" style="position: relative; padding-top: 56.25%; width: 100%">@include('student.lessons.partials.kinescope-player', ['videoId' => $lesson->meet_link, 'kind' => 'live'])</div>

      </div>
    </div>

    @if ($chatSide)
    <div>@include('live-chat.panel', ['config' => $chatSide])</div>
    @elseif (!$chatEnabled)
    {{-- Чат Kinescope: у старых уроков (lessons.live_chat = false) или LIVE_CHAT_ENABLED=false --}}
    <div class="md:col-span-2">
      <iframe src="https://kinescope.io/chat/{{$lesson->meet_link}}"
              allow="fullscreen"
              frameborder="0"
              allowfullscreen
              class="w-full h-full min-h-[400px] md:min-h-full"></iframe>
    </div>
    @endif
  </div>
  @endif

  <div class="max-w-6xl mx-auto mt-8 mb-10 md:mt-12 md:mb-16 px-4 md:px-6 flex flex-col md:flex-row gap-4 md:gap-6">
  {{-- Конспект --}}
  <x-ui.card tone="blue" class="flex-1 flex flex-col sm:flex-row items-center gap-3 sm:gap-6">
    <img
      class="w-28 h-28 sm:w-36 sm:h-36 lg:w-48 lg:h-48 -scale-x-100 {{ $lesson->notes_link ? '' : 'opacity-40' }}"
      src="{{ asset('img/hand-holding-notes.webp') }}"
      alt="Иконка конспекта"
    >
    <div class="flex-1 text-center sm:text-left">
      <h3 class="text-lg sm:text-2xl font-medium text-blue-900 mb-2 sm:mb-4">
        {{ $lesson->notes_link ? 'Конспект урока' : 'Конспекта нет' }}
      </h3>

      @if ($lesson->notes_link)
        {{-- Через наш роут, а не напрямую: он фиксирует факт открытия
             конспекта для отчёта по ученику и сразу перенаправляет на файл. --}}
        <x-ui.button href="{{ route('student.lessons.notes', $lesson) }}" class="w-full sm:w-auto">
          Скачать конспект
        </x-ui.button>
      @else
        <p class="block w-full text-center px-4 py-3 md:px-6 md:py-4 text-sm md:text-base tracking-wide font-medium rounded-xl border-2 bg-blue-50 border-zinc-300 text-zinc-400">
          Скачивать нечего
        </p>
      @endif
    </div>
  </x-ui.card>

  {{-- Домашка --}}
  <x-ui.card tone="blue" class="flex-1 flex flex-col sm:flex-row items-center gap-3 sm:gap-6">
    <img
      class="w-28 h-28 sm:w-36 sm:h-36 lg:w-48 lg:h-48 -scale-x-100 {{ ($lesson->homework && !$homeworkUpcoming) ? '' : 'opacity-40' }}"
      src="{{ asset('img/homework-icon.webp') }}"
      alt="Иконка домашнего задания"
    >
    <div class="flex-1 text-center sm:text-left">
      @if ($lesson->homework)
        @if($homeworkUpcoming)
          {{-- Домашка привязана к этому уроку, но сам урок ещё не наступил —
               выглядит так же "неактивно", как и полное отсутствие домашки
               выше, без кликабельной кнопки. --}}
          <h3 class="text-lg sm:text-2xl font-medium text-blue-900 mb-2 sm:mb-3">ДЗ откроется позже</h3>
          <p class="text-sm md:text-base text-blue-900/80">Домашнее задание станет доступно после урока</p>
        @else
          <h3 class="text-lg sm:text-2xl font-medium text-blue-900 mb-2 sm:mb-4">Домашнее задание</h3>

          @if(!empty($mySubmission))
            {{-- Есть завершённая попытка → показываем результаты --}}
            <x-ui.button href="{{ route('student.submissions.show', $mySubmission) }}" class="w-full sm:w-auto">
              Смотреть результаты
            </x-ui.button>
          @else
            {{-- Нет завершённых попыток (в т.ч. если есть незаконченная —
                 create() сам продолжит её с того же места) → на сдачу --}}
            <x-ui.button href="{{ route('student.submissions.create', $lesson->homework) }}" class="w-full sm:w-auto">
              Перейти к домашке
            </x-ui.button>
          @endif
        @endif
      @else
        <h3 class="text-lg sm:text-2xl font-medium text-blue-900 mb-2 sm:mb-3">Домашнего задания пока нет</h3>
        <p class="text-sm md:text-base text-blue-900/80">Возможно, оно будет позже. А может и не будет</p>
      @endif
    </div>
  </x-ui.card>
</div>

@include('student.lessons.partials.watch-tracker')

@endsection
