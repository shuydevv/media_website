{{-- resources/views/student/statements/session.blade.php
     Сессия «Верных суждений». Карточки приходят в $boot (без ответов),
     ответ уходит POST'ом на answer и возвращает разбор; итог сессии — в
     ответе на последнюю карточку. Вся отрисовка — скрипт ниже, без сборки.

     Управление: телефон — свайп карточки (вправо — «Верно», влево —
     «Неверно») или кнопки; компьютер — кнопки или ← / →, ↓ — «Не знаю»,
     Enter — «Дальше». Стили — свои (<style>), не Tailwind: экран рисуется
     скриптом, и новые классы не должны зависеть от пересборки CSS. --}}
@extends('layouts.main')

@section('title', $station['title'].' — Школа Полтавского')

@section('back_url', route($station['route'].'.index'))

@section('content')
{{-- {{ }} экранирует JSON для атрибута: в суждениях бывают кавычки и апострофы. --}}
<div id="st-app" class="st" data-boot="{{ json_encode($boot, JSON_UNESCAPED_UNICODE) }}">
  <div class="st-top">
    <div class="st-progress"><div class="st-progress-bar" id="st-bar"></div></div>
    <div class="st-count" id="st-count"></div>
  </div>
  <div id="st-stage"></div>
  <noscript><div class="st-note">Для тренажёра нужен JavaScript.</div></noscript>
</div>
@endsection

@push('page-scripts')
@include('student.statements.partials.card-styles')
<style>
  .st { max-width: 640px; margin: 0 auto; padding: 16px 16px 40px; color: rgb(var(--d-gray-900, 24 24 27)); }
  .st-top { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; }
  .st-progress { flex: 1; height: 8px; border-radius: 99px; background: rgb(var(--d-gray-200, 228 228 231)); overflow: hidden; }
  .st-progress-bar { height: 100%; width: 0; background: rgb(var(--d-blue-600, 37 99 235)); border-radius: 99px; }
  .st-count { display: inline-block; font-size: 14px; color: rgb(var(--d-gray-500, 113 113 122)); white-space: nowrap; font-variant-numeric: tabular-nums; }
  .st-note { padding: 16px; text-align: center; color: rgb(var(--d-gray-500, 113 113 122)); }

  .st-report { display: block; margin: 12px auto 0; background: none; border: 0; color: rgb(var(--d-gray-400, 161 161 170)); font-size: 13px; cursor: pointer; text-decoration: underline; }

  /* Итог — «стекло»: полупрозрачная заливка, лёгкое размытие узора под ним,
     светлая обводка и блик сверху (автор: сплошной белый хуже, без заливки — пусто). */
  .st-result-head { text-align: center; margin: 0 0 12px; padding: 18px 16px 20px; border-radius: 20px;
    background: linear-gradient(160deg, rgba(255, 255, 255, .3), rgba(255, 255, 255, .12));
    border: 1px solid rgb(var(--d-surface, 255 255 255) / .7);
    box-shadow: 0 8px 28px rgba(37, 99, 235, .08), inset 0 1px 0 var(--d-shine, rgba(255, 255, 255, .9)), inset 0 0 0 1px rgba(228, 228, 231, .6);
    -webkit-backdrop-filter: blur(2px) saturate(1.15); backdrop-filter: blur(2px) saturate(1.15); }
  /* Без поддержки размытия — просто светлее, чтобы текст читался. */
  @supports not ((backdrop-filter: blur(1px)) or (-webkit-backdrop-filter: blur(1px))) { .st-result-head { background: rgb(var(--d-surface, 255 255 255) / .85); } }
  /* Картинки в проекте блочные (Tailwind preflight), поэтому акула с
     репликой — во флекс-ряду, иначе акула уезжала влево отдельной строкой. */
  .st-result-who { display: flex; align-items: flex-end; justify-content: center; gap: 10px; }
  .st-result-who img { width: 88px; height: 88px; object-fit: contain; flex: none; }
  .st-result-who .st-bubble { max-width: 320px; text-align: left; margin-bottom: 14px; }
  .st-corm-plus, .st-corm { justify-content: center; }
  .st-result-tag { display: inline-block; margin-bottom: 10px; padding: 3px 12px; border-radius: 99px; background: rgb(var(--d-gray-100, 244 244 245)); color: rgb(var(--d-gray-600, 82 82 91)); font-size: 13px; font-weight: 600; }
  .st-ring { position: relative; width: 168px; height: 168px; margin: 10px auto 4px; }
  .st-ring svg { width: 100%; height: 100%; display: block; }
  .st-ring-track { fill: none; stroke: rgb(var(--d-gray-200, 228 228 231)); stroke-width: 8; }
  .st-ring-fill { fill: none; stroke-width: 8; stroke-linecap: round; }
  .st-ring-text { position: absolute; inset: 0; display: flex; flex-direction: column; align-items: center; justify-content: center; }
  /* Счёт: верные — крупно, «/ 15» — мельче и серым, иначе «14 / 15» не влезало в кольцо. */
  .st-score { display: flex; align-items: baseline; gap: 3px; line-height: 1; font-weight: 600; font-variant-numeric: tabular-nums; white-space: nowrap; }
  .st-score-n { font-size: 40px; letter-spacing: -0.02em; }
  .st-score-of { font-size: 18px; color: rgb(var(--d-gray-400, 161 161 170)); font-weight: 600; }
  .st-ring-label { font-size: 12px; color: rgb(var(--d-gray-500, 113 113 122)); margin-top: 2px; }
  .st-corm { margin-top: 4px; color: rgb(var(--d-gray-600, 82 82 91)); }
  .st-corm-note { font-size: 14px; color: rgb(var(--d-gray-500, 113 113 122)); }
  .st-corm-plus { display: inline-flex; align-items: center; gap: 4px; padding: 4px 12px; border-radius: 99px; background: rgb(var(--d-orange-50, 255 247 237)); color: rgb(var(--d-orange-700, 194 65 12)); font-weight: 600; }
  .st-corm-plus img { width: 20px; height: 20px; }
  .st-section { background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 228 228 231)); border-radius: 16px; padding: 14px 16px; margin-top: 12px; }
  .st-section h3 { font-size: 13px; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-400, 161 161 170)); margin-bottom: 8px; font-weight: 600; }
  .st-unlocked { color: rgb(var(--d-blue-700, 29 78 216)); font-weight: 600; }
  .st-section-note { margin: -4px 0 4px; font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); }
  /* Строка раздела: эмодзи, название, полоска на всю свободную ширину, счёт, статус. */
  .st-row { display: flex; align-items: center; gap: 10px; font-size: 14px; margin: 8px 0; }
  .st-row-emoji { flex: none; width: 22px; text-align: center; font-size: 17px; }
  .st-row-title { flex: none; min-width: 0; max-width: 45%; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .st-meter { flex: 1; min-width: 40px; height: 8px; border-radius: 99px; background: rgb(var(--d-gray-200, 228 228 231)); overflow: hidden; }
  .st-meter i { display: block; height: 100%; border-radius: 99px; background: rgb(var(--d-blue-600, 37 99 235)); }
  .st-row-count { flex: none; width: 34px; text-align: right; color: rgb(var(--d-gray-600, 82 82 91)); font-variant-numeric: tabular-nums; }
  .st-row-status { flex: none; width: 20px; text-align: center; }
  .st-mistake { padding: 10px 0; border-top: 1px solid rgb(var(--d-gray-100, 244 244 245)); }
  .st-mistake:first-of-type { border-top: 0; }
  .st-mistake .t { font-size: 15px; }
  .st-mistake .v { font-size: 13px; font-weight: 600; margin-top: 4px; }
  .st-mistake .e { font-size: 14px; color: rgb(var(--d-gray-600, 82 82 91)); margin-top: 2px; white-space: pre-wrap; }
  .st-actions { display: grid; gap: 10px; margin-top: 16px; }
  /* ПК — кнопки итога в один ряд, телефон — столбиком. */
  @media (min-width: 640px) { .st-actions { grid-auto-flow: column; grid-auto-columns: 1fr; } }
  .st-actions .st-btn { width: 100%; }
</style>
<script>
/*
 * Экран сессии «Верных суждений». Анимация — GSAP, как в тренажёре терминов
 * (student/terms/partials/session-script): GSAP подключён в layouts/main с
 * defer, поэтому всё стартует на DOMContentLoaded. Без GSAP (CDN не
 * ответил) или при «уменьшить движение» в системе экран работает так же,
 * просто без движения: каждая анимация начинается с `var g = gs(); if (!g)`.
 */
(function () {
  var root = document.getElementById('st-app');
  if (!root) return;
  var boot = JSON.parse(root.getAttribute('data-boot'));
  var stage = document.getElementById('st-stage');
  var bar = document.getElementById('st-bar');
  var counter = document.getElementById('st-count');
  var csrf = (document.querySelector('meta[name="csrf-token"]') || {}).content;

  var position = boot.position;
  var total = boot.total;

  {{-- Карточка, персонаж, разбор и клавиши — общие с библиотекой (public/js/statement-card.js). --}}
  var S = window.PTStatementCard, gs = S.gs, el = S.el, setKeys = S.setKeys;

  /* ---------- прогресс ---------- */

  var shownDone = null;
  function progress(done) {
    var to = Math.round(100 * done / total);
    counter.textContent = Math.min(done + 1, total) + ' / ' + total;
    var g = gs();
    if (!g || shownDone === null) {
      bar.style.width = to + '%';
    } else if (done !== shownDone) {
      g.to(bar, { width: to + '%', duration: 0.5, ease: 'power2.out' });
      g.fromTo(counter, { scale: 1.25 }, { scale: 1, duration: 0.4, ease: 'back.out(3)', clearProps: 'transform' });
    }
    shownDone = done;
  }

  /* ---------- сеть, клавиши ---------- */

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify(data),
      credentials: 'same-origin'
    }).then(function (r) {
      if (r.status === 409) { window.location.reload(); throw new Error('stale'); }
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }

  /* ---------- карточка ---------- */

  function showCard() {
    var card = boot.cards[position];
    progress(position);
    S.show({
      stage: stage,
      card: card,
      about: card.about ? 'Суждение ' + card.about : (boot.blockTitles[card.block] || 'Суждение'),
      characters: boot.characters,
      shark: boot.shark,
      correctionLabel: boot.correctionLabel,
      lastLabel: 'К итогу',
      answer: function (answer, ms) { return post(boot.answerUrl, { position: position, answer: answer, ms: ms }); },
      answered: function () { progress(position + 1); },
      extra: function (res) { return reportButton(res.result.statement_id); },
      next: function (res) {
        position += 1;
        if (res.finished) showSummary(res.summary);
        else showCard();
      }
    });
  }

  function reportButton(statementId) {
    var btn = el('button', { class: 'st-report', type: 'button', text: 'Ошибка в карточке?' });
    btn.addEventListener('click', function () {
      var message = window.prompt('Что не так с карточкой? Напиши пару слов — проверим.');
      if (message === null) return;
      btn.disabled = true;
      post(boot.reportUrl, { statement_id: statementId, message: message })
        .then(function () { btn.textContent = 'Спасибо, проверим 🙏'; })
        .catch(function () { btn.disabled = false; alert('Не получилось отправить. Попробуй ещё раз.'); });
    });
    return btn;
  }

  /* ---------- итог ---------- */

  function form(action, fields, label, cls) {
    var f = el('form', { method: 'POST', action: action });
    f.appendChild(el('input', { type: 'hidden', name: '_token', value: csrf }));
    (fields || []).forEach(function (pair) { f.appendChild(el('input', { type: 'hidden', name: pair[0], value: pair[1] })); });
    f.appendChild(el('button', { class: 'st-btn ' + cls, type: 'submit', text: label }));
    return f;
  }

  function confetti() {
    var g = gs();
    if (!g) return;
    var colors = ['#2563EB', '#10B981', '#F59E0B', '#EC4899', '#7C3AED'];
    var layer = el('div');
    layer.style.cssText = 'position:fixed;inset:0;pointer-events:none;z-index:70;overflow:hidden;';
    document.body.appendChild(layer);
    for (var i = 0; i < 60; i++) {
      (function () {
        var bit = el('div');
        var size = 6 + Math.random() * 6;
        bit.style.cssText = 'position:absolute;left:50%;top:22%;width:' + size + 'px;height:' + (size * 0.4) + 'px;border-radius:2px;background:'
          + colors[Math.floor(Math.random() * colors.length)] + ';';
        layer.appendChild(bit);
        var dx = (Math.random() - 0.5) * window.innerWidth * 0.8;
        var spin = (Math.random() - 0.5) * 720;
        g.timeline({ onComplete: function () { bit.remove(); } })
          .to(bit, { x: dx * 0.4, y: -80 - Math.random() * 80, rotation: spin * 0.3, duration: 0.35 + Math.random() * 0.15, ease: 'power2.out' })
          .to(bit, { x: dx, y: window.innerHeight * (0.5 + Math.random() * 0.5), rotation: spin, opacity: 0, duration: 1.1 + Math.random() * 0.6, ease: 'power1.in' });
      })();
    }
    setTimeout(function () { layer.remove(); }, 2600);
  }

  // Минимум карточек раздела в раунде, чтобы показывать его строку в итоге:
  // «1/1» и полная полоска ничего не говорят.
  var MIN_BLOCK_CARDS = 3;

  function showSummary(s) {
    // Сверху полоска «3 / 3» на итоге не нужна — счёт крупно в кольце.
    var top = root.querySelector('.st-top');
    if (top) top.style.display = 'none';
    stage.innerHTML = '';

    var perfect = s.correct === s.total;
    var good = s.correct * 3 >= s.total * 2;
    // Цвет результата: всё верно — зелёный, хорошо — синий, есть над чем поработать — оранжевый.
    var tone = perfect ? '#16a34a' : (good ? '#2563eb' : '#f97316');

    var head = el('div', { class: 'st-result-head' });
    var tag = s.kind === 'mistakes' ? el('div', { class: 'st-result-tag', text: 'Повтор ошибок' }) : null;
    if (tag) head.appendChild(tag);

    var sharkImg = el('img', { src: boot.shark + '-' + (good ? 'happy' : 'think') + '.webp', alt: '' });
    var say = el('div', { class: 'st-bubble', text: s.say });
    // Акула и её реплика — одной парой, как персонаж на карточке.
    head.appendChild(el('div', { class: 'st-result-who' }, [sharkImg, say]));

    // Кольцо со счётом внутри — как в тренажёре терминов.
    var R = 62, C = 2 * Math.PI * R;
    var ring = el('div', { class: 'st-ring' });
    ring.innerHTML = '<svg viewBox="0 0 140 140" aria-hidden="true"><circle cx="70" cy="70" r="' + R + '" class="st-ring-track"/>'
      + '<circle cx="70" cy="70" r="' + R + '" class="st-ring-fill" stroke="' + tone + '" stroke-dasharray="' + C.toFixed(2)
      + '" stroke-dashoffset="' + (C * (1 - s.correct / s.total)).toFixed(2) + '" transform="rotate(-90 70 70)"/></svg>';
    var scoreN = el('span', { class: 'st-score-n', text: String(s.correct) });
    scoreN.style.color = tone;
    var score = el('div', { class: 'st-score' }, [scoreN, el('span', { class: 'st-score-of', text: '/ ' + s.total })]);
    ring.appendChild(el('div', { class: 'st-ring-text' }, [score, el('div', { class: 'st-ring-label', text: 'верных ответов' })]));
    head.appendChild(ring);

    var plus = null;
    // Корм — той же иконкой, что везде на платформе (не эмодзи).
    if (s.corm > 0) {
      plus = el('div', { class: 'st-corm st-corm-plus', text: '+' + s.corm + ' ' });
      for (var f = 0; f < s.corm; f++) plus.appendChild(el('img', { src: boot.foodIcon, alt: f === 0 ? 'корма' : '' }));
      head.appendChild(plus);
    }
    // Сколько ещё раундов с кормом сегодня или почему корма не было.
    var note = s.corm_note ? el('div', { class: 'st-corm st-corm-note', text: s.corm_note }) : null;
    if (note) head.appendChild(note);
    var streak = s.best_streak >= 5 ? el('div', { class: 'st-corm', text: '🔥 Лучшая серия: ' + s.best_streak }) : null;
    if (streak) head.appendChild(streak);
    // База периода пройдена — дальше новыми пойдут сложные.
    if (s.unlocked && s.unlocked.length) {
      head.appendChild(el('div', { class: 'st-corm st-unlocked', text: '🔓 Сложные открыты: ' + s.unlocked.join(', ') }));
    }
    stage.appendChild(head);

    var sections = [];
    var rows = [];
    var meters = [];
    var shownBlocks = s.blocks.filter(function (b) { return b.total >= MIN_BLOCK_CARDS; });
    if (shownBlocks.length) {
      var byBlock = el('div', { class: 'st-section' }, [el('h3', { text: 'По разделам' })]);
      shownBlocks.forEach(function (b) {
        var all = b.correct === b.total;
        var weak = b.correct * 3 < b.total * 2;
        var fill = el('i');
        fill.style.width = Math.round(100 * b.correct / b.total) + '%';
        fill.style.background = all ? '#16a34a' : (weak ? '#f97316' : '#2563eb');
        meters.push(fill);
        var status = el('span', { class: 'st-row-status', text: all ? '✅' : (weak ? '🎯' : '') });
        if (all) status.title = 'Без ошибок';
        if (weak) status.title = 'Точка роста';
        var row = el('div', { class: 'st-row' }, [
          el('span', { class: 'st-row-emoji', text: b.emoji || '' }),
          el('span', { class: 'st-row-title', text: b.title }),
          el('span', { class: 'st-meter' }, [fill]),
          el('span', { class: 'st-row-count', text: b.correct + '/' + b.total }),
          status
        ]);
        rows.push(row);
        byBlock.appendChild(row);
      });
      stage.appendChild(byBlock);
      sections.push(byBlock);
    }

    var mistakeNodes = [];
    if (s.mistakes.length) {
      var list = el('div', { class: 'st-section' }, [
        el('h3', { text: 'Ошибки — разберём ещё раз' }),
        el('div', { class: 'st-section-note', text: boot.mistakesReturn })
      ]);
      s.mistakes.forEach(function (m) {
        var item = el('div', { class: 'st-mistake' }, [
          el('div', { class: 't', text: m.text }),
          el('div', { class: 'v', text: m.is_true ? '✅ Верное' : '❌ Неверное' })
        ]);
        item.querySelector('.v').style.color = m.is_true ? '#15803d' : '#b45309';
        if (m.image) item.appendChild(el('img', { class: 'st-pic', src: m.image, alt: '', loading: 'lazy' }));
        if (m.explanation) item.appendChild(el('div', { class: 'e', text: m.explanation }));
        if (m.correction) item.appendChild(el('div', { class: 'e', text: boot.correctionLabel + ' ' + m.correction }));
        mistakeNodes.push(item);
        list.appendChild(item);
      });
      stage.appendChild(list);
      sections.push(list);
    }

    var actions = el('div', { class: 'st-actions' });
    if (s.kind === 'regular' && s.mistakes.length) {
      actions.appendChild(form(boot.mistakesUrl, [], 'Повторить ошибки', 'st-btn-main'));
    }
    actions.appendChild(form(boot.startUrl, boot.blocks.map(function (b) { return ['blocks[]', b]; }), 'Новый раунд',
      s.kind === 'regular' && s.mistakes.length ? 'st-btn-ghost' : 'st-btn-main'));
    actions.appendChild(el('a', { class: 'st-btn st-btn-ghost', href: boot.hallUrl, text: 'Вернуться в зал' }));
    stage.appendChild(actions);
    setKeys(null);

    var g = gs();
    if (!g) return;
    var tl = g.timeline();
    if (tag) tl.fromTo(tag, { y: -8, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, ease: 'power2.out', clearProps: 'transform,opacity' }, 0);
    tl.fromTo(sharkImg, { scale: 0.4, rotation: -10, opacity: 0 }, { scale: 1, rotation: 0, opacity: 1, duration: 0.7, ease: 'elastic.out(1, 0.5)', clearProps: 'transform,opacity' }, 0.1)
      .fromTo(say, { scale: 0.6, opacity: 0 }, { scale: 1, opacity: 1, duration: 0.35, ease: 'back.out(2.5)', transformOrigin: '0% 100%', clearProps: 'transform,opacity' }, 0.3)
      .fromTo(ring, { scale: 0.85, opacity: 0 }, { scale: 1, opacity: 1, duration: 0.4, ease: 'back.out(2)', clearProps: 'transform,opacity' }, 0.3);

    // Кольцо заполняется, а счёт внутри набегает от нуля вместе с ним.
    var fillDur = Math.min(1.2, 0.08 * s.correct + 0.4);
    tl.fromTo(ring.querySelector('.st-ring-fill'), { attr: { 'stroke-dashoffset': C } },
      { attr: { 'stroke-dashoffset': C * (1 - s.correct / s.total) }, duration: fillDur, ease: 'power2.out' }, 0.45);
    var counterObj = { n: 0 };
    tl.to(counterObj, { n: s.correct, duration: fillDur, ease: 'power2.out', onUpdate: function () {
      scoreN.textContent = String(Math.round(counterObj.n));
    } }, 0.45);
    var scoreEnd = 0.45 + fillDur;
    tl.fromTo(ring, { scale: 1 }, { scale: 1.06, duration: 0.15, yoyo: true, repeat: 1, ease: 'power2.out', clearProps: 'transform' }, scoreEnd);

    if (plus) {
      tl.fromTo(plus, { scale: 0.3, opacity: 0 }, { scale: 1, opacity: 1, duration: 0.45, ease: 'back.out(3)', clearProps: 'transform,opacity' }, scoreEnd + 0.1)
        .fromTo(plus.querySelectorAll('img'), { y: -18, opacity: 0, rotation: -30 }, { y: 0, opacity: 1, rotation: 0, duration: 0.4, stagger: 0.12, ease: 'bounce.out', clearProps: 'transform,opacity' }, scoreEnd + 0.25);
    }
    if (perfect || s.corm >= 3) tl.add(confetti, scoreEnd + 0.2);
    var extras = [note, streak].filter(Boolean);
    if (extras.length) tl.fromTo(extras, { y: 6, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.08, ease: 'power2.out', clearProps: 'transform,opacity' }, scoreEnd + 0.3);

    if (sections.length) tl.fromTo(sections, { y: 16, opacity: 0 }, { y: 0, opacity: 1, duration: 0.4, stagger: 0.1, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.6);
    if (rows.length) tl.fromTo(rows, { x: -8, opacity: 0 }, { x: 0, opacity: 1, duration: 0.3, stagger: 0.07, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.75);
    if (meters.length) tl.from(meters, { width: 0, duration: 0.6, stagger: 0.07, ease: 'power2.out' }, 0.8);
    if (mistakeNodes.length) tl.fromTo(mistakeNodes, { y: 8, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.05, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.85);
    tl.fromTo(actions.children, { y: 12, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.06, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.6);
  }

  /* ---------- старт ---------- */

  function start() {
    if (boot.summary) showSummary(boot.summary);
    else if (position < total) showCard();
    else window.location.href = boot.indexUrl;
  }

  // GSAP подключён с defer — к DOMContentLoaded он уже выполнен.
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start);
  else start();
})();
</script>
@endpush
