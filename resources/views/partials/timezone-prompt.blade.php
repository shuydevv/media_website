{{-- Один раз спросить ученика о часовом поясе (тех, кто зарегистрировался до
     появления выбора: у них стоит Москва по умолчанию). Пока
     users.timezone_confirmed_at пуст, браузер сверяет свой пояс с сохранённым:
       — совпал → молча подтверждаем, окно не нужно;
       — пояс браузера не из РФ → ничего не делаем (выбрать можно в профиле);
       — другой пояс РФ → окно «показывать время по вашему поясу?».
     Любой ответ пишет timezone_confirmed_at (ProfileController::confirmTimezone),
     больше окно не появляется. Не показываем демо-ученику и админу «под учеником». --}}
@php
  $tzUser = auth()->user();
  $tzShow = $tzUser
      && $tzUser->isStudent()
      && !$tzUser->is_demo
      && !$tzUser->timezone_confirmed_at
      && !session('impersonator_id')
      && request()->routeIs('student.*');
@endphp
@if ($tzShow)
  @php
    $tzCurrent = \App\Support\UserTimezone::for($tzUser);
    $tzLabels = collect(\App\Support\UserTimezone::ids())
        ->mapWithKeys(fn ($id) => [$id => \App\Support\UserTimezone::shortLabel($id)]);
  @endphp
  <div id="tz-prompt" class="fixed inset-0 z-50 hidden items-center justify-center bg-black/40 p-4"
       role="dialog" aria-modal="true" aria-labelledby="tz-prompt-title">
    <div class="bg-surface rounded-2xl p-5 sm:p-6 max-w-sm w-full shadow-xl text-left">
      <div id="tz-prompt-title" class="sans-medium text-lg text-zinc-900 mb-2">
        Ваш часовой пояс — <span data-tz-browser-label></span>?
      </div>
      <p class="text-sm text-zinc-600 mb-5">
        Сейчас время уроков и сроки домашек показываются по часовому поясу
        <span class="whitespace-nowrap">{{ $tzLabels[$tzCurrent] ?? \App\Support\UserTimezone::shortLabel($tzCurrent) }}</span>.
        Поменять его можно в любой момент в профиле.
      </p>
      <div class="flex flex-col gap-3">
        <button type="button" data-tz-answer="browser"
                class="w-full px-4 py-2 rounded-xl bg-blue-600 text-white hover:bg-blue-700 text-sm sm:text-base">
          Да, показывать по моему времени
        </button>
        <button type="button" data-tz-answer="current"
                class="w-full px-4 py-2 rounded-xl border border-zinc-300 text-zinc-700 hover:bg-zinc-50 text-sm sm:text-base">
          Нет, оставить как есть
        </button>
      </div>
    </div>
  </div>
  <script>
    (function () {
      var map = @json(\App\Support\UserTimezone::offsetMap());
      var labels = @json($tzLabels);
      var current = @json($tzCurrent);
      var url = @json(route('student.profile.timezone.confirm'));
      var browser = map[String(-new Date().getTimezoneOffset())];
      var box = document.getElementById('tz-prompt');

      function save(tz) {
        var token = document.querySelector('meta[name="csrf-token"]');
        return fetch(url, {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'Accept': 'application/json',
            'X-CSRF-TOKEN': token ? token.content : ''
          },
          body: JSON.stringify({ timezone: tz })
        });
      }

      if (!browser) return;                 // не РФ — не спрашиваем
      if (browser === current) { save(current).catch(function () {}); return; }

      box.querySelector('[data-tz-browser-label]').textContent = labels[browser] || browser;
      box.classList.remove('hidden');
      box.classList.add('flex');

      box.querySelectorAll('[data-tz-answer]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          var tz = btn.dataset.tzAnswer === 'browser' ? browser : current;
          box.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
          save(tz).then(function () {
            // Время на странице посчитано сервером в старом поясе — перерисуем.
            if (tz !== current) { window.location.reload(); return; }
            box.remove();
          }).catch(function () { box.remove(); });
        });
      });
    })();
  </script>
@endif
