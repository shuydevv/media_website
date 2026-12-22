/*
 * «Тикток» в чате трансляции: библиотека роликов, карточка сбора корма в ленте
 * и сам ролик — отдельным слоем поверх страницы, без звука. Подключается до
 * live-chat.js, он создаёт модуль и передаёт свои утилиты (x).
 * Сервер — App\Service\LiveChat\Clips\ChatClips.
 *
 * Время сервер присылает как «осталось N секунд» и «идёт N-я секунда», а не
 * часами: часы у учеников врут. Здесь это сразу переводится в часы браузера.
 */
window.LiveChatClips = function (x) {
  'use strict';
  const { root, cfg, S, isReplay, el, btn, api, url, toast } = x;
  const C = cfg.clips || { goal: 10, per: 5, show: 60 };
  const box = root.closest('.lc-layout');
  const vbox = box ? box.querySelector('.lc-video') : null;
  const host = root.closest('.lc-host');
  const now = () => Date.now() / 1000;
  const mmss = (s) => Math.floor(s / 60) + ':' + String(Math.floor(s % 60)).padStart(2, '0');

  let hidden = false; // ученик выключил ролики у себя
  try { hidden = !!localStorage.getItem('lc-clips-off'); } catch (e) { /* приватный режим */ }
  root.classList.toggle('no-clips', hidden);

  let live = { off: false, waitUntil: 0, round: null };
  let records = []; // запись урока: все сборы с секундами записи

  // ── Карточка в ленте ─────────────────────────────────────────────
  function stamp(c) {
    if (c && c._at === undefined) {
      c._at = now();
      c._end = c._at + (c.left || 0);
      c._start = c.pos === null || c.pos === undefined ? null : c._at - c.pos;
    }
    return c;
  }
  // Что показывать сейчас: collecting | soon | playing | done | failed | cancelled.
  function view(c) {
    if (isReplay) return replayView(c);
    stamp(c);
    let s = c.s;
    if (s === 'shown') {
      const t = now() - c._start;
      s = t < 0 ? 'soon' : t < c.dur ? 'playing' : 'done';
    }
    return { s, c: c.c, names: c.names || [], left: c.paused ? c.left : Math.max(0, c._end - now()) };
  }
  function replayView(c) {
    const r = records.find((i) => i.id === c.id);
    if (!r || S.replayAll) return { s: c.s === 'shown' ? 'done' : c.s, c: c.c, names: c.names || [], left: 0 };
    const t = S.videoTime - S.replayShift;
    const sup = r.sup.filter((p) => p[0] <= t);
    const v = { c: sup.reduce((a, p) => a + p[2], 0), names: Array.from(new Set(sup.map((p) => p[1]))), left: 0 };
    if (r.s === 'shown') v.s = t < r.tStart - 5 ? 'collecting' : t < r.tStart ? 'soon' : t < r.tEnd ? 'playing' : 'done';
    else v.s = t < r.tEnd ? 'collecting' : r.s;
    return v;
  }

  const cormIcon = () => {
    const i = el('img', 'lc-tt-corm');
    i.src = (cfg.corm && cfg.corm.chip) || '';
    i.alt = 'корм';
    return i;
  };
  // «−1 🐟» — картинка корма вместо слова
  function priceBtn(cls, text, fn) {
    const b = btn(cls, text, fn);
    b.append(el('span', 'lc-tt-price', '−1'), cormIcon());
    return b;
  }
  const isStudent = () => !S.me.team && !S.me.guest && !S.me.demo;
  const chatOpen = () => S.state.s === 'open' || S.state.s === 'break';

  // Элементы карточки создаются один раз и дальше только меняются: взносы идут
  // часто, и пересозданная кнопка теряла бы нажатия (см. morph в live-chat.js).
  function card(c0) {
    let c = c0;
    const n = el('div', 'lc-tt');
    const poster = el('div', 'lc-tt-poster');
    if (c.clip && c.clip.r) poster.style.setProperty('--r', c.clip.r);
    if (c.clip && c.clip.poster) {
      const img = el('img');
      img.src = c.clip.poster;
      img.alt = '';
      poster.append(img);
    }
    const info = el('div', 'lc-tt-info');
    const title = el('div', 'lc-tt-title', '🎬 ' + (c.cat || 'Ролик'));
    const bar = el('div', 'lc-tt-bar');
    const fill = el('i');
    bar.append(fill);
    const line = el('div', 'lc-tt-line');
    const mine = el('div', 'lc-tt-mine');
    const act = el('div', 'lc-tt-act');
    const send = async (b, method, name, ok) => {
      b.disabled = true;
      const res = await api(method, url(name, c.id)).catch(() => ({ ok: false, json: {} }));
      b.disabled = false;
      if (!res.ok) toast(res.json.message || 'Не получилось');
      else if (ok) toast(ok);
      x.poll(true);
    };
    const support = priceBtn('lc-btn lc-btn--sm', 'Поддержать', () => send(support, 'POST', 'clipSupport'));
    const top = btn('lc-btn lc-btn--sm', '', () => send(top, 'POST', 'clipTopUp'));
    const stop = btn('lc-ghost', '', () => send(stop, 'DELETE', 'clipStop'));
    act.append(support, top, stop);
    info.append(title, bar, line, mine, act);
    n.append(poster, info);

    const upd = () => {
      const v = view(c);
      const collecting = v.s === 'collecting';
      const rest = Math.max(0, c.goal - v.c);
      n.dataset.s = v.s;
      bar.hidden = !c.goal || !(collecting || v.s === 'soon');
      fill.style.width = (c.goal ? Math.min(100, (v.c / c.goal) * 100) : 100) + '%';
      const who = v.names.length ? v.names.slice(0, 6).join(', ') + (v.names.length > 6 ? ' и ещё ' + (v.names.length - 6) : '') : '';
      let text = '';
      if (collecting) text = v.c + ' из ' + c.goal + (isReplay ? '' : c.paused ? ' · сбор на паузе' : ' · осталось ' + mmss(v.left));
      else if (v.s === 'soon') text = 'Сейчас включится…';
      else if (v.s === 'playing') text = c.goal ? 'На экране! Скинулись: ' + who : 'На экране!';
      else if (v.s === 'done') text = c.back ? 'Убрали с экрана, корм вернулся' : c.goal ? 'Показали. Скинулись: ' + who : 'Показали';
      else if (v.s === 'cancelled') text = 'Сбор отменён, корм вернулся';
      else text = 'Не хватило ' + rest + ' — корм вернулся';
      if (line.textContent !== text) line.textContent = text;
      const me = c.mine && collecting && !isReplay ? 'Вы внесли: ' + c.mine : '';
      if (mine.textContent !== me) mine.textContent = me;
      mine.hidden = !me;
      const open = collecting && !isReplay && chatOpen();
      support.hidden = !(open && isStudent() && !c.paused && S.me.corm > 0 && (c.mine || 0) < C.per && rest > 0);
      top.hidden = !(open && S.me.admin && rest > 0);
      if (top.textContent !== 'Докинуть ' + rest) top.textContent = 'Докинуть ' + rest;
      stop.hidden = !(S.me.admin && !isReplay && (collecting || v.s === 'soon' || v.s === 'playing'));
      const st = collecting ? 'Отменить' : 'Убрать с экрана';
      if (stop.textContent !== st) stop.textContent = st;
      act.hidden = support.hidden && top.hidden && stop.hidden;
    };
    n._card = () => c;
    n._set = (fresh) => { c = stamp(fresh); upd(); };
    n._upd = upd;
    upd();
    return n;
  }
  function updateCards() {
    root.querySelectorAll('.lc-tt').forEach((n) => { if (n._upd) n._upd(); });
  }

  // ── Ролик на экране ──────────────────────────────────────────────
  let show = null;      // {id, clip, start, dur} — что идёт или вот-вот начнётся
  let dismissed = 0;    // закрыли крестиком — до конца этого показа
  let node = null, video = null, barFill = null, tapBtn = null;
  let needTap = false;  // браузер не дал включить сам (iPhone в режиме экономии)
  const files = new Map(); // id ролика → Promise(адрес скачанного файла)

  // Качаем заранее, пока идёт сбор, и вразнобой: сто учеников разом — сотни мегабайт.
  function preload(clip, spread) {
    if (!clip || !clip.src || hidden || !vbox || files.has(clip.id)) return;
    files.set(clip.id, new Promise((resolve) => {
      setTimeout(() => {
        fetch(clip.src).then((r) => (r.ok ? r.blob() : Promise.reject(r.status)))
          .then((b) => resolve(URL.createObjectURL(b))).catch(() => resolve(null));
      }, Math.random() * spread * 1000);
    }));
  }
  function forget(id) {
    const f = files.get(id);
    if (!f) return;
    files.delete(id);
    f.then((u) => { if (u) URL.revokeObjectURL(u); });
  }

  // Вертикальный телефон: видео урока маленькое — ролик над чатом, в углу
  // ленты. Иначе — поверх видео слева (справа в полном экране чат).
  const narrow = window.matchMedia('(max-width: 767px)');
  function place() {
    const html = document.documentElement.classList;
    const overChat = narrow.matches && !html.contains('lc-landscape') && !document.fullscreenElement && !document.webkitFullscreenElement;
    const to = overChat && host ? host : vbox;
    if (node.parentNode !== to) {
      to.append(node);
      node.classList.toggle('is-chat', to === host);
      if (video.src && !needTap) play(); // перенос в другой блок ставит видео на паузу
    }
    settle(html);
  }

  // Ученик перетаскивает ролик мышью или пальцем. Место запоминается в браузере
  // для каждого вида отдельно (страница, полный экран, телефон боком и
  // вертикально) — долей свободного места, чтобы подходило к любому размеру.
  let spots = {};
  try { spots = JSON.parse(localStorage.getItem('lc-clip-pos')) || {}; } catch (e) { /* нет — нет */ }
  let mode = '';
  let drag = null;
  const PAD = 6;
  // Где ролику можно быть: блок «видео + чат»; в полном экране это весь экран.
  function area() {
    const a = x.rectOf(box), p = x.rectOf(node.parentNode);
    return {
      w: Math.max(1, a.width - node.offsetWidth - PAD * 2),
      h: Math.max(1, a.height - node.offsetHeight - PAD * 2),
      dx: a.left + PAD - p.left - node.parentNode.clientLeft, // от угла области к отсчёту left/top
      dy: a.top + PAD - p.top - node.parentNode.clientTop,
    };
  }
  function moveTo(spot) {
    const a = area();
    const css = { left: Math.round(a.dx + spot[0] * a.w) + 'px', top: Math.round(a.dy + spot[1] * a.h) + 'px', right: 'auto', bottom: 'auto', margin: '0' };
    Object.keys(css).forEach((k) => { if (node.style[k] !== css[k]) node.style[k] = css[k]; });
  }
  // Размер — множитель --s к обычному, тоже для каждого вида отдельно.
  let sizes = {};
  try { sizes = JSON.parse(localStorage.getItem('lc-clip-size')) || {}; } catch (e) { /* нет — нет */ }
  const S_MIN = 0.5, S_MAX = 4;
  const scaleNow = () => parseFloat(node.style.getPropertyValue('--s')) || 1;
  // Ставит размер; больше свободного места ролик не вырастет.
  function applyScale(s) {
    s = Math.max(S_MIN, Math.min(S_MAX, Number(s) || 1));
    const v = String(Math.round(s * 1000) / 1000);
    if (node.style.getPropertyValue('--s') !== v) node.style.setProperty('--s', v);
    const a = x.rectOf(box);
    const fit = Math.min((a.width - PAD * 2) / node.offsetWidth, (a.height - PAD * 2) / node.offsetHeight);
    if (fit < 1) node.style.setProperty('--s', String(Math.max(S_MIN, Math.round(s * fit * 1000 - 1) / 1000)));
  }
  function settle(html) {
    if (drag) return;
    mode = node.parentNode === host ? 'phone' : html.contains('lc-landscape') ? 'land' : html.contains('lc-fs') ? 'full' : 'page';
    applyScale(sizes[mode] || 1);
    const s = spots[mode];
    if (Array.isArray(s) && s.length === 2 && s.every((n) => n >= 0 && n <= 1)) moveTo(s);
    else if (node.style.left) ['left', 'top', 'right', 'bottom', 'margin'].forEach((k) => { node.style[k] = ''; });
  }
  // Сменился вид или размер окна — сразу на своё место, не дожидаясь очередного
  // такта. Слушаем window: класс полного экрана live-chat.js ставит раньше, на document.
  ['resize', 'fullscreenchange', 'webkitfullscreenchange'].forEach((t) => window.addEventListener(t, () => { if (node) place(); }));
  // Двигать — одним пальцем или мышью; размер — двумя пальцами (второй можно
  // поставить и рядом с роликом) или мышью за правый нижний уголок.
  function draggable(n, corner) {
    const unit = (v) => Math.max(0, Math.min(1, v));
    const pts = new Map(); // нажатые пальцы: id → [x, y]
    const off = new AbortController();
    n._off = () => off.abort();
    const at = (e) => [x.ptX(e), x.ptY(e)];
    const gap = () => { const [p, q] = [...pts.values()]; return Math.hypot(p[0] - q[0], p[1] - q[1]) || 1; };
    // Ставит ролик левым верхним углом в (l, t) от угла области, не выходя за неё.
    const put = (l, t) => { const a = area(); drag.spot = [unit(l / a.w), unit(t / a.h)]; moveTo(drag.spot); };
    const grab = (e) => { pts.set(e.pointerId, at(e)); try { n.setPointerCapture(e.pointerId); } catch (err) { /* палец уже убрали */ } };
    function pinch() {
      const a = area();
      drag = { kind: 'pinch', d: gap(), s: scaleNow(), cx: n.offsetLeft - a.dx + n.offsetWidth / 2, cy: n.offsetTop - a.dy + n.offsetHeight / 2, spot: null };
      n.classList.add('is-drag');
    }
    n.addEventListener('pointerdown', (e) => {
      if ((e.button && e.pointerType === 'mouse') || e.target.closest('button')) return;
      if (drag && drag.kind !== 'move') return;
      grab(e);
      const [px, py] = at(e);
      const a = area();
      if (corner.contains(e.target) && pts.size === 1) {
        drag = { kind: 'size', x: px, y: py, w: n.offsetWidth, h: n.offsetHeight, s: scaleNow(), l: n.offsetLeft - a.dx, t: n.offsetTop - a.dy, spot: null };
        n.classList.add('is-size');
      } else if (pts.size === 2) pinch();
      else if (pts.size === 1) drag = { kind: 'move', x: px, y: py, l: n.offsetLeft - a.dx, t: n.offsetTop - a.dy, spot: null };
    });
    // Второй палец мимо маленького ролика — тоже щипок.
    window.addEventListener('pointerdown', (e) => {
      if (n !== node || e.pointerType !== 'touch' || !drag || drag.kind !== 'move' || pts.size !== 1 || n.contains(e.target)) return;
      grab(e);
      pinch();
    }, { capture: true, signal: off.signal });
    n.addEventListener('pointermove', (e) => {
      if (!drag || !pts.has(e.pointerId) || n !== node) return;
      pts.set(e.pointerId, at(e));
      const [px, py] = at(e);
      if (drag.kind === 'move') {
        const dx = px - drag.x, dy = py - drag.y;
        if (!drag.spot && Math.hypot(dx, dy) < 5) return; // просто нажатие
        n.classList.add('is-drag');
        put(drag.l + dx, drag.t + dy);
      } else if (drag.kind === 'size') {
        const f = Math.max((drag.w + px - drag.x) / drag.w, (drag.h + py - drag.y) / drag.h);
        applyScale(drag.s * f);
        put(drag.l, drag.t); // левый верхний угол стоит на месте
      } else if (pts.size === 2) {
        applyScale(drag.s * gap() / drag.d);
        put(drag.cx - n.offsetWidth / 2, drag.cy - n.offsetHeight / 2); // растёт от середины
      }
    });
    const end = (e) => {
      if (!pts.delete(e.pointerId) || !drag) return;
      if (drag.kind === 'move' && pts.size) return; // палец, который не двигал
      if (drag.spot) {
        spots[mode] = drag.spot.map((v) => Math.round(v * 1000) / 1000);
        try { localStorage.setItem('lc-clip-pos', JSON.stringify(spots)); } catch (err) { /* приватный режим */ }
        if (drag.kind !== 'move') {
          sizes[mode] = scaleNow();
          try { localStorage.setItem('lc-clip-size', JSON.stringify(sizes)); } catch (err) { /* приватный режим */ }
        }
      }
      drag = null; // после щипка оставшийся палец ролик не тащит
      n.classList.remove('is-drag', 'is-size');
    };
    n.addEventListener('pointerup', end);
    n.addEventListener('pointercancel', end);
    n.addEventListener('lostpointercapture', end);
    n.addEventListener('contextmenu', (e) => e.preventDefault()); // долгое нажатие на телефоне
  }
  function play() {
    const p = video.play();
    if (p && p.catch) {
      p.then(() => { needTap = false; tapBtn.hidden = true; }, (e) => {
        if (e && e.name === 'NotAllowedError' && node) { needTap = true; tapBtn.hidden = false; }
      });
    }
  }
  function mount() {
    const clip = show.clip;
    node = el('div', 'lc-clipbox');
    // Кадр — в своих пропорциях; --k меняет высоту так, чтобы площадь была как у вертикального.
    const r = clip.r || 0.5625;
    node.style.setProperty('--r', r);
    node.style.setProperty('--k', Math.sqrt(0.5625 / r).toFixed(4));
    video = document.createElement('video');
    video.muted = true;
    video.defaultMuted = true;
    video.loop = true;
    video.playsInline = true;
    video.setAttribute('playsinline', '');
    video.setAttribute('disablepictureinpicture', '');
    if (clip.poster) video.poster = clip.poster;
    const bar = el('div', 'lc-clipbox-bar');
    barFill = el('i');
    bar.append(barFill);
    const id = show.id;
    const close = btn('lc-clipbox-x', '✕', () => { dismissed = id; stop(); });
    close.title = 'Скрыть этот ролик';
    close.setAttribute('aria-label', close.title);
    tapBtn = btn('lc-clipbox-tap', '▶', () => play());
    tapBtn.setAttribute('aria-label', 'Включить ролик');
    tapBtn.hidden = true;
    const corner = el('div', 'lc-clipbox-rs');
    corner.title = 'Потяните, чтобы изменить размер';
    node.append(video, tapBtn, bar, corner, close);
    node.title = 'Можно двигать и менять размер';
    draggable(node, corner);
    place();
    const mine = video;
    preload(clip, 0);
    (files.get(clip.id) || Promise.resolve(null)).then((src) => {
      if (video !== mine) return;
      mine.src = src || clip.src;
      mine.addEventListener('loadedmetadata', () => { seek(true); play(); }, { once: true });
      mine.load();
    });
  }
  function unmount() {
    if (!node) return;
    const n = node;
    if (n._off) n._off();
    drag = null;
    video.pause();
    node = null;
    video = null;
    needTap = false;
    n.classList.add('is-out');
    setTimeout(() => n.remove(), 250);
  }
  function stop() {
    const id = show && show.clip.id;
    show = null;
    unmount();
    if (id) setTimeout(() => { if (!show || show.clip.id !== id) forget(id); }, 500);
  }
  // Секунда показа → секунда ролика: короткий идёт по кругу.
  const elapsed = () => (isReplay ? S.videoTime - S.replayShift - show.start : now() - show.start);
  function seek(force) {
    const d = video.duration;
    if (!d || !isFinite(d)) return;
    const want = Math.max(0, elapsed()) % d;
    const off = Math.abs(video.currentTime - want);
    if (force || Math.min(off, d - off) > 1.5) video.currentTime = want;
  }

  let vt = 0, vtAt = 0, rate = 1; // запись: ход видео урока
  function tick() {
    if (!show) return;
    const t = elapsed();
    if (t >= show.dur || hidden) { stop(); updateCards(); return; }
    if (t < 0 || dismissed === show.id) return;
    if (!node) { mount(); updateCards(); }
    place();
    barFill.style.transform = 'scaleX(' + Math.max(0, 1 - t / show.dur) + ')';
    if (!video.readyState || needTap) return;
    if (isReplay && now() - vtAt > 1.3) { if (!video.paused) video.pause(); return; } // урок на паузе
    if (isReplay && Math.abs(video.playbackRate - rate) > 0.15) video.playbackRate = rate;
    seek(false);
    if (video.paused && !document.hidden) play();
  }
  setInterval(tick, 250);
  if (!isReplay) setInterval(updateCards, 1000);

  function setShow(next) {
    if (show && (!next || next.id !== show.id)) stop();
    if (!next || hidden || !vbox || !next.clip || !next.clip.src) return;
    if (show) show.start = next.start; else show = next;
    tick();
  }

  // ── Запись урока: всё по времени видео ───────────────────────────
  function replayTick() {
    const t = S.videoTime;
    if (t !== vt) {
      const dt = now() - vtAt, dv = t - vt;
      if (dt > 0.1 && dt < 1.3 && dv > 0 && dv < 4) rate = Math.round(Math.max(0.5, Math.min(3, rate * 0.6 + (dv / dt) * 0.4)) * 4) / 4;
      vt = t;
      vtAt = now();
    }
    updateCards();
    const r = t - S.replayShift;
    const cur = S.replayAll ? null : records.find((i) => i.s === 'shown' && i.tStart <= r && r < i.tEnd);
    const soon = records.find((i) => i.s === 'shown' && i.tStart > r && i.tStart - r < 40);
    if (soon) preload(soon.clip, 0);
    if (!cur) { dismissed = 0; }
    setShow(cur ? { id: cur.id, clip: cur.clip, start: cur.tStart, dur: cur.dur } : null);
  }

  // ── Библиотека ───────────────────────────────────────────────────
  // Почему сейчас нельзя предложить (пусто — можно).
  function why() {
    const left = (ts) => ts && ts - now() > 0;
    if (!chatOpen()) return 'Чат закрыт';
    const r = live.round;
    const busy = r && (r.s === 'collecting' ? 'Уже собираем на «' + r.cat + '»' : view(r).s !== 'done' ? 'Ролик уже идёт' : '');
    if (busy) return busy;
    if (S.me.admin) return '';
    if (live.off) return 'На этом уроке ролики выключены';
    if (left(S.room.quietUntil)) return 'Недоступно во время тишины';
    if (S.poll && S.poll.active && left(S.poll.ends)) return 'Сначала закончится опрос';
    if (live.waitUntil > now()) return 'Следующий ролик можно предложить через ' + mmss(live.waitUntil - now());
    if (!S.me.write) return 'Вы не можете писать в этом чате';
    if (!(S.me.corm > 0)) return 'Нужен хотя бы 1 корм';
    return '';
  }
  async function openLibrary() {
    x.closeMenus();
    let cats;
    try {
      const res = await fetch(cfg.url.clips, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error(res.status);
      cats = (await res.json()).cats || [];
    } catch (e) { toast('Не удалось открыть библиотеку'); return; }

    const back = el('div', 'lc-modal');
    const win = el('div', 'lc-modal-box lc-cliplib');
    const done = () => { clearInterval(timer); document.removeEventListener('keydown', esc); back.remove(); };
    const esc = (e) => { if (e.key === 'Escape') done(); };
    const head = el('div', 'lc-modal-head');
    head.append(el('b', '', 'Отправить тикток'), btn('lc-x', '✕', done));
    const lead = el('div', 'lc-cliplib-lead', S.me.admin
      ? 'Случайный ролик из категории включится у всех сразу, без сбора корма. Без звука, ' + C.show + ' секунд.'
      : 'Выберите категорию — видео выпадет случайное. Соберите в чате ' + C.goal + ' корма и ролик покажется всем ученикам. Если не наберёте, корм вернётся обратно. У вас: ' + (S.me.corm || 0) + '\u00a0');
    if (!S.me.admin) lead.append(cormIcon());
    const status = el('div', 'lc-cliplib-why');
    const grid = el('div', 'lc-cliplib-grid');
    const buttons = [];

    cats.forEach((c) => {
      const t = el('div', 'lc-cliplib-item');
      const pic = el('div', 'lc-cliplib-pic');
      c.posters.forEach((src) => { const i = el('img'); i.src = src; i.alt = ''; i.loading = 'lazy'; pic.append(i); });
      const go = async () => {
        buttons.forEach((b) => { b.disabled = true; });
        const res = await api('POST', cfg.url.clips, { cat: c.t }).catch(() => ({ ok: false, json: {} }));
        if (!res.ok) { toast(res.json.message || 'Не получилось'); sync(); return; }
        done();
        x.poll(true);
      };
      const b = S.me.admin ? btn('lc-btn lc-btn--sm', 'Включить', go) : priceBtn('lc-btn lc-btn--sm', 'Отправить', go);
      buttons.push(b);
      t.append(pic, el('div', 'lc-cliplib-name', c.t), b);
      grid.append(t);
    });
    if (!cats.length) grid.append(el('div', 'lc-empty', 'Роликов пока нет'));
    function sync() {
      const w = why();
      status.textContent = w;
      status.hidden = !w;
      buttons.forEach((b) => { b.disabled = !!w; });
    }
    win.append(head, lead, status, grid);
    back.append(win);
    back.addEventListener('click', (e) => { if (e.target === back) done(); });
    const timer = setInterval(() => { if (!back.isConnected) done(); else sync(); }, 1000);
    document.addEventListener('keydown', esc);
    sync();
    x.popRoot().append(back);
  }

  // ── Пульт преподавателя и настройки ──────────────────────────────
  async function adminCall(method, u, body) {
    const res = await api(method, u, body).catch(() => ({ ok: false, json: {} }));
    if (!res.ok) toast(res.json.message || 'Не получилось');
    x.poll(true);
  }
  function adminMenu(anchor) {
    const r = live.round;
    const v = r && view(r);
    const items = [];
    if (v && v.s === 'collecting') {
      items.push(['Докинуть ' + Math.max(0, r.goal - v.c) + ' и включить', () => adminCall('POST', url('clipTopUp', r.id))]);
      items.push(['Отменить сбор', () => adminCall('DELETE', url('clipStop', r.id)), { danger: true }]);
    } else if (v && v.s !== 'done') {
      items.push(['Убрать с экрана', () => adminCall('DELETE', url('clipStop', r.id)), { danger: true }]);
    } else {
      items.push(['Включить ролик…', () => openLibrary()]);
    }
    items.push([live.off ? 'Разрешить ученикам предлагать' : 'Запретить ролики на этом уроке', () => adminCall('POST', cfg.url.clipToggle, { off: !live.off })]);
    x.popMenu(anchor, items);
  }
  function settingsRow() {
    const l = el('label', 'lc-set-check');
    const cb = document.createElement('input');
    cb.type = 'checkbox';
    cb.className = 'lc-switch';
    cb.setAttribute('role', 'switch');
    cb.checked = !hidden;
    cb.addEventListener('change', () => {
      hidden = !cb.checked;
      try { if (hidden) localStorage.setItem('lc-clips-off', '1'); else localStorage.removeItem('lc-clips-off'); } catch (e) { /* приватный режим */ }
      root.classList.toggle('no-clips', hidden);
      if (hidden) stop(); else { dismissed = 0; sync(); }
    });
    l.append(el('span', '', 'Показывать тиктоки'), cb);
    return l;
  }
  function clipItem() {
    const label = '🎬 Тикток';
    if (!cfg.url.clips || !isStudent()) return [label, () => {}, { disabled: true, hint: 'для учеников' }];
    if (hidden) return [label, () => {}, { disabled: true, hint: 'выключен в настройках' }];
    if (live.off) return [label, () => {}, { disabled: true, hint: 'выключен на этом уроке' }];
    return [label, () => openLibrary()];
  }

  function sync() {
    if (isReplay) { replayTick(); return; }
    const r = live.round;
    if (r && r.s === 'collecting') preload(r.clip, 15);
    setShow(r && r.s === 'shown' ? { id: r.id, clip: r.clip, start: r._start, dur: r.dur } : null);
  }

  return {
    card,
    updateCards,
    openLibrary,
    adminMenu,
    settingsRow,
    clipItem,
    enabled: !!vbox,
    isClip: (m) => !!(m && m.card && m.card.type === 'clip'),
    skip: (m) => hidden && !!(m && m.card && m.card.type === 'clip'),
    active: () => !!(live.round && view(live.round).s !== 'done'),
    apply(data) {
      live = { off: !!data.off, waitUntil: data.wait ? now() + data.wait : 0, round: stamp(data.round) };
      sync();
      updateCards();
    },
    setRecords(list) { records = list || []; },
    replayTick,
  };
};
