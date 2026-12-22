/*
 * Карточка «верно — неверно»: персонаж с репликой, свайп и кнопки, разбор с
 * акулой. Одна на тренажёр суждений (student/statements/session) и вопросы
 * библиотеки (library.js) — чтобы выглядели одинаково. Откуда берутся карточки
 * и куда уходит ответ, решает страница. Стили — student/statements/partials/card-styles.
 * Без GSAP или при «уменьшить движение» работает так же, просто без движения.
 */
(function () {
  'use strict';

  var onKey = null, keysOwner = null;
  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function gs() { return !reduced && typeof window.gsap !== 'undefined' ? window.gsap : null; }

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') node.textContent = attrs[k];
      else if (k === 'class') node.className = attrs[k];
      else if (k.indexOf('on') === 0) node.addEventListener(k.slice(2), attrs[k]);
      else node.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) node.appendChild(c); });
    return node;
  }

  function vibrate(ms) { if (navigator.vibrate) { try { navigator.vibrate(ms); } catch (e) {} } }

  /* ---------- персонаж ---------- */

  function avatar(o, mood) {
    var c = o.characters[o.card.who];
    if (c && c.avatar) return el('img', { class: 'st-avatar', src: c.avatar + '-' + mood + '.webp', alt: c.name });
    return el('div', { class: 'st-avatar-emoji', text: c ? c.emoji : '🐟' });
  }

  // Эмоции персонажа заранее — чтобы смена лица после ответа не мигала.
  function preloadMoods(o) {
    var c = o.characters[o.card.who];
    if (!c || !c.avatar) return;
    ['happy', 'sad'].forEach(function (m) { var i = new Image(); i.src = c.avatar + '-' + m + '.webp'; });
  }

  function speaker(o, mood, line) {
    var c = o.characters[o.card.who] || { name: '', color: '#71717a' };
    var name = el('b', { text: c.name });
    name.style.color = c.color;
    var bubble = el('div', { class: 'st-bubble' }, [name, el('span', { class: 'st-line', text: line })]);
    return el('div', { class: 'st-speaker' }, [avatar(o, mood), bubble]);
  }

  // owner — узел, пока он на странице, клавиши его; ушли с карточки — не ловим.
  function setKeys(handler, owner) { onKey = handler; keysOwner = owner || null; }
  document.addEventListener('keydown', function (e) {
    if (!onKey || (keysOwner && !keysOwner.isConnected) || e.altKey || e.ctrlKey || e.metaKey || e.repeat) return;
    if (e.target && /INPUT|TEXTAREA|SELECT/.test(e.target.tagName)) return;
    if (onKey(e.key)) e.preventDefault();
  });

  /* ---------- переход между карточками ---------- */

  // Старая карточка улетает влево копией поверх страницы, а новая уже
  // въезжает на её место — как смена карточки в тренажёре терминов.
  function throwAway(node) {
    var g = gs();
    if (!g || !node || !node.isConnected) return;
    var rect = node.getBoundingClientRect();
    var ghost = node.cloneNode(true);
    ghost.style.cssText = 'position:fixed;margin:0;z-index:60;pointer-events:none;left:' + rect.left + 'px;top:' + rect.top
      + 'px;width:' + rect.width + 'px;height:' + rect.height + 'px;';
    document.body.appendChild(ghost);
    g.timeline({ onComplete: function () { ghost.remove(); } })
      .to(ghost, { x: -window.innerWidth * 0.9, y: -30, rotation: -14, duration: 0.45, ease: 'power2.in' })
      .to(ghost, { opacity: 0, duration: 0.15, ease: 'power1.in' }, 0.3);
  }

  function enterCard(parts) {
    var g = gs();
    if (!g) return;
    var tl = g.timeline();
    tl.fromTo(parts.avatar, { scale: 0.4, y: 12, opacity: 0 }, { scale: 1, y: 0, opacity: 1, duration: 0.5, ease: 'back.out(2.2)', clearProps: 'transform,opacity' }, 0.05)
      .fromTo(parts.bubble, { scale: 0.6, opacity: 0 }, { scale: 1, opacity: 1, duration: 0.35, ease: 'back.out(2.5)', transformOrigin: '0% 100%', clearProps: 'transform,opacity' }, 0.18)
      .fromTo(parts.card, { y: 26, scale: 0.96, opacity: 0 }, { y: 0, scale: 1, opacity: 1, duration: 0.45, ease: 'power3.out', clearProps: 'transform,opacity' }, 0)
      .fromTo(parts.controls, { y: 12, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.05, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.2);
  }

  /* ---------- карточка ---------- */

  /* o: stage — куда рисовать; card {who, intro, text}; about — строка над текстом;
     characters, shark, correctionLabel; answer(ответ, мс) → Promise с {result, finished};
     answered(res) — ответ принят; extra(res) — узел под разбором; shown(res) — разбор
     на экране; next(res) — нажали «Дальше»; lastLabel — эта кнопка на последней карточке. */
  function show(o) {
    var card = o.card, stage = o.stage, busy = false, shownAt = 0;
    preloadMoods(o);
    stage.innerHTML = '';

    var cardNode = el('div', { class: 'st-card' }, [
      el('div', { class: 'st-hint no', text: 'Неверно' }),
      el('div', { class: 'st-hint yes', text: 'Верно' }),
      el('div', { class: 'st-about', text: o.about }),
      el('div', { class: 'st-text', text: card.text })
    ]);
    var no = el('button', { class: 'st-btn st-btn-no', type: 'button', text: 'Неверно', onclick: function () { send('false', no); } });
    var yes = el('button', { class: 'st-btn st-btn-yes', type: 'button', text: 'Верно', onclick: function () { send('true', yes); } });
    var skip = el('button', { class: 'st-skip', type: 'button', text: '🤷 Не знаю', onclick: function () { send('unknown', skip); } });
    var answers = el('div', { class: 'st-answers' }, [no, yes]);
    var keys = el('div', { class: 'st-keys' });
    keys.innerHTML = '<kbd>←</kbd> неверно · <kbd>→</kbd> верно · <kbd>↓</kbd> не знаю';
    var who = speaker(o, 'idle', card.intro);

    stage.appendChild(who);
    stage.appendChild(cardNode);
    stage.appendChild(answers);
    stage.appendChild(skip);
    stage.appendChild(keys);

    enterCard({ avatar: who.firstChild, bubble: who.lastChild, card: cardNode, controls: [no, yes, skip, keys] });

    var drag = swipe(cardNode);
    shownAt = Date.now();
    var keyHandler = function (key) {
      if (key === 'ArrowLeft') { send('false', no); return true; }
      if (key === 'ArrowRight') { send('true', yes); return true; }
      if (key === 'ArrowDown') { send('unknown', skip); return true; }
      return false;
    };
    setKeys(keyHandler, stage);

    function send(answer, button) {
      if (busy) return;
      busy = true;
      setKeys(null);
      [no, yes, skip].forEach(function (b) { b.disabled = true; });

      // Отклик сразу, не дожидаясь сервера: выбранная кнопка заливается своим
      // цветом и проминается, остальные бледнеют. Карточку не наклоняем
      // (автор: наклон при клике не нравится); при свайпе она и так у пальца.
      var others = [no, yes, skip].filter(function (b) { return b !== button; });
      button.classList.add('is-chosen');
      var g = gs();
      if (g) {
        g.fromTo(button, { scale: 1 }, { scale: 0.95, duration: 0.09, yoyo: true, repeat: 1, ease: 'power1.inOut', clearProps: 'transform' });
        g.to(others, { opacity: 0.35, duration: 0.15, ease: 'power1.out' });
      } else {
        others.forEach(function (b) { b.style.opacity = 0.35; });
      }

      o.answer(answer, Date.now() - shownAt)
        .then(function (res) { feedback(o, { who: who, card: cardNode, answers: answers, skip: skip, keys: keys }, res); })
        .catch(function (err) {
          if (err.message === 'stale') return;
          busy = false;
          [no, yes, skip].forEach(function (b) { b.disabled = false; b.classList.remove('is-chosen'); b.style.opacity = ''; });
          setKeys(keyHandler, stage);
          drag.reset();
          alert('Не получилось отправить ответ. Проверь интернет и попробуй ещё раз.');
        });
    }

    // Свайп: тянем карточку, дальше порога — ответ; не дотянул — пружиной назад.
    function swipe(node) {
      var startX = null, dx = 0, hintYes = node.querySelector('.st-hint.yes'), hintNo = node.querySelector('.st-hint.no');
      function place(x) {
        var g = gs();
        if (g) g.set(node, { x: x, rotation: x / 25 });
        else node.style.transform = 'translateX(' + x + 'px) rotate(' + (x / 25) + 'deg)';
      }
      function reset() {
        var g = gs();
        if (g) g.to(node, { x: 0, y: 0, rotation: 0, duration: 0.6, ease: 'elastic.out(1, 0.55)' });
        else node.style.transform = '';
      }
      node.addEventListener('pointerdown', function (e) {
        if (busy || (e.pointerType === 'mouse' && e.button !== 0)) return;
        startX = e.clientX; dx = 0;
        var g = gs();
        if (g) g.killTweensOf(node);
        node.classList.add('dragging');
        node.setPointerCapture(e.pointerId);
      });
      node.addEventListener('pointermove', function (e) {
        if (startX === null) return;
        dx = e.clientX - startX;
        place(dx);
        hintYes.style.opacity = Math.max(0, Math.min(1, dx / 90));
        hintNo.style.opacity = Math.max(0, Math.min(1, -dx / 90));
      });
      function end() {
        if (startX === null) return;
        startX = null;
        node.classList.remove('dragging');
        hintYes.style.opacity = 0; hintNo.style.opacity = 0;
        if (Math.abs(dx) > 90) {
          var side = dx > 0 ? 1 : -1;
          var g = gs();
          if (g) g.to(node, { x: side * 40, rotation: side * 4, duration: 0.2, ease: 'power2.out' });
          send(side > 0 ? 'true' : 'false', side > 0 ? yes : no);
        } else {
          reset();
        }
      }
      node.addEventListener('pointerup', end);
      node.addEventListener('pointercancel', end);
      return { reset: reset };
    }
  }

  /* ---------- разбор ---------- */

  function feedback(o, parts, res) {
    var stage = o.stage;
    var r = res.result;
    var g = gs();
    var cardNode = parts.card;
    if (o.answered) o.answered(res);
    vibrate(r.correct ? 8 : [20, 40, 20]);

    // Убираем кнопки ответа, ниже появятся разбор и «Дальше».
    var leaving = [parts.answers, parts.skip, parts.keys];
    if (g) {
      g.to(leaving, { y: 8, opacity: 0, duration: 0.18, ease: 'power1.in', onComplete: function () { leaving.forEach(function (n) { n.remove(); }); } });
    } else {
      leaving.forEach(function (n) { n.remove(); });
    }

    // Персонаж: прав, если суждение верное — радуется и подпрыгивает;
    // ошибся — грустит и качает головой. Реплика сменяется «пузырём».
    var face = parts.who.firstChild;
    var line = parts.who.querySelector('.st-line');
    var mood = r.is_true ? 'happy' : 'sad';
    if (face.tagName === 'IMG') face.src = o.characters[o.card.who].avatar + '-' + mood + '.webp';
    line.textContent = r.reaction;
    if (g) {
      if (r.is_true) g.fromTo(face, { y: 0, scale: 1 }, { y: -10, scale: 1.12, duration: 0.18, ease: 'power2.out', yoyo: true, repeat: 1, clearProps: 'transform' });
      else g.fromTo(face, { rotation: 0 }, { rotation: -10, duration: 0.22, ease: 'power1.inOut', yoyo: true, repeat: 1, clearProps: 'transform' });
      g.fromTo(parts.who.lastChild, { scale: 0.85 }, { scale: 1, duration: 0.35, ease: 'back.out(3)', transformOrigin: '0% 100%', clearProps: 'transform' });
    }

    // Разбор дописывается в карточку; высота карточки растёт плавно.
    var before = cardNode.offsetHeight;
    var verdict = el('div', { class: 'st-verdict ' + (r.correct ? 'ok' : 'bad') }, [
      el('span', { class: 'st-verdict-icon', text: r.is_true ? '✅' : '❌' }),
      document.createTextNode(r.is_true ? 'Суждение верное' : 'Суждение неверное')
    ]);
    var added = [verdict];
    if (r.image) added.push(el('img', { class: 'st-pic', src: r.image, alt: '', loading: 'eager' }));
    if (r.explanation) added.push(el('div', { class: 'st-explain', text: r.explanation }));
    if (r.correction) added.push(el('div', { class: 'st-correction' }, [el('b', { text: o.correctionLabel }), document.createTextNode(r.correction)]));
    added.forEach(function (n) { cardNode.appendChild(n); });
    cardNode.classList.add(r.correct ? 'is-right' : 'is-wrong');

    var sharkImg = el('img', { src: o.shark + '-' + (r.correct ? 'happy' : 'think') + '.webp', alt: '' });
    var sharkLine = el('div', { class: 'st-bubble' }, [document.createTextNode(r.say)]);
    var combo = r.combo ? el('div', { class: 'st-combo' }, [el('span', { text: r.combo }), el('i', { class: 'st-combo-shine' })]) : null;
    if (combo) sharkLine.appendChild(combo);
    var shark = el('div', { class: 'st-shark' }, [sharkImg, sharkLine]);
    var next = el('button', { class: 'st-btn st-btn-main st-next', type: 'button', text: res.finished ? o.lastLabel : 'Дальше', onclick: go });
    var extra = o.extra ? o.extra(res) : null;
    stage.appendChild(el('div', { class: 'st-after' }, [shark, next]));
    if (extra) stage.appendChild(extra);

    if (g) {
      var after = cardNode.offsetHeight;
      var tl = g.timeline();
      // Карточка возвращается на место пружиной (после кивка или свайпа).
      // Верно — пружиной на место и «вдох»; ошибка — быстро на место и встряска.
      if (r.correct) {
        tl.to(cardNode, { x: 0, y: 0, rotation: 0, duration: 0.55, ease: 'elastic.out(1, 0.6)' }, 0)
          .fromTo(cardNode, { scale: 1 }, { scale: 1.03, duration: 0.16, ease: 'power2.out', yoyo: true, repeat: 1 }, 0.05);
      } else {
        tl.to(cardNode, { x: 0, y: 0, rotation: 0, duration: 0.15, ease: 'power2.out' }, 0)
          .to(cardNode, { keyframes: { x: [0, -10, 9, -7, 5, -2, 0] }, duration: 0.45, ease: 'power1.out' }, 0.15);
      }
      tl.fromTo(cardNode, { height: before }, { height: after, duration: 0.35, ease: 'power2.inOut', clearProps: 'height' }, 0.1)
        .fromTo(verdict.firstChild, { scale: 0, rotation: -45 }, { scale: 1, rotation: 0, duration: 0.45, ease: 'back.out(3)', clearProps: 'transform' }, 0.2)
        .fromTo(added, { y: 8, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.08, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.18)
        .fromTo(sharkImg, { scale: 0.5, y: 10, opacity: 0 }, { scale: 1, y: 0, opacity: 1, duration: 0.5, ease: 'back.out(2.2)', clearProps: 'transform,opacity' }, 0.3)
        .fromTo(sharkLine, { scale: 0.6, opacity: 0 }, { scale: 1, opacity: 1, duration: 0.35, ease: 'back.out(2.5)', transformOrigin: '0% 100%', clearProps: 'transform,opacity' }, 0.4)
        .fromTo([next, extra].filter(Boolean), { y: 12, opacity: 0 }, { y: 0, opacity: 1, duration: 0.3, stagger: 0.06, ease: 'power2.out', clearProps: 'transform,opacity' }, 0.45);
      if (combo) {
        // Серия — «огненная» плашка: влетает пружиной, по ней пробегает
        // блик, вверх вылетают огоньки.
        tl.fromTo(combo, { scale: 0, rotation: -8 }, { scale: 1, rotation: 0, duration: 0.7, ease: 'elastic.out(1, 0.5)', transformOrigin: '0% 50%', clearProps: 'transform' }, 0.6)
          .fromTo(combo.querySelector('.st-combo-shine'), { xPercent: -120 }, { xPercent: 320, duration: 0.6, ease: 'power2.inOut' }, 0.95)
          .add(function () { sparks(combo); }, 0.85);
      }
    }
    next.focus({ preventScroll: true });

    setKeys(function (key) {
      if (key === 'Enter' || key === ' ') { go(); return true; }
      return false;
    }, stage);
    if (o.shown) o.shown(res);

    function go() {
      setKeys(null);
      next.disabled = true;
      throwAway(cardNode);
      window.scrollTo({ top: 0 });
      o.next(res);
    }
  }

  // Огоньки над плашкой серии: несколько 🔥 разлетаются вверх и гаснут.
  function sparks(anchor) {
    var g = gs();
    if (!g || !anchor.isConnected) return;
    var rect = anchor.getBoundingClientRect();
    for (var i = 0; i < 5; i++) {
      (function (n) {
        var spark = el('span', { text: '🔥' });
        spark.style.cssText = 'position:fixed;z-index:65;pointer-events:none;font-size:' + (14 + Math.random() * 8) + 'px;left:'
          + (rect.left + rect.width * (0.15 + n * 0.17)) + 'px;top:' + (rect.top - 4) + 'px;';
        document.body.appendChild(spark);
        g.fromTo(spark, { y: 0, x: 0, scale: 0.4, opacity: 1 }, {
          y: -40 - Math.random() * 35, x: (Math.random() - 0.5) * 30, scale: 1, opacity: 0, rotation: (Math.random() - 0.5) * 40,
          duration: 0.8 + Math.random() * 0.3, delay: n * 0.05, ease: 'power2.out',
          onComplete: function () { spark.remove(); }
        });
      })(i);
    }
  }

  window.PTStatementCard = { show: show, setKeys: setKeys, gs: gs, el: el, vibrate: vibrate };
})();
