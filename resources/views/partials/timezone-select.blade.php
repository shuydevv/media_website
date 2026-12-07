{{-- Выбор часового пояса (только РФ, App\Support\UserTimezone).
     $selected — текущее значение; $autodetect — подставить пояс браузера,
     если ученик его ещё не выбирал (регистрация): браузерный пояс сводится к
     нашему по смещению от UTC (Asia/Krasnoyarsk → Asia/Novosibirsk, оба +7). --}}
@php
  $tzSelectId = $id ?? 'timezone-select';
  // 'UTC'/пусто/чужой пояс в базе — показываем Москву (UserTimezone::normalize)
  $tzSelected = old('timezone', \App\Support\UserTimezone::normalize($selected ?? null));
@endphp
<select name="timezone" id="{{ $tzSelectId }}" class="{{ $class ?? 'mt-1 w-full border rounded-lg px-3 py-2 input-focus bg-surface' }}">
  @foreach (\App\Support\UserTimezone::ids() as $tzId)
    <option value="{{ $tzId }}" @selected($tzSelected === $tzId)>{{ \App\Support\UserTimezone::label($tzId) }}</option>
  @endforeach
</select>
@if (!empty($autodetect) && !old('timezone'))
  <script>
    (function () {
      var map = @json(\App\Support\UserTimezone::offsetMap());
      var tz = map[String(-new Date().getTimezoneOffset())];
      var el = document.getElementById(@json($tzSelectId));
      if (tz && el) el.value = tz;
    })();
  </script>
@endif
