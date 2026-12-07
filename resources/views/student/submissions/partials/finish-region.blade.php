{{-- resources/views/student/submissions/partials/finish-region.blade.php
     Содержимое #wizard-app для обзора перед отправкой. Рендерится и как часть
     полной страницы (finish.blade.php), и как htmx-фрагмент (без layout). --}}
@php
  // Пробник: до отправки всей работы результат автопроверки не показываем
  // (см. SubmissionController::check() и question-region.blade.php) — иначе
  // этот экран обзора сам выдал бы, где ответ неверный.
  $isMock = ($homework->type ?? null) === 'mock';

  $statusOf = function ($t) use ($answers, $perTask, $isMock) {
    if (!array_key_exists($t->id, $answers)) return 'unanswered';
    if (!$t->isAutoGradable() || $isMock) return 'saved';
    return $perTask[$t->id]['status'] ?? 'saved';
  };

  $labels = [
    'unanswered' => 'Не отвечен',
    'saved'      => $isMock ? 'Отвечен' : 'Сохранён (на проверке куратора)',
    'ok'         => 'Верно',
    'partial'    => 'Частично верно',
    'fail'       => 'Неверно',
  ];

  $badgeClasses = [
    'unanswered' => 'bg-zinc-100 text-zinc-600',
    'saved'      => 'bg-blue-50 text-blue-700',
    'ok'         => 'bg-emerald-50 text-emerald-700',
    'partial'    => 'bg-amber-50 text-amber-700',
    'fail'       => 'bg-rose-50 text-rose-700',
  ];
@endphp

<div class="max-w-3xl mx-auto px-3 sm:px-4 py-5 sm:py-6">
  <div class="flex items-start justify-between gap-3 flex-wrap mb-2">
    <h1 class="sans-medium text-xl sm:text-2xl text-zinc-900">{{ $homework->title ?? 'Домашнее задание' }}</h1>
    @if(!empty($expiresAt))
      @include('components.mock-timer', ['expiresAt' => $expiresAt])
    @endif
  </div>
  <p class="text-sm text-zinc-500 mb-6">Проверьте ответы перед отправкой. Пока работа не отправлена, можно вернуться к любому вопросу.</p>

  @if (!empty($error))
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 text-red-800 px-3 py-2 text-sm">
      {{ $error }}
    </div>
  @endif

  @if ($errors->any())
    <div class="mb-5 rounded-xl border border-red-200 bg-red-50 text-red-800 px-3 py-2 text-sm">
      <ul class="list-disc list-inside">
        @foreach ($errors->all() as $err)
          <li>{{ $err }}</li>
        @endforeach
      </ul>
    </div>
  @endif

  <div class="rounded-2xl border border-gray-200 bg-surface card-surface divide-y">
    @php $carriedCount = 0; @endphp
    @foreach($tasks as $i => $t)
      @php
        // «Перерешать ошибки»: перенесённые задания не перечисляем — их не
        // решали в этой попытке, достаточно сводной строки ниже.
        if (!empty($perTask[$t->id]['carried'])) { $carriedCount++; continue; }
        $st = $statusOf($t);
      @endphp
      <a href="{{ route('student.submissions.question', [$submission, $i + 1]) }}"
         hx-get="{{ route('student.submissions.question', [$submission, $i + 1]) }}"
         hx-target="#wizard-app"
         hx-swap="innerHTML"
         hx-push-url="true"
         hx-disabled-elt="this"
         class="relative flex items-center justify-between px-4 py-3 hover:bg-gray-50">
        <span class="btn-label text-sm sm:text-base text-zinc-800">Вопрос {{ $i + 1 }}</span>
        <span class="btn-spinner">
          <svg class="animate-spin h-4 w-4 text-gray-500" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
          </svg>
        </span>
        <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-medium {{ $badgeClasses[$st] }}">
          {{ $labels[$st] }}
        </span>
      </a>
    @endforeach
    @if($carriedCount > 0)
      <div class="px-4 py-3 text-sm text-zinc-500">
        Ещё {{ \App\Support\Text::plural($carriedCount, ['задание', 'задания', 'заданий']) }} — засчитаны из прошлой попытки.
      </div>
    @endif
  </div>

  <div class="mt-8">
    @if(!$allAnswered)
      <p class="text-sm text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3 py-2 mb-4 inline-block">
        Вопросы без ответа будут засчитаны как 0 баллов
      </p>
    @endif
    <form method="POST" action="{{ route('student.submissions.finish.submit', $submission) }}"
          hx-post="{{ route('student.submissions.finish.submit', $submission) }}"
          hx-target="#wizard-app"
          hx-swap="innerHTML"
          hx-disabled-elt="find button[type=submit]">
      @csrf
      <button type="submit" class="relative inline-flex items-center justify-center px-5 py-3 rounded-xl bg-blue-600 text-white hover:bg-blue-700 text-sm sm:text-base">
        <span class="btn-label">Завершить и отправить работу</span>
        <span class="btn-spinner">
          <svg class="animate-spin h-4 w-4" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path>
          </svg>
        </span>
      </button>
    </form>
  </div>
</div>
