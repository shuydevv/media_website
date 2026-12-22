/* Карточки и вопросы библиотеки — общие для чтения главы, повторения,
   закладок и вычитки (resources/views/student/library). Без сборки.
   Виды карточек и вопросов — docs/library/Библиотека — механика.md. */
(function () {
  'use strict';

  function el(tag, attrs, children) {
    var node = document.createElement(tag);
    Object.keys(attrs || {}).forEach(function (k) {
      if (k === 'text') node.textContent = attrs[k];
      else if (k === 'class') node.className = attrs[k];
      else if (k === 'onclick') node.addEventListener('click', attrs[k]);
      else node.setAttribute(k, attrs[k]);
    });
    (children || []).forEach(function (c) { if (c) node.appendChild(c); });
    return node;
  }

  // **жирный** и переносы строк; остальное — только текст.
  function rich(text, cls) {
    var box = el('div', { class: cls || 'lb-text' });
    String(text || '').split('\n').forEach(function (line) {
      var p = el('p');
      line.split('**').forEach(function (part, i) {
        if (part) p.appendChild(i % 2 ? el('b', { text: part }) : document.createTextNode(part));
      });
      box.appendChild(p);
    });
    return box;
  }

  function shuffled(list) {
    var a = list.slice();
    for (var i = a.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1)), t = a[i];
      a[i] = a[j]; a[j] = t;
    }
    return a;
  }

  function post(url, data) {
    return fetch(url, {
      method: 'POST',
      keepalive: true,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
      },
      body: JSON.stringify(data)
    }).then(function (r) {
      if (!r.ok) throw new Error('HTTP ' + r.status);
      return r.json();
    });
  }

  function animate(node, from) {
    if (!window.gsap || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
    window.gsap.from(node, Object.assign({ opacity: 0, duration: 0.3, ease: 'power2.out', clearProps: 'transform,opacity' }, from));
  }

  function src(path) { return '/storage/' + path; }

  // Картинка на весь экран; второе нажатие — крупнее, с прокруткой (карты на телефоне).
  function zoom(path, alt) {
    var big = el('img', { src: src(path), alt: alt || '' });
    var box = el('div', { class: 'lb-zoom-scroll' }, [big]);
    var close = el('button', { type: 'button', class: 'lb-zoom-close', 'aria-label': 'Закрыть', text: '✕' });
    var dlg = el('dialog', { class: 'lb-zoom' }, [box, close]);
    big.addEventListener('click', function (e) {
      var r = big.getBoundingClientRect(), x = (e.clientX - r.left) / r.width, y = (e.clientY - r.top) / r.height;
      if (!dlg.classList.toggle('is-big')) return;
      box.scrollLeft = big.offsetWidth * x - box.clientWidth / 2;
      box.scrollTop = big.offsetHeight * y - box.clientHeight / 2;
    });
    box.addEventListener('click', function (e) { if (e.target === box) dlg.close(); });
    close.addEventListener('click', function () { dlg.close(); });
    dlg.addEventListener('close', function () { dlg.remove(); });
    document.body.appendChild(dlg);
    dlg.showModal();
  }

  /* Картинка или карта. spots — точки [{x, y, name, text}] в процентах от
     картинки: нажал — под картой рассказ про это место. */
  function media(m) {
    var img = el('img', { src: src(m.image), alt: m.caption || '' });
    var frame = el('div', { class: 'lb-frame' }, [img]);
    var fig = el('figure', { class: 'lb-media' + (m.map ? ' is-map' : '') }, [frame]);
    img.addEventListener('error', function () { fig.remove(); });
    if (m.spots) {
      var info = el('div', { class: 'lb-spot-info', role: 'status' }, [el('span', { class: 'lb-muted', text: 'Нажми на точку, чтобы узнать больше' })]);
      var dots = m.spots.map(function (s) {
        var d = el('button', { type: 'button', class: 'lb-dot', 'aria-label': s.name, style: 'left:' + s.x + '%;top:' + s.y + '%' });
        d.addEventListener('click', function () {
          dots.forEach(function (o) { o.classList.toggle('is-on', o === d); });
          info.textContent = '';
          info.appendChild(el('b', { text: s.name }));
          info.appendChild(rich(s.text, 'lb-inline'));
          animate(info, { y: 6 });
        });
        frame.appendChild(d);
        return d;
      });
      fig.appendChild(info);
    } else if (m.caption) {
      fig.appendChild(el('figcaption', { text: m.caption }));
    }
    frame.appendChild(el('button', { type: 'button', class: 'lb-zoom-btn', 'aria-label': 'Увеличить', text: '⤢', onclick: function () { zoom(m.image, m.caption); } }));
    return fig;
  }

  var BLOCKS = {
    p: function (b) { return rich(b.text); },
    trap: function (b) { return el('div', { class: 'lb-trap' }, [el('b', { text: 'Ловушка ЕГЭ' }), rich(b.text, 'lb-inline')]); },
    quote: function (b) { return el('blockquote', { class: 'lb-quote' }, [rich('«' + b.text + '»', 'lb-inline'), b.by ? el('cite', { text: b.by }) : null]); },
    term: function (b) { return rich('**' + b.name + '** — ' + b.text); },
    list: function (b) { return el('div', {}, [b.title ? el('h3', { class: 'lb-sub', text: b.title }) : null, list(b.items)]); },
    chain: function (b) { return el('ol', { class: 'lb-chain' }, b.items.map(function (i) { return el('li', {}, [rich(i, 'lb-inline')]); })); },
    dates: function (b) {
      var wide = b.items.some(function (i) { return i.year.length > 5; });
      return el('ol', { class: 'lb-dates' + (wide ? ' is-wide' : '') }, b.items.map(function (i) {
        return el('li', {}, [el('b', { text: i.year }), rich(i.text, 'lb-inline')]);
      }));
    },
    compare: function (b) {
      return el('div', { class: 'lb-compare' }, b.columns.map(function (c) {
        return el('div', { class: c.tone ? 'is-' + c.tone : '' }, [el('h3', { class: 'lb-sub', text: c.title }), list(c.items)]);
      }));
    },
    table: function (b) {
      function row(tag, cells, first) {
        return el('tr', {}, cells.map(function (c, i) {
          var cell = el(i ? tag : first, i ? (tag === 'th' ? { scope: 'col' } : {}) : (first === 'th' ? { scope: 'row' } : {}));
          cell.appendChild(rich(c, 'lb-inline'));
          return cell;
        }));
      }
      return el('table', { class: 'lb-table' }, [
        el('thead', {}, [row('th', [''].concat(b.head), 'td')]),
        el('tbody', {}, b.rows.map(function (r) { return row('td', r, 'th'); }))
      ]);
    },
    people: function (b) {
      return el('div', { class: 'lb-people' }, b.items.map(function (i) {
        return el('div', { class: 'lb-person' }, [
          i.image ? el('img', { src: src(i.image), alt: '' }) : el('span', { class: 'lb-person-no', text: i.name.charAt(0), 'aria-hidden': 'true' }),
          el('div', {}, [el('b', { text: i.name }), i.note ? el('span', { class: 'lb-muted', text: i.note }) : null, rich(i.text, 'lb-inline')])
        ]);
      }));
    }
  };
  function list(items) {
    return el('ul', { class: 'lb-list' }, items.map(function (i) { return el('li', {}, [rich(i, 'lb-inline')]); }));
  }

  /* ---------------- Карточка ----------------
     Картинка или карта — сбоку на ПК и сверху на телефоне, рядом текст из блоков. */
  function card(step) {
    var text = el('div', { class: 'lb-body' }, [
      step.year ? el('div', { class: 'lb-year', text: step.year }) : null,
      el('h2', { class: 'lb-title', text: step.title })
    ].concat(step.blocks.map(function (b) { return BLOCKS[b.t](b); })));
    return el('article', { class: 'lb-card lb-page' + (step.media ? ' has-media' : '') }, [step.media ? media(step.media) : null, text]);
  }

  var calm = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // Переставить узлы так, чтобы они доехали до новых мест, а не прыгнули.
  function glide(nodes, change) {
    var was = nodes.map(function (n) { return n.getBoundingClientRect().top; });
    change();
    if (calm || !Element.prototype.animate) return;
    nodes.forEach(function (n, i) {
      var d = was[i] - n.getBoundingClientRect().top;
      if (d) n.animate([{ transform: 'translateY(' + d + 'px)' }, { transform: 'none' }], { duration: 260, easing: 'cubic-bezier(.2,.8,.3,1)' });
    });
  }

  /* Порядок событий: строки ездят по списку. Мышью тянут за любое место, пальцем —
     за ручку слева (за остальное страница прокручивается), без перетаскивания — стрелками. */
  function orderForm(step, area, finish) {
    var mixed = shuffled(step.items.map(function (_, i) { return i; }));
    // Случайно выпал верный порядок — сдвигаем, иначе задания нет.
    if (mixed.every(function (v, i) { return v === i; })) mixed.push(mixed.shift());
    var box = el('div', { class: 'lb-order', 'data-noswipe': '' }), over = false;
    var submit = el('button', { type: 'button', class: 'game-btn game-btn--main lb-check', text: 'Проверить' });

    function rows() { return Array.prototype.slice.call(box.children); }
    function edges() {
      rows().forEach(function (r, i, all) {
        r.querySelector('.is-up').disabled = over || i === 0;
        r.querySelector('.is-down').disabled = over || i === all.length - 1;
      });
    }
    function move(row, dir) {
      var other = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
      if (over || !other) return;
      glide([row, other], function () { box.insertBefore(other, dir < 0 ? row.nextElementSibling : row); });
      edges();
    }

    mixed.forEach(function (i) {
      var grip = el('span', { class: 'lb-grip', 'aria-hidden': 'true', text: '⠿' });
      function arrow(cls, sign, name, dir) {
        var b = el('button', { type: 'button', class: 'lb-move ' + cls, 'aria-label': name + ': ' + step.items[i], text: sign });
        b.addEventListener('click', function () { move(row, dir); });
        return b;
      }
      var row = el('div', { class: 'lb-order-row' }, [grip, el('span', { class: 'lb-order-text', text: step.items[i] }),
        arrow('is-up', '↑', 'Выше', -1), arrow('is-down', '↓', 'Ниже', 1)]);
      row.i = i;
      var y0 = null;
      row.addEventListener('pointerdown', function (e) {
        if (over || e.button !== 0 || e.target.closest('button') || (e.pointerType !== 'mouse' && e.target !== grip)) return;
        y0 = e.pageY;
        row.setPointerCapture(e.pointerId);
        row.classList.add('is-drag');
      });
      row.addEventListener('pointermove', function (e) {
        if (y0 === null) return;
        var dy = e.pageY - y0, dir = dy < 0 ? -1 : 1;
        var other = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
        // Двигаем соседа, а не саму строку: перестановка узла сорвала бы захват указателя.
        while (other && Math.abs(dy) > (other.offsetHeight + 8) / 2) {
          var was = row.offsetTop;
          glide([other], function () { box.insertBefore(other, dir < 0 ? row.nextElementSibling : row); });
          y0 += row.offsetTop - was;
          dy = e.pageY - y0;
          if (dy * dir <= 0) break;
          other = dir < 0 ? row.previousElementSibling : row.nextElementSibling;
        }
        row.style.transform = 'translateY(' + dy + 'px)';
      });
      function drop() {
        if (y0 === null) return;
        y0 = null;
        glide([row], function () { row.style.transform = ''; });
        row.classList.remove('is-drag');
        edges();
      }
      row.addEventListener('pointerup', drop);
      row.addEventListener('pointercancel', drop);
      box.appendChild(row);
    });
    edges();

    submit.addEventListener('click', function () {
      over = true;
      var all = rows(), right = 0;
      all.forEach(function (r, at) {
        var ok = r.i === at;
        if (ok) right++;
        r.classList.add(ok ? 'is-ok' : 'is-bad');
      });
      submit.remove();
      box.classList.add('is-over');
      // Ошибся — строки сами съезжаются в верный порядок.
      glide(all, function () {
        all.slice().sort(function (a, b) { return a.i - b.i; }).forEach(function (r) { box.appendChild(r); });
      });
      finish(right === all.length, right === all.length ? '' : 'Пока нет. Вот верный порядок');
    });
    area.appendChild(box);
    area.appendChild(submit);
  }

  /* «Верно — неверно»: карточка тренажёра суждений (statement-card.js), только
     ответ проверяем здесь. Вопрос засчитан, если верны все суждения. */
  function statements(step, done, opts) {
    var cast = window.PTStatementCast, names = Object.keys(cast.characters);
    var stage = el('div', { 'data-noswipe': '' });
    var list = shuffled(step.items), right = 0;
    function any(from) { return from[Math.floor(Math.random() * from.length)]; }

    function show(at) {
      var item = list[at], who = any(names), lines = cast.lines[who], last = at === list.length - 1;
      window.PTStatementCard.show({
        stage: stage,
        card: { who: who, intro: any(lines.intro), text: item.text },
        about: 'Суждение ' + (at + 1) + ' из ' + list.length,
        characters: cast.characters,
        shark: cast.shark,
        lastLabel: opts.lastLabel || 'Дальше',
        answer: function (answer) {
          var ok = answer === String(item.ok);
          if (ok) right++;
          return Promise.resolve({ finished: last, result: {
            correct: ok,
            is_true: item.ok,
            reaction: any(item.ok ? lines.right : lines.wrong),
            explanation: item.why.split('**').join(''),
            say: any(cast.say[ok ? 'right' : answer === 'unknown' ? 'unknown' : item.ok ? 'wrong_true' : 'wrong_false'])
          } });
        },
        extra: function () {
          return last ? el('div', { class: 'lb-after lb-score' }, [el('span', { text: 'Верных ответов: ' + right + ' из ' + list.length })]) : null;
        },
        shown: function () { if (last) done(right === list.length); },
        next: function () { if (last) opts.next(); else show(at + 1); }
      });
    }
    show(0);
    return el('article', { class: 'lb-kind-check lb-statements', 'aria-label': step.question }, [stage]);
  }

  /* ---------------- Вопрос ----------------
     Только по уже прочитанному. done(correct) зовётся один раз — после ответа.
     opts: next() — дальше, lastLabel — подпись; нужны «верно — неверно», там кнопка своя. */
  function question(step, done, opts) {
    var form = step.form || 'choice';
    if (form === 'tf') return statements(step, done, opts);
    var area = el('div', { class: 'lb-answers' });
    var after = el('div', { class: 'lb-after', role: 'status' });
    var finished = false;

    function finish(correct, head) {
      if (finished) return;
      finished = true;
      after.className = 'lb-after is-on ' + (correct ? 'is-ok' : 'is-bad');
      after.appendChild(el('b', { class: 'lb-after-head', text: head || (correct ? 'Верно!' : 'Пока нет') }));
      if (step.why) after.appendChild(rich(step.why));
      animate(after, { y: 10 });
      after.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      done(correct);
    }

    if (form === 'choice') {
      var order = shuffled(step.options.map(function (_, i) { return i; }));
      var buttons = order.map(function (i) {
        var b = el('button', { type: 'button', class: 'lb-option', text: step.options[i] });
        b.addEventListener('click', function () {
          if (finished) return;
          buttons.forEach(function (other, n) {
            other.disabled = true;
            if (order[n] === step.answer) other.classList.add('is-ok');
          });
          if (i !== step.answer) b.classList.add('is-bad');
          finish(i === step.answer);
        });
        area.appendChild(b);
        return b;
      });
    }

    if (form === 'map') {
      var frame = el('div', { class: 'lb-frame lb-frame-quiz' }, [el('img', { src: src(step.image), alt: 'Карта' })]);
      var points = step.spots.map(function (s, i) {
        var d = el('button', { type: 'button', class: 'lb-dot', 'aria-label': s.name || 'Точка ' + (i + 1), style: 'left:' + s.x + '%;top:' + s.y + '%' });
        d.addEventListener('click', function () {
          if (finished) return;
          points.forEach(function (o) { o.disabled = true; });
          points[step.answer].classList.add('is-ok');
          if (i !== step.answer) d.classList.add('is-bad');
          finish(i === step.answer);
        });
        frame.appendChild(d);
        return d;
      });
      area.appendChild(frame);
    }

    if (form === 'order') orderForm(step, area, finish);

    return el('article', { class: 'lb-card lb-kind-' + step.kind }, [
      el('div', { class: 'lb-label', text: 'Проверь себя' }),
      el('h2', { class: 'lb-title', text: step.question }),
      step.quote ? BLOCKS.quote({ text: step.quote }) : null,
      form === 'choice' && step.image ? el('img', { class: 'lb-q-img', src: src(step.image), alt: '' }) : null,
      form === 'order' ? el('p', { class: 'lb-hint', text: 'Самое раннее — наверху. Перетаскивай или двигай стрелками.' })
        : form === 'map' ? el('p', { class: 'lb-hint', text: 'Нажми на точку на карте.' }) : null,
      area, after
    ]);
  }

  window.PTLibrary = { el: el, rich: rich, card: card, question: question, post: post, animate: animate };
})();
