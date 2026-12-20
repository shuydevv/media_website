/*
 * Песочница чата трансляций (/live-chat/sandbox). Подменяет сервер чата прямо
 * в браузере: live-chat.js ходит на /__sandbox/…, здесь эти запросы отвечают
 * тем же JSON, что и App\Service\LiveChat\LiveChatService (ветки th/tc,
 * реакции команды tr отдельно от rx). В базу ничего не пишется. «Ученики»-боты
 * пишут по сценарию урока, обсуждают в ветках и отвечают на действия
 * преподавателя (реакции, «спасибо» в ветке, поток ответов на «пишем ответ»).
 */
(function () {
  'use strict';
  const C = window.LC_SANDBOX;
  if (!C) return;

  const speed = () => window.LC_SANDBOX_SPEED || 1;
  const now = () => Math.floor(Date.now() / 1000);
  const SB_T0 = now(); // открытие песочницы — «начало урока» для итогов
  const rnd = (a, b) => a + Math.random() * (b - a);
  const pick = (arr) => arr[Math.floor(Math.random() * arr.length)];
  const later = (sec, fn) => setTimeout(fn, (sec * 1000) / speed());

  // ── Участники ────────────────────────────────────────────────────
  const TEACHER_BOT = 1000;
  const bots = [
    [101, 'Аня', 'Котова Анна'], [102, 'Миша', 'Орлов Михаил'], [103, 'Катя Л.', 'Лебедева Екатерина'],
    [104, 'Дима', 'Смирнов Дмитрий'], [105, 'Соня', 'Белова София'], [106, 'Тимур', 'Галиев Тимур'],
    [107, 'Вика', 'Петрова Виктория'], [108, 'Петя 🐸', 'Иванов Пётр'], [109, 'Лиза', 'Морозова Елизавета'],
    [110, 'Артём', 'Кузнецов Артём'], [111, 'Даша', 'Новикова Дарья'], [112, 'Егор', 'Волков Егор'],
  ];
  const users = new Map();
  bots.forEach(([id, n, real]) => users.set(id, { n, real, team: false }));
  users.set(TEACHER_BOT, { n: 'Александр Полтавский', b: 'Преподаватель', team: true });
  const V = C.viewer;
  users.set(V.id, { n: V.n, b: V.b, team: V.team, av: V.av, real: V.real });
  const viewerIsTeacher = V.team;
  const studentIds = bots.map((b) => b[0]);

  // ── «Сервер» ─────────────────────────────────────────────────────
  let ver = 0;
  let nextId = 1;
  const msgs = new Map();
  const rx = new Map();           // id сообщения → Map(id реакции → Set(uid))
  let pinned = null;
  const mutes = new Map();        // uid → {until: ts|null, lesson: bool}
  const sent = new Map();         // uid → [[ts, текст]] — для медленного режима
  const STATE = { s: 'open', opensAt: null, opensLabel: null, breakUntil: null };
  const SC = C.cfg || {};
  const room = { breakUntil: null, quietUntil: null };
  const emotions = [];          // {id, code, uid, n, ends, supports: Map(uid → имя)}
  let emoId = 1;
  const lastEmo = new Map();    // uid → когда делился эмоцией
  const polls = [];             // {id, at, ends, closed, options|null, q, votes: Map(uid → {opt, name})} — options null: «Пон / Не пон»
  let pollId = 1;
  let online = 46;
  let peak = 46;
  const statuses = new Map();   // uid → {t, c, f} — статус ученика
  const rewards = new Map();    // id сообщения → {c, by, uid, av} — корм за верный ответ
  const startedAt = now();
  const botLevel = new Map(bots.map(([id], i) => [id, [1, 2, 3, 3, 4, 5, 2, 3, 4, 1, 3, 2][i % 12]]));
  const levelOf = (uid) => (uid === V.id ? (V.team ? 0 : (C.level || 4)) : (botLevel.get(uid) || 0));
  const catalog = (() => { try { return JSON.parse(document.querySelector('[data-live-chat]').getAttribute('data-live-chat')).emotions || []; } catch (e) { return []; } })();
  const quietNow = () => room.quietUntil && room.quietUntil > now();
  const activeEmo = () => emotions.filter((e) => e.ends > now());
  const pollActive = (p) => p && !p.closed && p.ends > now();
  const stripEmoji = (t) => t.replace(/[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{2300}-\u{23FF}\u{2B00}-\u{2BFF}\u{FE0F}\u{200D}]/gu, '').replace(/\s+/g, ' ').trim();

  function mutedNow(uid) {
    const m = mutes.get(uid);
    if (!m) return null;
    if (m.until && m.until <= now()) { mutes.delete(uid); return null; }
    return m;
  }
  function touch(m) { m.v = ++ver; }

  function add(uid, text, opts) {
    opts = opts || {};
    if (mutedNow(uid)) return null;
    const u = users.get(uid);
    // тишина: в ленту — только вопросы, в ветке — только под вопросом (как на сервере)
    if (uid !== V.id && !u.team && quietNow() && (opts.thread ? !(msgs.get(opts.thread) || {}).q : !opts.q)) return null;
    let th = opts.thread || null;
    if (th && (!msgs.get(th) || msgs.get(th).del)) return null;
    const m = { id: nextId++, uid, n: u.n, b: u.b || null, text, q: !!opts.q && !th, ans: false, ansTs: null, ts: now(), reply: opts.reply || null, th, del: false };
    if (th) {
      // у исходного меняется счётчик ответов; ответ команды в ветке вопроса — «есть ответ»
      const r = msgs.get(th);
      if (u.team && r.q && !r.ans) { r.ans = true; r.ansTs = now(); }
      touch(r);
    }
    touch(m);
    msgs.set(m.id, m);
    setTimeout(() => react(m), 0);
    return m;
  }

  function present(m) {
    if (m.del) return { id: m.id, v: m.v, del: true };
    const u = users.get(m.uid) || {};
    const list = [];
    const tr = [];
    const r = rx.get(m.id);
    if (r) {
      Array.from(r.entries()).sort((a, b) => a[0] - b[0]).forEach(([tid, set]) => {
        let c = 0;
        let mine = false;
        set.forEach((uid) => {
          const ru = users.get(uid) || {};
          if (ru.team) tr.push([tid, uid, ru.n, ru.av || null]);
          else { c++; if (uid === V.id) mine = true; }
        });
        if (c) list.push([tid, c, mine]);
      });
    }
    // до 3 аватарок последних поставивших учеников (порядок — order)
    const ra = [];
    if (r) {
      const seq = [];
      r.forEach((set) => set.forEach((uid) => { if (!(users.get(uid) || {}).team) seq.push(uid); }));
      seq.reverse().forEach((uid) => { if (ra.length < 3 && !ra.some((x) => x[0] === uid)) ra.push([uid, (users.get(uid) || {}).n, (users.get(uid) || {}).av || null]); });
    }
    let reply = null;
    if (m.reply) {
      const o = msgs.get(m.reply);
      if (o) reply = { id: o.id, uid: o.uid, n: o.n, text: o.del ? 'Сообщение удалено' : o.text.slice(0, 90) };
    }
    let tc = null;
    if (!m.th) {
      const answers = Array.from(msgs.values()).filter((x) => x.th === m.id && !x.del).sort((a, b) => b.id - a.id);
      if (answers.length) {
        const who = [];
        answers.forEach((x) => {
          if (who.length < 3 && !who.some((w) => w.uid === x.uid)) who.push({ uid: x.uid, n: x.n, av: (users.get(x.uid) || {}).av || null });
        });
        tc = { c: answers.length, who, teach: answers.some((x) => (users.get(x.uid) || {}).team), last: answers[0].ts };
      }
    }
    const out = { id: m.id, v: m.v, uid: m.uid, n: m.n, b: m.b, team: !!u.team, av: u.av || null, text: m.text, q: m.q,
      ans: m.ans, ansTs: m.ansTs, ed: !!m.ed, ts: m.ts, reply, rx: list, tr, ra, th: m.th, tc };
    if (V.admin && !u.team && u.real) out.real = u.real;
    if (rewards.has(m.id)) out.fd = rewards.get(m.id);
    if (!u.team && statuses.has(m.uid)) out.st = statuses.get(m.uid);
    if (m.card && m.card.type === 'clip') out.card = clipCard(m.card.round);
    else if (m.card) {
      out.card = Object.assign({}, m.card);
      if (m.card.me && !V.team) out.card.mine = personal();
      delete out.card.me;
    }
    return out;
  }

  // ── Корм за верный ответ (как LiveChatRewards) ──────────────────
  function giveReward(m, giverId) {
    if (!m || m.del || rewards.has(m.id)) return { error: 'rewarded', message: 'За этот ответ корм уже дали' };
    const author = users.get(m.uid) || {};
    if (author.team) return { error: 'team', message: 'Корм — только ученикам' };
    const g = users.get(giverId) || {};
    rewards.set(m.id, { c: 1, by: g.n, uid: giverId, av: g.av || null });
    touch(m);
    return null;
  }
  function takeReward(m) {
    if (m && rewards.delete(m.id)) touch(m);
  }

  // ── Итоги урока (как LiveChatSummary) ───────────────────────────
  function personal() {
    const mine = Array.from(msgs.values()).filter((m) => m.uid === V.id && !m.del && !m.card);
    const got = mine.filter((m) => rewards.has(m.id));
    let yes = 0;
    let votes = 0;
    polls.forEach((p) => { const x = p.votes.get(V.id); if (x && !p.options) { votes++; if (x.opt === 0) yes++; } });
    // Ответ на вопрос: отметка или ответ команды в ветке. Корм за эфир — по таймеру песочницы.
    const qa = mine.filter((m) => m.q && !m.th && (m.ans || Array.from(msgs.values()).some((x) => x.th === m.id && !x.del && (users.get(x.uid) || {}).team))).length;
    return { answers: got.length, corm: got.length, watch: Math.floor((now() - SB_T0) / 600), yes, votes, qa, streak: 3 };
  }
  function buildSummary() {
    const live = Array.from(msgs.values()).filter((m) => !m.del && !m.card);
    const stud = live.filter((m) => !(users.get(m.uid) || {}).team);
    const byCode = new Map();
    emotions.filter((e) => !e.withdrawn).forEach((e) => byCode.set(e.code, (byCode.get(e.code) || 0) + 1 + e.supports.size));
    const topEmo = Array.from(byCode.entries()).sort((a, b) => b[1] - a[1])[0];
    const emoInfo = topEmo ? (catalog.find((c) => c.code === topEmo[0]) || {}) : null;
    const rw = Array.from(rewards.entries()).sort((a, b) => a[0] - b[0]);
    const name = (uid) => (users.get(uid) || {}).n;
    const byUser = new Map();
    rw.forEach(([id, r]) => { const m = msgs.get(id); if (m) byUser.set(m.uid, (byUser.get(m.uid) || 0) + r.c); });
    // Каждая номинация — настоящему лидеру (как в LiveChatSummary::heroes).
    const podium = Array.from(byUser.entries()).sort((a, b) => b[1] - a[1]).slice(0, 3);
    const firstMsg = rw.length ? msgs.get(rw[0][0]) : null;
    const firstUid = firstMsg ? firstMsg.uid : null;
    // «Ранняя пташка»: в песочнице «до начала урока» = первая минута после открытия.
    const early = stud.slice().sort((a, b) => a.id - b.id).find((m) => m.ts < SB_T0 + 60);
    const birdUid = early ? early.uid : null;
    const curious = new Map();
    stud.filter((m) => m.q && !m.th).forEach((m) => curious.set(m.uid, (curious.get(m.uid) || 0) + 1));
    const cur = Array.from(curious.entries()).sort((a, b) => b[1] - a[1])[0];
    const chattyMap = new Map();
    stud.forEach((m) => chattyMap.set(m.uid, (chattyMap.get(m.uid) || 0) + 1));
    const chatty = Array.from(chattyMap.entries()).sort((a, b) => b[1] - a[1]).find(([, c]) => c >= 5);
    const perMsg = new Map();
    stud.forEach((m) => { const r = rx.get(m.id); if (r) r.forEach((set) => set.forEach((uid) => { if (uid !== m.uid) perMsg.set(m.id, (perMsg.get(m.id) || 0) + 1); })); });
    const bestMsg = Array.from(perMsg.entries()).filter(([id, c]) => c >= 2 && !msgs.get(id).th).sort((a, b) => b[1] - a[1] || a[0] - b[0])[0];
    const soulMap = new Map();
    perMsg.forEach((c, id) => { const uid = msgs.get(id).uid; soulMap.set(uid, (soulMap.get(uid) || 0) + c); });
    const soul = Array.from(soulMap.entries()).sort((a, b) => b[1] - a[1]).find(([, c]) => c >= 2);
    const bm = bestMsg ? msgs.get(bestMsg[0]) : null;
    const who = (uid, extra) => Object.assign({ uid, n: name(uid) }, extra || {});
    return {
      emotion: topEmo ? { code: topEmo[0], e: emoInfo.e, label: emoInfo.label, img: emoInfo.img, c: topEmo[1] } : null,
      heroes: {
        top: podium.map(([uid, c]) => who(uid, { c })),
        first: firstUid ? who(firstUid) : null,
        bird: birdUid ? who(birdUid, { ts: early.ts }) : null,
        curious: cur ? who(cur[0], { c: cur[1] }) : null,
        chatty: chatty ? who(chatty[0], { c: chatty[1] }) : null,
        soul: soul ? who(soul[0], { c: soul[1] }) : null,
        msg: bm ? who(bm.uid, { id: bm.id, text: bm.text.length > 140 ? bm.text.slice(0, 137) + '...' : bm.text, c: bestMsg[1] }) : null,
      },
      next: { hw: { title: 'Типы обществ. Задание 6', due: now() + 2 * 86400, url: '#' }, lesson: { ts: now() + 3 * 86400 } },
    };
  }

  function me() {
    const mu = mutedNow(V.id);
    const lvl = levelOf(V.id);
    const at = lastEmo.get(V.id);
    return { id: V.id, name: users.get(V.id).n, badge: V.b, team: V.team, admin: V.admin, demo: false, guest: false,
      corm: V.team ? 0 : corm, level: lvl, emotion: !V.team && lvl >= SC.emotionLevel, emojiName: V.team || lvl >= SC.emojiNameLevel,
      emotionAt: at && at + SC.emotionCooldown > now() ? at + SC.emotionCooldown : null,
      muted: mu ? { until: mu.until, lesson: mu.lesson } : null, write: !mu };
  }
  const pinnedOut = () => (pinned && msgs.get(pinned) && !msgs.get(pinned).del ? present(msgs.get(pinned)) : null);

  function emoOut(e) {
    return { id: e.id, code: e.code, n: e.n, uid: e.uid, ends: e.ends, c: e.supports.size,
      mine: e.uid === V.id || e.supports.has(V.id), names: Array.from(e.supports.values()).reverse().slice(0, 30) };
  }
  function pollOut(p) {
    const end = p.closed && p.closed < p.ends ? p.closed : p.ends;
    const vs = Array.from(p.votes.entries());
    const mine = p.votes.get(V.id);
    const opts = (p.options || ['Пон', 'Не пон']).map((t, i) => {
      const names = vs.filter(([, x]) => x.opt === i).map(([, x]) => x.name);
      return { t, c: names.length, names };
    });
    return { id: p.id, kind: p.options ? 'custom' : 'pon', q: p.q, opts, my: mine ? mine.opt : null,
      at: p.at, ends: end, active: pollActive(p), hideAt: end + SC.pollResult,
      yes: opts[0].c, no: opts[1].c, mine: mine && !p.options ? mine.opt === 0 : null,
      yesNames: opts[0].names, noNames: opts[1].names };
  }
  function snapshot() {
    const last = polls[polls.length - 1];
    const lastOut = last && pollOut(last);
    return {
      room: { breakUntil: room.breakUntil > now() ? room.breakUntil : null, quietUntil: quietNow() ? room.quietUntil : null },
      emo: activeEmo().map(emoOut),
      poll: lastOut && (lastOut.active || lastOut.hideAt > now()) ? lastOut : null,
      clips: clipSnapshot(),
    };
  }

  function feed(v) {
    const base = { v: ver, state: STATE };
    if (V.team) base.online = online;
    if (v === ver) return base;
    const roots = Array.from(msgs.values()).filter((m) => !m.del && !m.th).sort((a, b) => a.id - b.id);
    if (v <= 0 || v > ver) {
      const last = roots.slice(-100);
      const ids = new Set(last.map((m) => m.id));
      return Object.assign(base, {
        reset: true, more: roots.length > 100, msgs: last.map(present),
        questions: roots.filter((m) => m.q && !ids.has(m.id) && (V.team ? !m.ans : m.uid === V.id)).map(present),
        pinned: pinnedOut(), me: me(),
      }, snapshot());
    }
    const changed = Array.from(msgs.values()).filter((m) => m.v > v).sort((a, b) => a.v - b.v);
    return Object.assign(base, { msgs: changed.map(present), pinned: pinnedOut(), me: me() }, snapshot());
  }

  function json(body, status) {
    return new Response(JSON.stringify(body), { status: status || 200, headers: { 'Content-Type': 'application/json' } });
  }

  function handle(method, path, q, data) {
    let m;
    if (path === 'feed') clipTick();
    if (path === 'feed') return json(feed(Number(q.get('v') || 0)));
    if (path === 'older') {
      const before = Number(q.get('before'));
      const list = Array.from(msgs.values()).filter((x) => !x.del && !x.th && x.id < before).sort((a, b) => a.id - b.id);
      return json({ more: list.length > 50, msgs: list.slice(-50).map(present) });
    }
    if (path === 'reactors') {
      const r = rx.get(Number(q.get('m')));
      const list = [];
      if (r) Array.from(r.entries()).sort((a, b) => a[0] - b[0]).forEach(([rid, set]) => {
        const who = Array.from(set).filter((uid) => !(users.get(uid) || {}).team).map((uid) => {
          const u = users.get(uid) || {};
          const w = { uid, n: u.n, av: u.av || null, me: uid === V.id };
          if (V.admin && u.real) w.real = u.real;
          return w;
        });
        if (who.length) list.push({ rid, who });
      });
      return json({ list });
    }
    if (path === 'thread') {
      const r = msgs.get(Number(q.get('root')));
      if (!r || r.th) return json({ root: null, msgs: [] });
      const list = Array.from(msgs.values()).filter((x) => x.th === r.id && !x.del).sort((a, b) => a.id - b.id);
      return json({ root: present(r), msgs: list.map(present) });
    }
    if (path === 'send') {
      const mu = mutedNow(V.id);
      if (mu) return json({ error: 'muted', message: 'Вы не можете писать в этом чате' }, 422);
      const stk = data.sticker ? (SC.stickers || []).find((s) => s.code === data.sticker) : null;
      const text = stk ? 'Стикер «' + stk.label + '»' : String(data.text || '').trim();
      if (!text) return json({ error: 'empty', message: 'Пустое сообщение' }, 422);
      if (STATE.s === 'closed') return json({ error: 'closed', message: 'Чат закрыт' }, 422);
      let slow = { slow: false, wait: 0 };
      if (!V.team) {
        const hist = (sent.get(V.id) || []).filter((h) => h[0] > now() - 150);
        const last = hist[hist.length - 1];
        const flooded = hist.length >= 4 && now() - hist[hist.length - 4][0] <= 10;
        if (last && last.slow && now() - last[0] < 30) return json({ error: 'slow', message: 'Не так быстро', wait: 30 - (now() - last[0]) }, 422);
        const entry = [now(), text];
        if (flooded) { entry.slow = true; slow = { slow: true, wait: 30 }; }
        hist.push(entry);
        sent.set(V.id, hist);
      }
      const thread = data.thread || null;
      if (!V.team && quietNow() && (thread ? !(msgs.get(thread) || {}).q : !data.question)) {
        return json({ error: 'quiet', message: thread ? 'Сейчас тишина — отвечать можно только на вопросы' : 'Сейчас тишина — можно только задать вопрос преподавателю' }, 422);
      }
      if (thread && (!msgs.get(thread) || msgs.get(thread).del)) return json({ error: 'thread', message: 'Сообщение, на которое вы отвечаете, удалено' }, 422);
      const quote = data.reply_to && msgs.get(data.reply_to) && msgs.get(data.reply_to).th === thread ? data.reply_to : null;
      m = add(V.id, text, { thread, reply: thread ? quote : null, q: !V.team && !stk && !!data.question });
      if (stk) m.card = { type: 'sticker', code: stk.code };
      return json({ msg: present(m), slow });
    }
    if (path === 'name') {
      let name = String(data.name || '').trim();
      if (levelOf(V.id) < SC.emojiNameLevel && !V.team) name = stripEmoji(name);
      name = name.slice(0, 32);
      if (!name) return json({ error: 'empty', message: 'Введите имя' }, 422);
      users.get(V.id).n = name;
      return json({ name });
    }
    if (path === 'pin' && method === 'DELETE') { pinned = null; ver++; return json({ ok: true }); }

    let mm = path.match(/^messages\/(\d+)\/reward$/);
    if (mm) {
      if (!V.team) return json({ error: 'forbidden' }, 403);
      const rm = msgs.get(Number(mm[1]));
      if (method === 'DELETE') { takeReward(rm); return json({ ok: true }); }
      const err = giveReward(rm, V.id);
      return err ? json(err, 422) : json({ ok: true });
    }
    mm = path.match(/^statuses\/(\d+)$/);
    if (mm) {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      const uid = Number(mm[1]);
      if ((users.get(uid) || {}).team) return json({ error: 'status', message: 'Статус — только ученикам' }, 422);
      if (method === 'DELETE') statuses.delete(uid);
      else statuses.set(uid, { t: String(data.text || '').trim().slice(0, 24), c: data.color || 'blue', f: !!data.forever });
      msgs.forEach((x) => { if (x.uid === uid) touch(x); });
      return json({ ok: true });
    }
    if (path === 'summary') {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      if (method === 'GET') return json({ blocks: buildSummary() });
      const all = buildSummary();
      const blocks = {};
      (data.blocks || []).forEach((k) => { if (k !== 'me' && all[k]) blocks[k] = all[k]; });
      const sm = add(V.id, data.note || 'Итоги урока', {});
      sm.card = { type: 'summary', blocks, note: data.note || null, me: (data.blocks || []).includes('me') };
      touch(sm);
      return json({ ok: true });
    }
    mm = path.match(/^messages\/(\d+)(?:\/(reactions|answer|pin))?$/);
    if (mm) {
      m = msgs.get(Number(mm[1]));
      if (!m) return json({ error: 'missing' }, 404);
      const act = mm[2];
      if (act === 'reactions') { toggleReaction(m, V.id, Number(data.reaction)); return json({ ok: true }); }
      if (act === 'answer') { setAnswered(m, data.answered !== false); return json({ ok: true }); }
      if (act === 'pin') { pinned = m.id; ver++; return json({ ok: true }); }
      if (method === 'PATCH') {
        const text = String(data.text || '').trim();
        if (m.uid !== V.id || m.del) return json({ error: 'forbidden', message: 'Это сообщение нельзя изменить' }, 422);
        if (now() - m.ts > 120) return json({ error: 'late', message: 'Изменить можно только первые 2 мин' }, 422);
        if (!text) return json({ error: 'empty', message: 'Пустое сообщение' }, 422);
        if (text !== m.text) {
          m.text = text; m.ed = true; touch(m);
          msgs.forEach((x) => { if (x.reply === m.id && !x.del) touch(x); });
        }
        return json({ ok: true });
      }
      if (method === 'DELETE') {
        if (!V.admin && m.uid !== V.id) return json({ error: 'forbidden' }, 403);
        m.del = true;
        if (pinned === m.id) pinned = null;
        touch(m);
        if (m.th && msgs.get(m.th)) touch(msgs.get(m.th));
        return json({ ok: true });
      }
    }
    mm = path.match(/^mutes\/(\d+)$/);
    if (mm) {
      const uid = Number(mm[1]);
      if (method === 'DELETE') mutes.delete(uid);
      else if (users.get(uid) && users.get(uid).team) return json({ error: 'team', message: 'Команду замьютить нельзя' }, 422);
      else mutes.set(uid, { until: data.duration === '10m' ? now() + 600 : null, lesson: data.duration !== 'forever' });
      ver++;
      return json({ ok: true });
    }
    if (path === 'emotions' && method === 'POST') {
      const err = proposeEmotion(V.id, String(data.code || ''));
      return err ? json(err, 422) : json({ ok: true });
    }
    mm = path.match(/^emotions\/(\d+)$/);
    if (mm && method === 'DELETE') {
      const e = emotions.find((x) => x.id === Number(mm[1]) && x.ends > now());
      if (e && e.uid !== V.id) return json({ error: 'forbidden', message: 'Это не ваша эмоция' }, 422);
      if (e && e.supports.size) return json({ error: 'supported', message: 'Эмоцию уже поддержали — она исчезнет сама' }, 422);
      if (e) { e.ends = now(); e.withdrawn = true; ver++; }
      return json({ ok: true });
    }
    mm = path.match(/^emotions\/(\d+)\/support$/);
    if (mm && method === 'DELETE') {
      const e = emotions.find((x) => x.id === Number(mm[1]));
      if (e && e.supports.delete(V.id)) ver++;
      return json({ ok: true });
    }
    if (mm) {
      const err = supportEmotion(V.id, Number(mm[1]));
      return err ? json(err, 422) : json({ ok: true });
    }
    if (path === 'poll/vote') {
      const err = votePoll(V.id, 'option' in data ? Number(data.option) : (data.choice ? 0 : 1));
      return err ? json(err, 422) : json({ ok: true });
    }
    if (path === 'poll') {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      if (method === 'DELETE') closePoll(); else startPoll(data.options || null, data.question || null, Number(data.seconds) || null);
      return json({ ok: true });
    }
    if (path === 'break' || path === 'quiet') {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      const min = Number(data.minutes) || 0;
      room[path === 'break' ? 'breakUntil' : 'quietUntil'] = min > 0 ? now() + min * 60 : null;
      ver++;
      return json({ ok: true });
    }
    if (path === 'close') {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      STATE.s = 'closed';
      ver++;
      return json({ ok: true });
    }
    if (path === 'stats') return json(stats());
    if (path === 'clips') {
      if (method === 'GET') return json({ cats: clipCats().map((t) => { const l = C.clips.filter((c) => c.cat === t); return { t, n: l.length, posters: l.map((c) => c.poster).slice(0, 3) }; }) });
      const err = startClip(V.id, data.cat, V.admin ? 'show' : 'ask');
      return err ? json(err, 422) : json({ ok: true });
    }
    if (path === 'clips/toggle') {
      if (!V.admin) return json({ error: 'forbidden' }, 403);
      clipsOff = !!data.off;
      if (clipsOff) stopClip(clipNow());
      ver++;
      return json({ ok: true });
    }
    mm = path.match(/^clips\/(\d+)(?:\/(support|topup))?$/);
    if (mm) {
      const r = clipRounds.find((i) => i.id === Number(mm[1]));
      if (mm[2] !== 'support' && !V.admin) return json({ error: 'forbidden' }, 403);
      const err = mm[2] === 'support' ? pledge(r, V.id) : mm[2] === 'topup' ? pledge(r, V.id, r && r.goal - clipSum(r)) : stopClip(r);
      return err ? json(err, 422) : json({ ok: true });
    }
    return json({ error: 'unknown' }, 404);
  }

  // ── «Тикток» — те же правила, что на сервере (Clips\ChatClips); паузы между
  // роликами короче, чтобы не ждать 10 минут при проверке ──
  const CC = Object.assign({}, SC.clips, { cooldown: 60, fail_cooldown: 10 });
  let corm = C.corm || 0;
  let clipsOff = false;
  let clipId = 1;
  const clipRounds = []; // {id, clip, uid, goal, s, until, paused, start, end, sup: [{uid, n, c, team}], msg}
  const clipCats = () => Array.from(new Set((C.clips || []).map((c) => c.cat)));
  // случайный из категории: сначала ещё не показанные, потом любой, кроме последнего
  function clipPick(cat) {
    const all = (C.clips || []).filter((c) => c.cat === cat);
    const shown = clipRounds.filter((r) => r.s === 'shown').map((r) => r.clip.id);
    const fresh = all.filter((c) => shown.indexOf(c.id) === -1);
    const rest = fresh.length ? fresh : all.filter((c) => c.id !== shown[shown.length - 1]);
    return pick(rest.length ? rest : all);
  }
  const clipSum = (r) => r.sup.reduce((a, p) => a + p.c, 0);
  const clipShowing = (r) => r.s === 'shown' && r.end > now();
  const clipNow = () => clipRounds.find((r) => r.s === 'collecting' || clipShowing(r)) || null;
  const clipBlocked = () => quietNow() || pollActive(polls[polls.length - 1]);
  function clipOut(r) {
    const show = clipShowing(r);
    return { id: r.id, mid: r.msg, s: r.s === 'shown' && !show ? 'done' : r.s, cat: r.clip.cat, clip: r.clip, goal: r.goal, c: clipSum(r),
      names: Array.from(new Set(r.sup.map((p) => p.n))), back: r.back, paused: !!r.paused,
      left: r.s === 'collecting' ? Math.max(0, r.until - (r.paused || now())) : 0, pos: show ? now() - r.start : null, dur: CC.show_seconds };
  }
  function clipCard(id) {
    const r = clipRounds.find((i) => i.id === id);
    return Object.assign({ type: 'clip', mine: r.sup.filter((p) => p.uid === V.id && !p.team).reduce((a, p) => a + p.c, 0) }, clipOut(r));
  }
  function clipWait() {
    const last = clipRounds[clipRounds.length - 1];
    return last && last.end && !clipNow() ? Math.max(0, last.end + (last.s === 'shown' ? CC.cooldown : CC.fail_cooldown) - now()) : 0;
  }
  function clipSnapshot() {
    const r = clipNow();
    return { off: clipsOff, wait: clipWait(), round: r ? clipOut(r) : null };
  }
  function clipTouch(r) { const m = msgs.get(r.msg); if (m && !m.del) touch(m); else ver++; }
  function clipEnd(r, s) {
    r.s = s; r.end = now(); r.paused = null;
    clipRefund(r);
    clipTouch(r);
  }
  function clipRefund(r) {
    r.back = r.sup.some((p) => !p.team);
    corm += r.sup.filter((p) => p.uid === V.id && !p.team).reduce((a, p) => a + p.c, 0);
  }
  function clipTick() {
    const r = clipRounds.find((i) => i.s === 'collecting');
    if (!r) return;
    if (STATE.s === 'closed') clipEnd(r, 'failed');
    else if (clipBlocked()) { if (!r.paused) { r.paused = now(); clipTouch(r); } }
    else if (r.paused) { r.until += now() - r.paused; r.paused = null; clipTouch(r); }
    else if (r.until <= now()) clipEnd(r, 'failed');
  }
  function clipStart(r) { r.s = 'shown'; r.paused = null; r.start = now() + CC.lead_seconds; r.end = r.start + CC.show_seconds; }
  function pledge(r, uid, team) {
    if (!r || r.s !== 'collecting') return { error: 'gone', message: 'Сбор уже закончился' };
    if (!team) {
      if (clipBlocked()) return { error: 'paused', message: 'Сбор на паузе' };
      if (r.sup.filter((p) => p.uid === uid).length >= CC.per_student) return { error: 'limit', message: 'От одного ученика — не больше ' + CC.per_student + ' корма' };
      if (uid === V.id) { if (corm < 1) return { error: 'corm', message: 'Не хватает корма' }; corm--; }
    }
    r.sup.push({ uid, n: users.get(uid).n, c: team || 1, team: !!team });
    if (clipSum(r) >= r.goal) clipStart(r);
    clipTouch(r);
    return null;
  }
  function stopClip(r) {
    if (r && r.s === 'collecting') clipEnd(r, 'cancelled');
    else if (r && clipShowing(r)) {
      if (now() < r.start + CC.refund_show_seconds) clipRefund(r);
      r.end = now();
      clipTouch(r);
    } else return { error: 'gone', message: 'Уже закончилось' };
    return null;
  }
  // kind: ask — сбор, show — сразу на экран, fail — сбор, который не наберут
  function startClip(uid, cat, kind) {
    const clip = clipPick(cat);
    if (!clip) return { error: 'clip', message: 'В этой категории пока нет роликов' };
    if (clipNow()) return { error: 'busy', message: 'Уже собираем или показываем другой ролик' };
    if (kind !== 'show' && uid === V.id) {
      if (clipsOff) return { error: 'off', message: 'На этом уроке ролики выключены' };
      if (clipBlocked()) return { error: 'paused', message: quietNow() ? 'Недоступно во время тишины' : 'Сначала закончится опрос' };
      if (clipWait()) return { error: 'cooldown', message: 'Следующий ролик — чуть позже' };
      if (corm < 1) return { error: 'corm', message: 'Не хватает корма' };
    }
    const r = { id: clipId++, clip, uid, goal: kind === 'show' ? 0 : CC.goal, s: 'collecting', sup: [],
      until: now() + (kind === 'fail' ? 45 : CC.collect_seconds), paused: null, start: null, end: null, back: false };
    const m = add(uid, (kind === 'show' ? 'Включаю: ' : 'Предлагаю включить: ') + clip.cat, { clip: true });
    if (!m) return { error: 'muted', message: 'Вы не можете писать в этом чате' };
    r.msg = m.id;
    m.card = { type: 'clip', round: r.id };
    clipRounds.push(r);
    if (kind === 'show') { clipStart(r); touch(m); return null; }
    pledge(r, uid);
    const want = kind === 'fail' ? 6 : CC.goal;
    for (let i = 0; i < want - 1; i++) {
      later(rnd(3, kind === 'fail' ? 25 : 45), () => { const w = pick(free().filter((o) => o !== uid)); if (w && r.s === 'collecting') pledge(r, w); });
    }
    // кто-то попал на паузу (тишина, опрос) или вы забрали чужое место — добираем
    const more = setInterval(() => {
      if (r.s !== 'collecting') { clearInterval(more); return; }
      if (kind !== 'fail' && now() > r.until - CC.collect_seconds + 50) { const w = pick(free()); if (w) pledge(r, w); }
    }, 4000);
    return null;
  }
  window.lcSandboxClip = (kind) => {
    stopClip(clipNow());
    const cat = pick(clipCats());
    if (cat) startClip(kind === 'show' ? TEACHER_BOT : pick(free()), cat, kind);
  };

  // ── Эмоции, опросы, итоги — те же правила, что на сервере (LiveChatRoom) ──
  function proposeEmotion(uid, code) {
    if (!catalog.some((c) => c.code === code)) return { error: 'emotion', message: 'Такой эмоции нет' };
    if (levelOf(uid) < SC.emotionLevel) return { error: 'level', message: 'Делиться эмоциями можно с ' + SC.emotionLevel + ' уровня акулы' };
    if (pollActive(polls[polls.length - 1])) return { error: 'poll', message: 'Сейчас идёт опрос — эмоции после него' };
    const act = activeEmo();
    const same = act.find((e) => e.code === code);
    if (same) return supportEmotion(uid, same.id);
    if (act.length >= SC.emotionMax) return { error: 'full', message: 'Максимум эмоций на экране' };
    const at = lastEmo.get(uid);
    if (at && at + SC.emotionCooldown > now()) {
      const w = at + SC.emotionCooldown - now();
      return { error: 'cooldown', message: 'Следующей эмоцией можно поделиться через ' + Math.floor(w / 60) + ':' + String(w % 60).padStart(2, '0') };
    }
    const e = { id: emoId++, code, uid, n: users.get(uid).n, ends: now() + SC.emotionSeconds, supports: new Map() };
    emotions.push(e);
    lastEmo.set(uid, now());
    ver++;
    // «ученики» поддерживают эмоцию
    free().filter((x) => x !== uid).sort(() => Math.random() - 0.5).slice(0, Math.floor(rnd(2, 9)))
      .forEach((w) => later(rnd(2, 30), () => supportEmotion(w, e.id)));
    return null;
  }
  function supportEmotion(uid, id) {
    const e = emotions.find((x) => x.id === id && x.ends > now());
    if (!e) return { error: 'gone', message: 'Эмоция уже исчезла' };
    if (e.uid === uid || e.supports.has(uid)) return null;
    e.supports.set(uid, users.get(uid).n);
    ver++;
    return null;
  }
  function startPoll(options, q, seconds) {
    polls.forEach((p) => { if (!p.closed) p.closed = now(); });
    emotions.forEach((e) => { if (e.ends > now()) e.ends = now(); }); // опрос важнее эмоций
    const dur = seconds || SC.pollSeconds;
    const p = { id: pollId++, at: now(), ends: now() + dur, closed: null, options, q, votes: new Map() };
    polls.push(p);
    ver++;
    free().forEach((w) => {
      // «Пон» — чаще (72 %), в остальных опросах — первый вариант чуть популярнее.
      const opt = options ? (Math.random() < 0.45 ? 0 : Math.floor(Math.random() * options.length)) : (Math.random() < 0.72 ? 0 : 1);
      if (Math.random() < 0.85) later(rnd(2, Math.min(dur, 40) - 4), () => votePoll(w, opt));
    });
  }
  function closePoll() {
    polls.forEach((p) => { if (!p.closed) p.closed = now(); });
    ver++;
  }
  function votePoll(uid, opt) {
    const p = polls[polls.length - 1];
    if (!pollActive(p)) return { error: 'poll', message: 'Опрос уже закончился' };
    if (!(opt >= 0 && opt < (p.options || [0, 1]).length)) return { error: 'option', message: 'Такого варианта нет' };
    if (p.votes.has(uid)) return { error: 'voted', message: 'Вы уже ответили' };
    p.votes.set(uid, { opt, name: users.get(uid).n });
    ver++;
    return null;
  }
  function stats() {
    const live = Array.from(msgs.values()).filter((m) => !m.del);
    const counts = new Map();
    live.forEach((m) => { if (!(users.get(m.uid) || {}).team) counts.set(m.uid, (counts.get(m.uid) || 0) + 1); });
    const top = Array.from(counts.entries()).sort((a, b) => b[1] - a[1]).slice(0, 5).map(([uid, c]) => ({ name: users.get(uid).n, c }));
    const roots = live.filter((m) => !m.th);
    return {
      online, messages: live.length, people: new Set(live.map((m) => m.uid)).size,
      questions: roots.filter((m) => m.q).length, unanswered: roots.filter((m) => m.q && !m.ans).length, top,
      open: roots.filter((m) => m.q && !m.ans).slice(0, 30).map((m) => ({ id: m.id, n: (users.get(m.uid) || {}).n, text: (m.text || '').slice(0, 120) })),
      polls: polls.slice().reverse().map(pollOut),
      emotions: emotions.filter((e) => !e.withdrawn).reverse().map((e) => {
        const c = catalog.find((x) => x.code === e.code) || {};
        return { e: c.e, label: c.label, n: e.n, c: e.supports.size, at: e.ends - SC.emotionSeconds };
      }),
    };
  }
  setInterval(() => { online = Math.max(38, Math.min(58, online + Math.round(rnd(-2, 2)))); peak = Math.max(peak, online); }, 10000);

  // Ученик — не больше 3 реакций на сообщение: новая вытесняет самую раннюю.
  const order = new Map(); // id сообщения + ':' + uid → [id реакций по порядку]
  function toggleReaction(m, uid, tid) {
    if (!rx.has(m.id)) rx.set(m.id, new Map());
    const r = rx.get(m.id);
    if (!r.has(tid)) r.set(tid, new Set());
    const set = r.get(tid);
    const key = m.id + ':' + uid;
    const mine = order.get(key) || [];
    if (set.has(uid)) {
      set.delete(uid);
      order.set(key, mine.filter((x) => x !== tid));
    } else {
      if (!(users.get(uid) || {}).team) {
        while (mine.length >= 3) { const old = mine.shift(); r.get(old) && r.get(old).delete(uid); }
      }
      set.add(uid);
      mine.push(tid);
      order.set(key, mine);
    }
    touch(m);
  }
  function setAnswered(m, yes) {
    m.ans = yes;
    m.ansTs = yes ? now() : null;
    touch(m);
    if (yes && m.uid !== V.id && Math.random() < 0.6) {
      later(rnd(3, 8), () => add(m.uid, pick(['спасибо!', 'поняла, спасибо 🙏', 'аа, всё ясно', 'спасибо, теперь понятно']), { thread: m.id }));
    }
  }

  const realFetch = window.fetch.bind(window);
  window.fetch = function (input, init) {
    const url = String(typeof input === 'string' ? input : input.url);
    if (url.indexOf('/__sandbox/') === -1) return realFetch(input, init);
    const u = new URL(url, location.href);
    const path = u.pathname.slice(u.pathname.indexOf('/__sandbox/') + 11);
    const method = (init && init.method) || 'GET';
    let data = {};
    try { data = init && init.body ? JSON.parse(init.body) : {}; } catch (e) { /* пусто */ }
    // Небольшая задержка — как у настоящего сервера.
    return new Promise((resolve) => setTimeout(() => resolve(handle(method, path, u.searchParams, data)), 120 + Math.random() * 150));
  };

  // ── Поведение «учеников» ─────────────────────────────────────────
  const MAIN = C.mainReactions || [];
  const HEART = C.heart;
  const free = () => studentIds.filter((id) => !mutedNow(id));
  const ANSWERS = ['134', '134', '13', '134', '143', '1 3 4', '+', '134!', '234', 'не знаю(', '14', '134 вроде'];
  const THANKS = ['спасибо!', 'понял', 'поняла 👍', 'ага, ясно', 'спасибо, понятно', 'ооо понятно'];
  const CHIME = ['+1, тоже не понял', 'у меня тот же вопрос', 'там же вроде ответ в учебнике есть', 'я думаю, это про промышленный переворот', 'плюсую'];

  function react(m) {
    const author = users.get(m.uid) || {};
    if (!V.team && !author.team && !m.del && /134/.test(m.text || '')) {
      later(m.uid === V.id ? 3 : rnd(3, 9), () => { if (!m.del) giveReward(m, TEACHER_BOT); });
    }
    if (author.team) {
      // Сообщение преподавателя: реакции, на «пишем ответ» — поток ответов.
      if (!m.th) {
        const n = Math.floor(rnd(1, 5));
        for (let i = 0; i < n; i++) {
          const who = pick(free());
          if (who) later(rnd(1.5, 7), () => { if (!m.del && MAIN.length) toggleReaction(m, who, i === 0 && HEART ? HEART : pick(MAIN)); });
        }
        if (/ответ|пишите|напишите|пишем|вариант|кто готов|плюс/i.test(m.text)) {
          const crowd = free().sort(() => Math.random() - 0.5).slice(0, Math.floor(rnd(6, 11)));
          crowd.forEach((who) => later(rnd(2, 14), () => add(who, pick(ANSWERS))));
        }
      } else {
        // Ответ преподавателя в ветке ученика — автор благодарит, иногда реакцией.
        const root = msgs.get(m.th);
        if (root && !users.get(root.uid).team && root.uid !== V.id) {
          if (Math.random() < 0.7) later(rnd(4, 9), () => add(root.uid, pick(THANKS), { thread: root.id }));
          if (HEART && Math.random() < 0.5) later(rnd(2, 5), () => toggleReaction(m, root.uid, HEART));
        }
      }
      return;
    }
    if (m.uid === V.id && !V.team) {
      // Ученик (вы): вопрос — «преподаватель» отвечает в ветке через 15 с.
      if (m.q) later(15, () => { setAnswered(m, true); add(TEACHER_BOT, 'Хороший вопрос, ответил голосом 🙂', { thread: m.id }); });
      else if (!m.th && Math.random() < 0.35) later(rnd(5, 12), () => { const w = pick(free()); if (w) add(w, pick(CHIME), { thread: m.id }); });
      if (Math.random() < 0.4) later(rnd(2, 6), () => { const w = pick(free()); if (w && MAIN.length) toggleReaction(m, w, pick(MAIN)); });
      return;
    }
    if (Math.random() < 0.25 && MAIN.length) {
      const w = pick(free());
      if (w && w !== m.uid) later(rnd(2, 8), () => { if (!m.del) toggleReaction(m, w, pick(MAIN)); });
    }
    // Вопросы иногда обсуждают в ветке.
    if (m.q && !m.th && Math.random() < 0.5) {
      const w = pick(free().filter((x) => x !== m.uid));
      if (w) later(rnd(6, 15), () => add(w, pick(CHIME), { thread: m.id }));
    }
  }

  // ── Сценарий урока: [секунда, кто, текст, {q, key, in}] ────────
  // key — метка сообщения, in — ответить в ветке сообщения с этой меткой.
  const T = TEACHER_BOT;
  const script = [
    [0, 101, 'Здравствуйте! 👋'], [3, 102, 'всем привет'], [6, 103, 'добрый вечер'], [9, 104, 'а запись будет?', { key: 'rec' }],
    [12, 105, 'Здрасьте)'], [14, 109, 'будет, в прошлый раз была', { in: 'rec' }], [16, 106, '+'],
    [18, T, 'Всем привет! Начинаем через минуту, подключайтесь'],
    [26, 101, 'А домашку на когда сдавать?', { q: true }], [34, 107, 'Всем привет, я опоздала немного'],
    [42, 104, 'Слышно хорошо'], [50, 109, 'а презентацию скинете?', { key: 'pres' }], [56, 111, 'тоже хочу презентацию', { in: 'pres' }],
    [60, T, 'Ребята, пишем ответ на задание 6 цифрами без пробелов 👇'],
    [75, 102, 'а будет разбор 25 задания сегодня?', { q: true }], [90, 105, 'можно помедленнее пожалуйста 🙏'],
    [104, 108, 'ахахах'], [105, 108, 'ахахах'], [106, 108, 'АХАХАХ'], [107, 108, 'лол'], [108, 108, 'ахахах'], [109, 108, 'ахах'],
    [125, 103, 'А чем традиционное общество отличается от индустриального? Там же тоже было производство', { q: true, key: 'trad' }],
    [133, 106, 'там ручной труд был, а не машины', { in: 'trad' }], [140, 103, 'а, точно', { in: 'trad' }],
    [146, 106, 'в чате кто-нибудь из Казани есть?', { key: 'kzn' }], [152, 110, 'я из Казани)', { in: 'kzn' }], [158, 112, 'и я!', { in: 'kzn' }],
    [160, 108, 'скучно, го лучше в доту'], [175, 107, 'А в задании 6 обязательно писать цифры по возрастанию?', { q: true }],
    [190, T, 'Верно — 134. Разбираем, почему не 4'], [200, 101, 'понятно 👍'], [215, 104, 'можно ещё раз пример?'],
    [230, 102, 'я не понял почему 4 неверно', { q: true, key: 'four' }], [240, 101, '4 про индустриальное же', { in: 'four' }],
    [250, 111, 'а у меня 13 получилось, это сколько баллов?', { q: true }],
    [265, 105, 'спасибо, очень понятно объясняете ❤️'], [285, 103, 'А на пробнике такое будет?', { q: true }],
    [300, 112, 'всем привет, что я пропустил?', { key: 'miss' }], [306, 109, 'разбирали задание 6, ответ 134', { in: 'miss' }], [310, 106, '+'],
    [320, T, 'Перерыв 5 минут, потом задание 8'], [330, 107, 'я тоже не понимаю про постиндустриальное', { q: true }],
    [345, 109, 'а можно вопрос не по теме? как готовиться к сочинению?', { q: true }], [360, 108, 'а когда закончим?'],
    [380, 110, 'сделайте громче пожалуйста'], [395, 111, 'всё слышно нормально'],
    // эмоции учеников
    [92, 105, null, { emo: 'slow' }], [128, 103, null, { emo: 'brain' }], [205, 101, null, { emo: 'based' }],
    [268, 105, null, { emo: 'vibe_up' }], [334, 107, null, { emo: 'break' }], [372, 110, null, { emo: 'lol' }],
    // «преподаватель» (когда вы смотрите как ученик)
    [68, 108, null, { clip: 'ask' }],
    [150, T, null, { act: 'poll' }], [240, T, null, { act: 'quiet' }], [325, T, null, { act: 'break' }],
  ].sort((a, b) => a[0] - b[0]);
  const ambient = [
    'а можно повторить?', 'спасибо!', 'понятно', 'записываю', '+', 'а где это в учебнике?', 'интересно',
    'а это в каком задании бывает?', 'ничего не понятно 😭', 'а если два варианта верные?', '🔥🔥🔥', 'круто',
    'а можно ещё пример?', 'у меня всё правильно!', 'а ДЗ большое будет?',
  ];
  const ambientQ = ['а это точно будет на ЕГЭ?', 'а как отличить смешанную экономику от рыночной?', 'а критерии тут какие?'];

  const keys = {};
  let elapsed = 0;
  let lastTick = Date.now();
  let step = 0;
  let nextAmbient = 410;
  setInterval(() => {
    const t = Date.now();
    elapsed += ((t - lastTick) / 1000) * speed();
    lastTick = t;
    while (step < script.length && script[step][0] <= elapsed) {
      const [, who, text, o] = script[step++];
      const opts = o || {};
      if (who === T && viewerIsTeacher) continue; // преподаватель здесь — вы
      if (opts.clip) { if (!clipNow() && C.clips && C.clips.length) startClip(who, pick(clipCats()), opts.clip); continue; }
      if (opts.emo) { proposeEmotion(who, opts.emo); continue; }
      if (opts.act === 'poll') { startPoll(); continue; }
      if (opts.act === 'quiet') { room.quietUntil = now() + 60; ver++; add(T, 'Минуту тишины — решаем задание. Вопросы можно', {}); continue; }
      if (opts.act === 'break') { room.breakUntil = now() + 300; ver++; continue; }
      const m = add(who, text, { q: !!opts.q, thread: opts.in ? keys[opts.in] : null });
      if (m && opts.key) keys[opts.key] = m.id;
    }
    if (step >= script.length && elapsed >= nextAmbient) {
      const q = Math.random() < 0.2;
      const who = pick(free());
      if (who) add(who, q ? pick(ambientQ) : pick(ambient), { q });
      if (Math.random() < 0.3) { const w = pick(free().filter((x) => levelOf(x) >= SC.emotionLevel)); if (w) proposeEmotion(w, pick(catalog).code); }
      nextAmbient = elapsed + rnd(12, 35);
    }
  }, 400);
})();
