{{-- resources/views/student/library/review.blade.php
     Повторение: вопросы книг, где была ошибка и подошёл срок. После новой
     ошибки сразу показываем карточку с ответом. --}}
@extends('layouts.main')

@section('title', 'Повторить ошибки — Библиотека')
@section('back_url', route('student.library.index', ['subject' => $subject]))

@section('content')
@include('student.library.partials.styles')
<style>
  .lb-rev-top { display: flex; justify-content: space-between; gap: 12px; margin-bottom: 12px; }
  #lb-rev-next { width: 100%; min-height: 52px; margin-top: 16px; }
  #lb-rev .lb-card + .lb-card { margin-top: 14px; }
</style>
<div class="lb lb-mid">
  <div class="lb-rev-top lb-muted"><span id="lb-rev-book"></span><span id="lb-rev-count"></span></div>
  <div id="lb-rev" data-items="{{ json_encode($items, JSON_UNESCAPED_UNICODE) }}" aria-live="polite"></div>
  <button type="button" class="game-btn game-btn--main" id="lb-rev-next" hidden>Дальше</button>
</div>
@endsection

@push('page-scripts')
<script>
(function () {
  var L = window.PTLibrary, el = L.el;
  var box = document.getElementById('lb-rev'), next = document.getElementById('lb-rev-next');
  var items = JSON.parse(box.dataset.items), at = 0, right = 0;
  var home = @json(route('student.library.index', ['subject' => $subject]));

  function show() {
    box.textContent = '';
    next.hidden = true;
    window.scrollTo({ top: 0 });
    if (at >= items.length) { end(); return; }
    var item = items[at];
    document.getElementById('lb-rev-book').textContent = item.book;
    document.getElementById('lb-rev-count').textContent = (at + 1) + ' из ' + items.length;
    var node = L.question(item.check, function (ok) {
      if (ok) right++;
      else if (item.card) box.appendChild(L.card(item.card));
      L.post(item.url, { check: item.check.key, correct: ok }).catch(function () {});
      next.hidden = item.check.form === 'tf';   // там своё «Дальше»
    }, { next: function () { at++; show(); } });
    box.appendChild(node);
    L.animate(node, { x: 40 });
  }

  function end() {
    document.getElementById('lb-rev-book').textContent = '';
    document.getElementById('lb-rev-count').textContent = '';
    var text = !items.length ? 'На сегодня повторять нечего.'
      : 'Верно: ' + right + ' из ' + items.length + '.' + (right < items.length ? ' Остальные вернутся завтра.' : '');
    box.appendChild(el('article', { class: 'lb-card' }, [
      el('h2', { class: 'lb-title', text: items.length ? 'Повторили!' : 'Всё повторено' }),
      el('div', { class: 'lb-text', text: text }),
      el('a', { class: 'game-btn game-btn--main', style: 'margin-top:18px;width:100%', href: home, text: 'В библиотеку' })
    ]));
  }

  next.addEventListener('click', function () { at++; show(); });
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', show);
  else show();
})();
</script>
@endpush
