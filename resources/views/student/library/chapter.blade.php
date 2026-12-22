{{-- resources/views/student/library/chapter.blade.php
     Чтение главы: карточки и вопросы по одному, как истории. Дальше — кнопка,
     стрелки на клавиатуре или свайп. Карточки рисует public/js/library.js. --}}
@extends('layouts.main')

@section('title', $boot['title'].' — Библиотека')
@section('back_url', $boot['bookUrl'])

@section('content')
@include('student.library.partials.styles')
<style>
  /* Меню сайта тут нет: оно закрывало «Дальше». Выход — стрелка в шапке. */
  #student-bottom-nav, #student-bottom-nav-reveal { display: none !important; }
  .lb-read { max-width: 1040px; padding-top: 12px; padding-bottom: 40px; }
  .lb-read-top { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; }
  .lb-where { margin-bottom: -2px; }
  /* Полоска: синее — до текущей карточки, голубое — докуда уже доходил. */
  .lb-segs { flex: 1; display: flex; }
  .lb-segs button { flex: 1; height: 32px; padding: 0 1.5px; border: 0; background: none; cursor: pointer; }
  .lb-segs button:disabled { cursor: default; }
  .lb-segs button::after { content: ''; display: block; height: 6px; border-radius: 3px; background: rgb(var(--d-gray-300, 203 216 225)); }
  .lb-segs .is-far::after { background: rgb(var(--d-blue-300, 147 197 253)); }
  .lb-segs .is-on::after { background: rgb(var(--d-blue-600, 37 99 235)); }
  .lb-segs .is-now::after { height: 10px; margin: -2px 0; border-radius: 5px; }
  .lb-mark { flex: none; min-width: 44px; height: 44px; padding: 0; border: 0; border-radius: 12px; background: none; color: rgb(var(--d-gray-500, 101 123 139)); cursor: pointer; display: grid; place-items: center; }
  .lb-mark svg { width: 24px; height: 24px; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linejoin: round; }
  .lb-mark.is-on { color: rgb(var(--d-amber-700, 180 83 9)); }
  .lb-mark.is-on svg { fill: currentColor; }
  .lb-mark.is-off { visibility: hidden; }
  .lb-stage { touch-action: pan-y; }
  /* На ПК «Дальше» внутри карточки, слева внизу; на телефоне — под ней. Поверх страницы не висит; на вопросе её нет до ответа. */
  .lb-nav { display: flex; margin-top: 14px; }
  .lb-card .lb-nav { margin-top: 6px; }
  .lb-card.lb-kind-check .lb-nav { margin-top: 18px; }
  .lb-nav .game-btn { min-width: 200px; min-height: 48px; font-size: 16px; }
  @media (max-width: 560px) { .lb-nav .game-btn { width: 100%; } }
  .lb-back { flex: none; width: 40px; height: 44px; margin-left: -10px; padding: 0; border: 0; border-radius: 12px; background: none; color: inherit; font-size: 22px; line-height: 1; cursor: pointer; }
  .lb-back:disabled { opacity: .3; cursor: default; }
  .lb-reread { display: block; margin-top: 10px; padding: 6px 0; border: 0; background: none; font: inherit; font-size: 16px; color: rgb(var(--d-blue-700, 29 78 216)); text-decoration: underline; text-underline-offset: 3px; cursor: pointer; }
  .lb-end { max-width: 560px; margin: 0 auto; text-align: center; padding: 34px 20px; }
  .lb-end-emoji { font-size: 60px; line-height: 1; margin-bottom: 12px; }
  .lb-end-actions { display: grid; gap: 10px; margin-top: 20px; }
  .lb-end-actions form, .lb-end-actions .game-btn { width: 100%; }
</style>

<div class="lb lb-read" id="lb-read" data-boot="{{ json_encode($boot, JSON_UNESCAPED_UNICODE) }}">
  <div class="lb-where lb-muted">Глава {{ $boot['number'] }}. {{ $boot['title'] }}</div>
  <div class="lb-read-top">
    <button type="button" class="lb-back" id="lb-back" aria-label="Предыдущая карточка" title="Предыдущая карточка">←</button>
    <div class="lb-segs" id="lb-segs"></div>
    <button type="button" class="lb-mark" id="lb-mark" aria-pressed="false" aria-label="Закладка" title="Закладка">
      <svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17l-6-4.5L6 21z"/></svg>
    </button>
  </div>
  <div class="lb-stage" id="lb-stage" aria-live="polite"></div>
  <div class="lb-nav" id="lb-nav">
    <button type="button" class="game-btn game-btn--main" id="lb-next">Дальше</button>
  </div>
</div>
@endsection

@push('page-scripts')
<script>
(function () {
  var root = document.getElementById('lb-read');
  var boot = JSON.parse(root.dataset.boot);
  var L = window.PTLibrary, el = L.el;
  var stage = document.getElementById('lb-stage'), segs = document.getElementById('lb-segs');
  var nav = document.getElementById('lb-nav'), back = document.getElementById('lb-back'), next = document.getElementById('lb-next');
  var mark = document.getElementById('lb-mark');
  var steps = boot.steps, total = steps.length;
  var at = Math.min(boot.step, total - 1);
  var far = Math.max(at, boot.far);   // докуда доходил: назад листают, а это место видно
  var answered = {};       // ключ вопроса → верно ли с первого раза
  var locked = false;      // вопрос на экране, ответа ещё нет
  var said = false;        // на вопрос на экране ответили
  var wide = window.matchMedia('(min-width: 900px)');
  var returnTo = null;     // ушли с вопроса перечитать карточку
  var marks = {}, timer = null, ended = false;
  boot.bookmarks.forEach(function (k) { marks[k] = true; });
  steps.forEach(function (s, i) {
    var b = el('button', { type: 'button', 'aria-label': (i + 1) + ' из ' + total + ': ' + (s.title || 'вопрос'), title: s.title || 'Вопрос' });
    b.addEventListener('click', function () {
      if (i === at || i > far) return;
      var dir = i > at ? 1 : -1;
      at = i; returnTo = null; save(); show(dir);
    });
    segs.appendChild(b);
  });

  // Место в главе не стоит ошибки на экране: не сохранилось — продолжит чуть раньше.
  function save() {
    clearTimeout(timer);
    timer = setTimeout(flush, 500);
  }
  function flush() {
    if (!timer || ended) return;
    clearTimeout(timer);
    timer = null;
    L.post(boot.stepUrl, { step: steps[at].key }).catch(function () {});
  }
  window.addEventListener('pagehide', flush);

  function label() {
    if (returnTo !== null && at !== returnTo) next.textContent = 'Вернуться к вопросу';
    else next.textContent = at === total - 1 ? 'Закончить главу' : 'Дальше';
    // Пройденный раньше вопрос можно пропустить, но ссылкой: рядом со своей
    // кнопкой вопроса («Проверить») вторая такая же сбивает с толку.
    var asks = steps[at].kind === 'check', skip = !locked && asks && !said;
    if (skip) next.textContent = 'Пропустить вопрос';
    next.className = skip ? 'lb-reread' : 'game-btn game-btn--main';
    next.disabled = false;
    // У «верно — неверно» после ответа своё «Дальше», рядом с акулой.
    next.hidden = locked || (said && steps[at].form === 'tf');
    back.disabled = at === 0;
  }

  // Кнопка: ПК — в карточке под текстом, телефон — под карточкой.
  function place(node) {
    if (wide.matches) (node.querySelector('.lb-body') || node).appendChild(nav);
    else root.appendChild(nav);
  }
  wide.addEventListener('change', function () { if (!ended && stage.firstChild) place(stage.firstChild); });

  function show(dir) {
    var step = steps[at];
    var isQuestion = step.kind === 'check';
    far = Math.max(far, at);
    var node, focused = document.activeElement === next;
    root.appendChild(nav);
    stage.textContent = '';
    locked = said = false;

    if (isQuestion) {
      // Вопрос, который уже прошли раньше, дорогу не закрывает.
      locked = !(step.key in answered) && at >= far && boot.far <= at;
      node = L.question(step, function (ok) {
        if (!(step.key in answered)) {
          L.post(boot.checkUrl, { check: step.key, correct: ok }).catch(function () {});
        }
        if (!(step.key in answered)) answered[step.key] = ok;
        locked = false;
        said = true;
        if (!ok) {
          var again = el('button', { type: 'button', class: 'lb-reread', text: 'Перечитать карточку' });
          again.addEventListener('click', function () {
            returnTo = at;
            at = steps.findIndex(function (s) { return s.key === step.card; });
            show(-1);
          });
          // Карточка может быть в другой главе — тогда хватит пояснения.
          if (steps.some(function (s) { return s.key === step.card; })) {
            var box = node.querySelector('.lb-after');
            box.appendChild(again);
          }
        }
        label();
        if (step.form !== 'tf') nav.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }, { next: function () { go(1); }, lastLabel: at === total - 1 ? 'Закончить главу' : 'Дальше' });
    } else {
      node = L.card(step);
    }
    stage.appendChild(node);
    place(node);
    if (focused) next.focus({ preventScroll: true });
    if (step.form !== 'tf') L.animate(node, { x: 40 * (dir || 1) });

    Array.prototype.forEach.call(segs.children, function (s, i) {
      s.className = i <= at ? 'is-on' + (i === at ? ' is-now' : '') : i <= far ? 'is-far' : '';
      s.disabled = i > far;
      if (i === at) s.setAttribute('aria-current', 'step'); else s.removeAttribute('aria-current');
    });
    mark.classList.toggle('is-off', isQuestion);
    paintMark();
    label();
    window.scrollTo({ top: 0 });
  }

  function paintMark() {
    var on = !!marks[steps[at].key];
    mark.classList.toggle('is-on', on);
    mark.setAttribute('aria-pressed', on ? 'true' : 'false');
  }
  mark.addEventListener('click', function () {
    var key = steps[at].key, on = !marks[key];
    marks[key] = on;
    paintMark();
    L.post(boot.bookmarkUrl, { card: key, on: on }).catch(function () { marks[key] = !on; paintMark(); });
  });

  function go(dir) {
    if (ended) return;
    if (dir > 0) {
      if (locked) return;
      if (returnTo !== null && at !== returnTo) { at = returnTo; returnTo = null; show(1); return; }
      if (at === total - 1) { finish(); return; }
      at++;
    } else {
      if (at === 0) return;
      at--;
    }
    returnTo = null;
    save();
    show(dir);
  }
  next.addEventListener('click', function () { go(1); });
  back.addEventListener('click', function () { go(-1); });
  document.addEventListener('keydown', function (e) {
    if (e.defaultPrevented || e.ctrlKey || e.metaKey || e.altKey) return;
    if (e.key === 'ArrowRight') go(1);
    if (e.key === 'ArrowLeft') go(-1);
  });
  var x0 = null, y0 = null;
  stage.addEventListener('touchstart', function (e) { if (e.target.closest('[data-noswipe]')) return; x0 = e.touches[0].clientX; y0 = e.touches[0].clientY; }, { passive: true });
  stage.addEventListener('touchend', function (e) {
    if (x0 === null) return;
    var dx = e.changedTouches[0].clientX - x0, dy = e.changedTouches[0].clientY - y0;
    x0 = null;
    if (Math.abs(dx) > 60 && Math.abs(dx) > 2 * Math.abs(dy)) go(dx < 0 ? 1 : -1);
  }, { passive: true });

  // Финал откроется, только когда сервер узнает о последней главе, —
  // поэтому конец главы ждёт ответа.
  function finish() {
    clearTimeout(timer);
    timer = null;
    next.disabled = true;
    next.textContent = 'Сохраняем…';
    L.post(boot.stepUrl, { step: steps[at].key, done: true }).then(function (res) {
      ended = true;
      showEnd(res.read);
    }).catch(function () {
      next.hidden = false;
      next.disabled = false;
      next.textContent = 'Не сохранилось — ещё раз';
    });
  }

  function showEnd(read) {
    var wrong = steps.filter(function (s) { return s.kind === 'check' && answered[s.key] === false; }).length;
    var actions = el('div', { class: 'lb-end-actions' });
    if (boot.next) {
      actions.appendChild(el('a', { class: 'game-btn game-btn--main', href: boot.next.url, text: 'Следующая глава: ' + boot.next.title }));
    }
    actions.appendChild(el('a', { class: 'game-btn' + (boot.next ? '' : ' game-btn--main'), href: boot.bookUrl, text: read && boot.hasFinal && !boot.next ? 'К финалу книги' : 'Вернуться к оглавлению' }));
    root.appendChild(nav);
    stage.textContent = '';
    next.hidden = true;
    back.disabled = true;
    mark.classList.add('is-off');
    var node = el('article', { class: 'lb-card lb-end' }, [
      el('div', { class: 'lb-end-emoji', text: read && !boot.next ? '📚' : '🔖' }),
      el('h2', { class: 'lb-title', text: read && !boot.next ? 'Книга прочитана!' : 'Глава прочитана!' }),
      el('div', { class: 'lb-text', text: wrong ? 'Вопросы с ошибками (' + wrong + ') вернутся завтра в «Повторить ошибки».' : 'На все вопросы — верные ответы.' }),
      actions
    ]);
    stage.appendChild(node);
    L.animate(node, { scale: 0.9 });
  }

  // GSAP подключён с defer — первую карточку рисуем, когда он готов.
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', function () { show(1); });
  else show(1);
})();
</script>
@endpush
