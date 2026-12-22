{{-- resources/views/student/library/bookmarks.blade.php
     Закладки: отмеченные карточки всех книг предмета. --}}
@extends('layouts.main')

@section('title', 'Закладки — Библиотека')
@section('back_url', route('student.library.index', ['subject' => $subject]))

@section('content')
@include('student.library.partials.styles')
<style>
  .lb-group { margin-top: 22px; }
  .lb-group h2.lb-group-title { margin: 0 0 10px; font-size: 18px; font-weight: 600; }
  .lb-marked { margin-bottom: 12px; }
  .lb-marked .game-btn { margin-top: 14px; min-height: 40px; font-size: 14px; }
</style>
<div class="lb lb-mid">
  <h1 class="lb-h1">Закладки</h1>
  <div id="lb-marks" data-groups="{{ json_encode($groups, JSON_UNESCAPED_UNICODE) }}"></div>
  @if($groups === [])
    <p class="lb-muted">Закладок пока нет. Флажок — в углу карточки.</p>
  @endif
</div>
@endsection

@push('page-scripts')
<script>
(function () {
  var L = window.PTLibrary, el = L.el, root = document.getElementById('lb-marks');
  JSON.parse(root.dataset.groups).forEach(function (g) {
    var section = el('section', { class: 'lb-group' }, [el('h2', { class: 'lb-group-title', text: g.title })]);
    g.cards.forEach(function (step) {
      var wrap = el('div', { class: 'lb-marked' });
      var card = L.card(step);
      var btn = el('button', { type: 'button', class: 'game-btn', text: 'Убрать закладку' });
      btn.addEventListener('click', function () {
        btn.disabled = true;
        L.post(g.url, { card: step.key, on: false }).then(function () {
          wrap.remove();
          if (!section.querySelector('.lb-marked')) section.remove();
        }).catch(function () { btn.disabled = false; });
      });
      card.querySelector('.lb-body').appendChild(btn);
      wrap.appendChild(card);
      section.appendChild(wrap);
    });
    root.appendChild(section);
  });
})();
</script>
@endpush
