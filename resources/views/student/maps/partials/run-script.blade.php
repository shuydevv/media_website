{{-- Скрипт этапа карты. Задания собираются из данных карты (window.MP_DATA):
     знакомство (этап 1–2): обзор → цифры по одной → «Запомнить» → проверка
     с подсказками; этап 3: «Что за карта?», вписать подпись, немая карта;
     этап 4: пропуски в «Запомнить», «Где карта …?», задание ЕГЭ; этап 5 —
     задания ЕГЭ из банка; повторение — понемногу всего.
     Знакомство учит кусками: 3 цифры → сразу спросить их → следующие 3;
     «Что запомнить» — по строчке с пояснением (notes). Верный ответ без
     пояснения — автопереход; ошибка — разбор, «Дальше» и повтор вопроса
     в конце этапа (повтор в счёт не идёт). --}}
<script>
document.addEventListener('DOMContentLoaded', () => {
  const D = window.MP_DATA, M = D.map;
  const screen = document.getElementById('mp-screen');
  const bar = document.getElementById('mp-bar');
  const count = document.getElementById('mp-count');
  const started = Date.now();

  const esc = (s) => String(s ?? '').replace(/[&<>"]/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]));
  const shuffle = (a) => { a = a.slice(); for (let i = a.length - 1; i > 0; i--) { const j = Math.floor(Math.random() * (i + 1)); [a[i], a[j]] = [a[j], a[i]]; } return a; };
  const core = (s) => String(s).replace(/\s*\([^)]*\)/g, '').trim();
  const norm = (s) => String(s).toLowerCase().replace(/ё/g, 'е').replace(/[^a-zа-я0-9]/g, '');
  const strip = (s) => norm(String(s).replace(/^(р\.|река|оз\.|озеро|г\.|город|мыс)\s*/i, ''));
  const lev = (a, b) => {
    const m = a.length, n = b.length; if (Math.abs(m - n) > 2) return 3;
    let prev = Array.from({ length: n + 1 }, (_, j) => j);
    for (let i = 1; i <= m; i++) { const cur = [i]; for (let j = 1; j <= n; j++) cur[j] = Math.min(prev[j] + 1, cur[j - 1] + 1, prev[j - 1] + (a[i - 1] === b[j - 1] ? 0 : 1)); prev = cur; }
    return prev[n];
  };
  const matches = (input, answers) => {
    const x = strip(input); if (!x) return false;
    return answers.some((a) => {
      for (const y of [strip(a), norm(a)]) {
        if (!y) continue;
        if (x === y) return true;
        if (y.length >= 5 && lev(x, y) <= (y.length >= 9 ? 2 : 1)) return true;
      }
      return false;
    });
  };

  const points = M.points || [];
  const withXY = points.filter((p) => (p.spots || []).length);
  const at = (p) => (p.spots || [])[0];
  const remember = M.remember || [];
  const marks = M.marks || [];
  const tasks = shuffle(M.tasks || []);
  // Одинаковые подписи под разными цифрами (так бывает в шпаргалке) — любая из них верна.
  const labelOf = (key) => core((points.find((p) => p.key === key) || {}).label || '');
  const sameLabel = (a, b) => a === b || norm(labelOf(a)) === norm(labelOf(b));
  const ownPic = () => (M.variants && M.variants.length ? shuffle(M.variants)[0].url : M.image);

  // Неверные варианты подписи: сначала с этой же карты, потом с соседних.
  const labelOptions = (right) => {
    const r = core(right);
    const pool = shuffle(points.map((p) => core(p.label))).concat(shuffle((D.labels || []).map(core)));
    const out = [];
    for (const l of pool) if (l && norm(l) !== norm(r) && !out.some((o) => norm(o) === norm(l))) { out.push(l); if (out.length === 3) break; }
    return shuffle([r, ...out]);
  };

  // Строка «Запомнить» «А — Б» (ровно один разделитель) → пропуск на месте Б.
  // Длинные хвосты и строки с несколькими «—» не годятся: вариант ответа
  // превращается в абзац, а неверные варианты — в бессмыслицу.
  const notes = M.notes || [];
  const split = (line) => {
    const parts = String(line).split(/\s+—\s+|:\s+/);
    if (parts.length !== 2) return null;
    const [h, a] = parts.map((x) => x.trim());
    if (h.length < 2 || core(a).length < 2 || core(a).length > 42) return null;
    return { head: h, answer: core(a), full: a };
  };
  const isYear = (t) => /^\d{3,4}\b/.test(t);
  const clozes = shuffle(remember.map((line, i) => { const c = split(line); return c && { ...c, note: notes[i] || '' }; }).filter(Boolean));
  const factTails = shuffle((D.facts || []).map((l) => (split(l) || {}).answer).filter(Boolean));
  // К цифре — строки «Запомнить», пояснение к которым на неё ссылается («цифра 3»).
  const linesFor = (key) => remember.map((r, i) => ({ r, n: notes[i] || '' }))
    .filter((x) => new RegExp('цифр[аы] ' + key + '(?!\\d)').test(x.n));

  // ---------- Сборка шагов этапа ----------
  const steps = [];
  const add = (kind, data = {}) => steps.push({ kind, ...data });
  const S = D.stage;
  const PA = shuffle(points);
  const addPointChecks = (n, typed) => {
    PA.slice(0, n).forEach((p, i) => {
      if (!typed && i % 2 === 0 && at(p)) add('where', { p });
      else add(typed ? 'type' : 'what', { p });
    });
  };
  const addTasks = (n) => tasks.slice(0, n).forEach((t) => add('task', { t }));

  if (S === 2) {
    // Учим кусками по 3 цифры: показали → сразу спросили → следующие.
    add('intro');
    for (let i = 0; i < points.length; i += 3) {
      const part = points.slice(i, i + 3);
      add('tour', { from: i, part });
      shuffle(part).forEach((p) => add(at(p) ? 'where' : 'what', { p }));
    }
    if ((M.keys || []).length) add('keys');
    remember.forEach((r, i) => add('fact', { i }));
    clozes.slice(0, 3).forEach((c) => add('cloze', { c }));
    if (points.length >= 4) shuffle(points).slice(0, 2).forEach((p) => add('what', { p }));
    if (points.length < 3) add('recognize');
  } else if (S === 3) {
    add('recognize');
    addPointChecks(Math.min(3, points.length), true);
    if (withXY.length >= 3) add('blank');
    if (points.length < 2) { clozes.slice(0, 2).forEach((c) => add('cloze', { c })); addTasks(2); }
  } else if (S === 4) {
    clozes.slice(0, 3).forEach((c) => add('cloze', { c }));
    if ((D.decoys || []).length) add('pick');
    addTasks(1);
    if (steps.length < 4) addPointChecks(4 - steps.length, false);
    if (steps.length < 3) add('recognize');
  } else if (S === 5) {
    addTasks(4);
    if (steps.length < 3) { add('recognize'); addPointChecks(3 - steps.length + 1, true); }
  } else {
    add('recognize');
    addPointChecks(Math.min(2, points.length), true);
    addTasks(1);
    if (steps.length < 3) clozes.slice(0, 3 - steps.length).forEach((c) => add('cloze', { c }));
  }

  let idx = 0, correct = 0, total = 0;

  const progress = () => {
    bar.style.width = Math.round((idx / steps.length) * 100) + '%';
    count.textContent = (idx + 1) + ' / ' + steps.length;
  };

  // Карта с точками. opts: tap(key, el), on (key), tags (bool).
  const mapBox = (src, opts = {}) => {
    const box = document.createElement('div');
    box.className = 'mp-map' + (opts.tap ? ' is-tap' : '');
    box.style.setProperty('--mh', opts.mh || '62vh');
    box.innerHTML = '<img src="' + esc(src) + '" alt="">';
    if (src === M.image && opts.spots !== false) {
      withXY.forEach((p) => p.spots.forEach(([x, y, d]) => {
        const s = document.createElement('button');
        s.type = 'button'; s.className = 'mp-spot'; s.dataset.key = p.key;
        s.style.left = x + '%'; s.style.top = y + '%';
        s.style.setProperty('--sd', (d || 4) + '%');
        if (opts.on === p.key) s.classList.add('is-on');
        if (opts.tap) s.addEventListener('click', () => opts.tap(p.key, s, box)); else s.tabIndex = -1;
        box.appendChild(s);
      }));
    }
    (opts.marks || []).forEach(([x, y, w, h]) => {
      const m = document.createElement('i'); m.className = 'mp-mark';
      m.style.left = (x - 1) + '%'; m.style.top = (y - 1) + '%'; m.style.width = (w + 2) + '%'; m.style.height = (h + 2) + '%';
      box.appendChild(m);
    });
    return box;
  };

  const nextBtn = (label = 'Дальше', cb = () => go(idx + 1)) => {
    const wrap = document.createElement('div'); wrap.className = 'mp-actions';
    const b = document.createElement('button'); b.type = 'button'; b.className = 'mp-btn'; b.textContent = label;
    b.addEventListener('click', cb); wrap.appendChild(b);
    return wrap;
  };

  const feedback = (ok, rightText, extra) => {
    const fb = document.createElement('div');
    fb.className = 'mp-fb ' + (ok ? 'mp-fb--ok' : 'mp-fb--bad');
    fb.innerHTML = (ok ? 'Верно 👍' : 'Не так. Правильно: <b>' + esc(rightText) + '</b>') + (extra ? '<small>' + esc(extra) + '</small>' : '');
    return fb;
  };

  // Верно и читать нечего — сам переходит дальше. Ошибка — вопрос вернётся
  // в конце этапа (один раз, в счёт не идёт).
  let timer = null;
  const answered = (ok, rightText, extra) => {
    const st = steps[idx];
    if (!st.retry) { total++; if (ok) correct++; }
    if (!ok && !st.retry && !['blank', 'task', 'pick'].includes(st.kind)) steps.push({ ...st, retry: true });
    screen.appendChild(feedback(ok, rightText, extra));
    if (ok && !extra) {
      // Как в тренажёре терминов: полоска заполняется за время ожидания, «Дальше» — сразу.
      const my = idx, delay = 1400;
      const bar = document.createElement('div'); bar.className = 'mp-next';
      bar.innerHTML = '<div class="mp-next-row"><span>Следующее задание</span><button type="button">Дальше</button></div><div class="mp-next-track"><i></i></div>';
      screen.appendChild(bar);
      const fill = bar.querySelector('i');
      if (window.gsap) gsap.fromTo(fill, { width: '0%' }, { width: '100%', duration: delay / 1000, ease: 'none' });
      else { fill.style.transition = 'width ' + delay + 'ms linear'; requestAnimationFrame(() => { fill.style.width = '100%'; }); }
      bar.querySelector('button').addEventListener('click', () => { if (idx === my) go(idx + 1); });
      timer = setTimeout(() => { if (idx === my) go(idx + 1); }, delay);
      return;
    }
    const n = nextBtn(idx + 1 < steps.length ? 'Дальше' : 'Готово');
    screen.appendChild(n);
    n.querySelector('button').focus({ preventScroll: true });
  };

  const head = (q, sub) => (steps[idx] && steps[idx].retry ? '<div class="mp-q-sub">🔁 Ещё раз — здесь была ошибка</div>' : '')
    + '<div class="mp-q">' + q + '</div>' + (sub ? '<div class="mp-q-sub">' + sub + '</div>' : '');

  const choice = (options, right, onDone) => {
    const box = document.createElement('div'); box.className = 'mp-opts';
    options.forEach((o) => {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'mp-opt'; b.textContent = o;
      b.addEventListener('click', () => {
        if (box.classList.contains('is-done')) return;
        box.classList.add('is-done');
        const ok = norm(o) === norm(right);
        b.classList.add(ok ? 'is-ok' : 'is-bad');
        if (!ok) [...box.children].forEach((c) => { if (norm(c.textContent) === norm(right)) c.classList.add('is-ok'); });
        onDone(ok);
      });
      box.appendChild(b);
    });
    return box;
  };

  const typed = (answers, onDone, placeholder = 'Ответ') => {
    const f = document.createElement('form'); f.className = 'mp-actions'; f.style.justifyContent = 'stretch';
    f.innerHTML = '<input class="mp-input" autocomplete="off" placeholder="' + esc(placeholder) + '"><button class="mp-btn" type="submit">Ответить</button>';
    const input = f.querySelector('input');
    f.addEventListener('submit', (e) => {
      e.preventDefault();
      if (!input.value.trim()) return;
      input.disabled = true; f.querySelector('button').remove();
      onDone(answers(input.value));
    });
    setTimeout(() => input.focus({ preventScroll: true }), 50);
    return f;
  };

  // ---------- Шаги ----------
  const render = {
    intro() {
      screen.innerHTML = head('🧭 ' + esc(M.title), esc([M.date, 'Посмотри на карту целиком: что за земли, где моря и реки, куда идут стрелки. Дальше пройдём по цифрам.'].filter(Boolean).join(' · ')));
      screen.appendChild(mapBox(M.image, { spots: false }));
      screen.appendChild(nextBtn());
    },
    tour(st) {
      // Кусок из 3 цифр. ПК: карта слева, справа пройденные цифры, у текущей —
      // пояснение под подписью. Телефон: подпись и пояснение — под картой.
      const seen = points.slice(0, st.from + st.part.length);
      const noteOf = (key) => linesFor(key).map((x) => x.n).join(' ');
      const draw = (p) => {
        screen.innerHTML = head('Цифры на карте', 'Цифры ' + (st.from + 1) + '–' + (st.from + st.part.length) + ' из ' + points.length + ' · потом сразу спросим');
        const split = document.createElement('div'); split.className = 'mp-split';
        const left = document.createElement('div');
        left.appendChild(mapBox(M.image, { on: p.key, tap: (key) => { const q = seen.find((x) => x.key === key); if (q) draw(q); } }));
        const cap = document.createElement('div'); cap.className = 'mp-tour-cap mp-fade';
        cap.innerHTML = '<span class="mp-key">' + esc(p.key) + '</span> ' + esc(p.label) + (noteOf(p.key) ? '<small class="mp-note">' + esc(noteOf(p.key)) + '</small>' : '');
        left.appendChild(cap);
        const right = document.createElement('div');
        const list = document.createElement('ul'); list.className = 'mp-list';
        list.innerHTML = seen.map((q) => '<li data-key="' + esc(q.key) + '" class="' + (q.key === p.key ? 'is-on' : '') + '"><span class="mp-key">' + esc(q.key) + '</span><span>' + esc(q.label)
          + (noteOf(q.key) ? '<span class="mp-li-note">' + esc(noteOf(q.key)) + '</span>' : '') + '</span></li>').join('');
        list.querySelectorAll('li').forEach((li) => li.addEventListener('click', () => draw(seen.find((x) => x.key === li.dataset.key))));
        right.appendChild(list);
        const pos = st.part.indexOf(p);
        const more = pos >= 0 && pos + 1 < st.part.length;
        const nav = nextBtn(more ? 'Следующая цифра' : 'Проверить себя', () => { if (more) draw(st.part[pos + 1]); else go(idx + 1); });
        right.appendChild(nav);
        split.appendChild(left); split.appendChild(right);
        screen.appendChild(split);
      };
      draw(st.part[0]);
    },
    keys() {
      screen.innerHTML = head('Знаки на карте') + '<ul class="mp-list">' + M.keys.map((k) => '<li><span class="mp-key">' + esc(k.key) + '</span><span>' + esc(k.label) + '</span></li>').join('') + '</ul>';
      screen.appendChild(nextBtn());
    },
    fact(st) {
      // «Что запомнить» по одной строке: сама строка + пояснение, что она значит.
      const r = remember[st.i], n = notes[st.i] || '';
      screen.innerHTML = head('Что запомнить', (st.i + 1) + ' из ' + remember.length);
      const card = document.createElement('div'); card.className = 'mp-fact mp-fade';
      card.innerHTML = '<b>' + esc(r) + '</b>' + (n ? '<p>' + esc(n) + '</p>' : '');
      screen.appendChild(card);
      const m = (n.match(/цифр[аы] (\d+)/) || [])[1];
      const p = m && points.find((x) => x.key === m && at(x));
      screen.appendChild(mapBox(M.image, { on: p ? p.key : null, marks: marks[st.i] || [], mh: '52vh' }));
      screen.appendChild(nextBtn(st.i + 1 < remember.length ? 'Понятно' : 'Проверить себя'));
    },
    where(st) {
      screen.innerHTML = head('Где на карте: ' + esc(core(st.p.label)) + '?', 'Нажми на нужную цифру');
      let done = false;
      const box = mapBox(M.image, { tap: (key, el, b) => {
        if (done) return; done = true;
        const ok = sameLabel(key, st.p.key);
        el.classList.add(ok ? 'is-ok' : 'is-bad');
        if (!ok) b.querySelectorAll('.mp-spot[data-key="' + CSS.escape(st.p.key) + '"]').forEach((x) => x.classList.add('is-ok'));
        answered(ok, 'цифра ' + st.p.key);
      } });
      screen.appendChild(box);
    },
    what(st) {
      screen.innerHTML = head('Что обозначено цифрой ' + esc(st.p.key) + '?');
      screen.appendChild(mapBox(M.image, { on: st.p.key }));
      const right = core(st.p.label);
      screen.appendChild(choice(labelOptions(st.p.label), right, (ok) => answered(ok, right, !ok && st.p.label !== right ? st.p.label : '')));
    },
    type(st) {
      screen.innerHTML = head('Что обозначено цифрой ' + esc(st.p.key) + '?', 'Впиши сам — без вариантов');
      screen.appendChild(mapBox(M.image, { on: st.p.key }));
      const right = core(st.p.label);
      screen.appendChild(typed((v) => matches(v, [right, st.p.label]), (ok) => answered(ok, st.p.label)));
    },
    recognize() {
      const src = S >= 3 ? ownPic() : M.image;
      screen.innerHTML = head('Что за событие на этой карте?', src !== M.image ? 'Карта другая, чем в шпаргалке, — как на экзамене' : '');
      screen.appendChild(mapBox(src, { spots: false }));
      const opts = shuffle([M.topic, ...shuffle((D.topics || []).filter((t) => t !== M.topic)).slice(0, 3)]);
      screen.appendChild(choice(opts, M.topic, (ok) => answered(ok, M.topic)));
    },
    cloze(st) {
      const c = st.c;
      screen.innerHTML = '<div class="mp-q-sub">Закончи строчку из «Что запомнить»</div><div class="mp-q mp-q--big">' + esc(c.head) + ' — …</div>';

      // Неверные варианты — того же рода (год к году, слова к словам), сначала с этой карты.
      const kind = isYear(c.answer);
      const same = (t) => isYear(t) === kind && norm(t) !== norm(c.answer);
      const pool = clozes.filter((x) => x !== c).map((x) => x.answer).filter(same)
        .concat(factTails.filter(same))
        .filter((t, i, a) => a.findIndex((x) => norm(x) === norm(t)) === i).slice(0, 3);
      if (pool.length < 2) {
        screen.appendChild(typed((v) => matches(v, [c.answer, c.full]), (ok) => answered(ok, c.full, c.note)));
        return;
      }
      const capt = document.createElement('div'); capt.className = 'mp-opts-cap'; capt.textContent = 'Варианты ответа';
      screen.appendChild(capt);
      screen.appendChild(choice(shuffle([c.answer, ...pool]), c.answer, (ok) => answered(ok, c.full, c.note)));
    },
    pick() {
      screen.innerHTML = head('Где карта «' + esc(M.topic) + '»?');
      const mine = ownPic();
      const pics = shuffle([{ url: mine, ok: true }, ...shuffle(D.decoys).slice(0, 2).map((d) => ({ url: d.url, ok: false, topic: d.topic }))]);
      const box = document.createElement('div'); box.className = 'mp-pics';
      let done = false;
      pics.forEach((p) => {
        const b = document.createElement('button'); b.type = 'button';
        b.innerHTML = '<img src="' + esc(p.url) + '" alt="">';
        b.addEventListener('click', () => {
          if (done) return; done = true;
          b.classList.add(p.ok ? 'is-ok' : 'is-bad');
          if (!p.ok) [...box.children].forEach((c, i) => { if (pics[i].ok) c.classList.add('is-ok'); });
          answered(p.ok, 'подсвечена зелёным', p.ok ? '' : 'Ты выбрал карту «' + p.topic + '»');
        });
        box.appendChild(b);
      });
      screen.appendChild(box);
    },
    task(st) {
      const t = st.t;
      screen.innerHTML = head('Задание ЕГЭ', 'Из банка заданий');
      const imgs = document.createElement('div'); imgs.className = 'mp-task-imgs';
      imgs.innerHTML = (t.images || []).map((u) => '<img src="' + esc(u) + '" alt="">').join('');
      screen.appendChild(imgs);
      const txt = document.createElement('div'); txt.className = 'mp-task-text'; txt.textContent = t.text;
      screen.appendChild(txt);
      const digits = /^\d+$/.test(String(t.answer).trim());
      const check = (v) => {
        if (digits) {
          const a = String(t.answer).replace(/\D/g, ''), x = String(v).replace(/\D/g, '');
          return t.line === 12 || a.length > 1 ? [...a].sort().join('') === [...x].sort().join('') : a === x;
        }
        return matches(v, [t.answer, ...(t.alts || [])]);
      };
      const shown = digits ? t.answer : t.answer.charAt(0).toUpperCase() + t.answer.slice(1);
      screen.appendChild(typed(check, (ok) => answered(ok, shown, t.decision), digits ? 'Цифры ответа' : 'Ответ'));
    },
    blank() {
      const items = shuffle(withXY).slice(0, 6);
      let sel = null, placed = 0, firstTry = 0;
      const missed = new Set();
      screen.innerHTML = head('Немая карта', 'Выбери подпись, потом нажми на её цифру на карте');
      const chips = document.createElement('div'); chips.className = 'mp-chips';
      items.forEach((p) => {
        const b = document.createElement('button'); b.type = 'button'; b.textContent = core(p.label); b.dataset.key = p.key;
        b.addEventListener('click', () => { [...chips.children].forEach((c) => c.classList.remove('is-on')); b.classList.add('is-on'); sel = p.key; });
        chips.appendChild(b);
      });
      screen.appendChild(chips);
      const box = mapBox(M.image, { tap: (key, el) => {
        if (!sel) return;
        const chip = chips.querySelector('[data-key="' + CSS.escape(sel) + '"]');
        if (sameLabel(key, sel)) {
          el.classList.add('is-ok');
          const tag = document.createElement('span'); tag.className = 'mp-spot-tag'; tag.textContent = chip.textContent; el.appendChild(tag);
          chip.classList.remove('is-on'); chip.classList.add('is-done');
          if (missed.has(sel)) chip.classList.add('is-miss'); else firstTry++;
          sel = null; placed++;
          if (placed === items.length) {
            // Немая карта весит столько, сколько подписей; answered() добавит ещё одну.
            const ok = firstTry >= items.length - 1;
            total += items.length - 1; correct += firstTry - (ok ? 1 : 0);
            answered(ok, 'с первой попытки ' + firstTry + ' из ' + items.length);
          }
        } else {
          missed.add(sel);
          el.classList.add('is-bad'); setTimeout(() => el.classList.remove('is-bad'), 600);
        }
      } });
      screen.appendChild(box);
    },
  };

  // ---------- Ход этапа ----------
  const go = (i) => {
    clearTimeout(timer);
    idx = i;
    if (idx >= steps.length) return finish();
    progress();
    screen.classList.remove('mp-fade'); void screen.offsetWidth; screen.classList.add('mp-fade');
    render[steps[idx].kind](steps[idx]);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const finish = async () => {
    bar.style.width = '100%';
    count.textContent = '';
    screen.innerHTML = '<div class="mp-result"><div class="mp-muted">Сохраняем…</div></div>';
    const t = Math.max(total, 1);
    let res = null;
    try {
      const r = await fetch(D.finishUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
        body: JSON.stringify({ stage: D.stage, correct: Math.min(correct, t), total: t, seconds: Math.round((Date.now() - started) / 1000) }),
      });
      res = await r.json();
      if (!r.ok) throw new Error(res.error || 'error');
    } catch (e) {
      screen.innerHTML = '<div class="mp-result"><div class="mp-title">Не получилось сохранить</div><p class="mp-muted">Проверь интернет и открой карту ещё раз.</p></div>';
      screen.appendChild(nextBtn('К карте', () => { location.href = D.backUrl; }));
      return;
    }
    const pct = Math.round((correct / t) * 100);
    const due = new Date(res.due_on + 'T00:00:00');
    const when = due.toLocaleDateString('ru-RU', { day: 'numeric', month: 'long' });
    let title, note;
    if (D.stage === 6) { title = res.passed ? 'Карта на месте 💪' : 'Карта подзабылась'; note = res.passed ? 'Следующее повторение — ' + when : 'Повторим её завтра с этапа «Без подсказок».'; }
    else if (res.passed) { title = res.mastered ? 'Карта освоена! 🏆' : 'Этап пройден 🎉'; note = res.mastered ? 'Повторение — ' + when : 'Следующий этап — ' + when; }
    else { title = 'Почти!'; note = 'Нужно 70 % верных. Этап повторим завтра.'; }
    screen.innerHTML = '<div class="mp-result"><div class="mp-ring" style="--p:' + pct + '"><span>' + correct + '/' + t + '</span></div>'
      + '<div class="mp-title">' + title + '</div><p class="mp-muted" style="margin-top:4px">' + esc(note) + '</p>'
      + (res.corm ? '<p style="margin-top:8px">+' + res.corm + ' корма 🐟</p>' : '') + '</div>';
    const a = document.createElement('div'); a.className = 'mp-actions'; a.style.justifyContent = 'center';
    a.innerHTML = '<a class="mp-btn mp-btn--ghost" href="' + esc(D.backUrl) + '">К карте</a><a class="mp-btn" href="' + esc(D.backUrl.replace(/\/\d+$/, '')) + '">Все карты</a>';
    screen.appendChild(a);
  };

  if (!steps.length) { screen.innerHTML = '<p class="mp-muted">Для этой карты пока нет заданий этого этапа.</p>'; return; }
  go(0);
});
</script>
