/*
 * Чат трансляции. Без сборки, vanilla JS.
 * Сервер — App\Http\Controllers\LiveChat\*, логика — App\Service\LiveChat.
 * Песочница (/live-chat/sandbox) подменяет сервер в браузере —
 * public/js/live-chat-sandbox.js: при изменении JSON ленты правь и её.
 *
 * Обмен — опрос: «что изменилось после версии N» раз в 2 с (вкладка
 * свёрнута — раз в 15 с). Каждое изменённое сообщение приходит целиком
 * (с реакциями и отметками) — здесь его просто перерисовываем на месте (morph).
 *
 * Ответы живут в ветках: сообщение с th (id исходного) в общую ленту не
 * попадает, у исходного — сводка tc (сколько ответов, кто). Ветка раскрывается
 * прямо под сообщением, как на форумах, с полосой слева. Реакции команды (tr) —
 * отдельно от общего счётчика (rx), аватаркой с эмодзи.
 *
 * Режимы (cfg.mode): live — чат эфира на странице урока; replay — чат в записи
 * (сообщения появляются по времени видео); console — пульт эфира для OBS.
 * Текст сообщений вставляется только через textContent — никакого HTML.
 */
(function () {
  'use strict';

  document.querySelectorAll('[data-live-chat]').forEach((root) => {
    try {
      init(root, JSON.parse(root.getAttribute('data-live-chat')));
    } catch (e) {
      console.error('live-chat', e);
    }
  });

  // Карандаш — resources/views/components/icon/edit-02.blade.php.
  const PENCIL = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none"><path d="M11 4H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-5" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/><path d="M18.375 2.625a1.768 1.768 0 0 1 2.5 2.5L12 14l-4 1 1-4 9.375-8.375Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>';

  function init(root, cfg) {
    const isReplay = cfg.mode === 'replay';
    const isConsole = cfg.mode === 'console';
    const touch = window.matchMedia('(hover: none)').matches;
    const phone = window.matchMedia('(max-width: 767px)').matches;
    // Повёрнутый вид (кнопка «Повернуть», setRotated): вся страница повёрнута
    // на 90° по часовой. Всплывашки живут в body и тоже повёрнуты, а экранные
    // координаты (clientX/Y, getBoundingClientRect) — нет: переводим их в
    // координаты страницы. rotW — ширина экрана, на которую сдвинута страница.
    let rotW = 0;
    const isRot = () => rotW > 0;
    // Видео с чатом на весь экран (ПК, кнопка «Во весь экран» плеера):
    // на экране только блок .lc-layout, поэтому всплывашки кладём в него —
    // из body их не было бы видно.
    let fsRoot = null;
    const popRoot = () => fsRoot || document.body;
    const viewW = () => (isRot() ? document.body.offsetWidth : window.innerWidth);
    const viewH = () => (isRot() ? document.body.offsetHeight : window.innerHeight);
    function rectOf(elm) {
      const r = elm.getBoundingClientRect();
      if (!isRot()) return r;
      const left = r.top, top = rotW - r.right;
      return { left, top, width: r.height, height: r.width, right: left + r.height, bottom: top + r.width };
    }
    // точка касания/мыши в координатах страницы
    const ptX = (t) => (isRot() ? t.clientY : t.clientX);
    const ptY = (t) => (isRot() ? rotW - t.clientX : t.clientY);

    const S = {
      v: 0,
      me: cfg.me,
      state: cfg.state,
      msgs: new Map(),        // исходные сообщения в ленте: id → msg
      qOnly: new Map(),       // старые неотвеченные вопросы (только во вкладке)
      pinned: null,
      view: 'chat',           // chat | questions
      open: new Set(),        // раскрытые ветки (id исходных)
      threads: new Map(),     // загруженные ветки: id исходного → Map(id → ответ)
      target: null,           // куда пишем: {root, quote} — ответ в ветке
      editing: null,          // своё сообщение, которое сейчас правим
      question: false,
      slowUntil: 0,
      votedAt: 0,             // когда ученик ответил на опрос (карточка над свёрнутым чатом)
      unseen: 0,
      unseenReplies: [],      // id веток, где ответили мне
      unseenMentions: [],     // упоминания меня, которых не видно: {id, th}
      zoom: 1,                // размер текста чата (A− / A+)
      more: false,
      entered: !cfg.askName || isReplay || isConsole,
      replayAll: false,
      room: { breakUntil: null, quietUntil: null },
      emo: [],                // эмоции над лентой
      poll: null,             // опрос: «Пон / Не пон», «1 или 2», свои варианты
      online: null,           // сколько в чате (видит команда)
      videoTime: 0,
      replayShift: 0,
      player: null,
    };
    const reactions = new Map(cfg.reactions.map((r) => [r.id, r]));

    // Стикеры с героями сайта: сообщение с карточкой {type: 'sticker', code}.
    const stickers = new Map((cfg.stickers || []).map((s) => [s.code, s]));
    const isSticker = (m) => !!(m && m.card && m.card.type === 'sticker');
    function stickerImg(s, cls) {
      const img = el('img', cls);
      img.src = s.img;
      img.alt = 'Стикер «' + s.label + '»';
      img.draggable = false;
      return img;
    }
    // «Тикток» — ролики за корм (live-chat-clips.js).
    const clips = window.LiveChatClips({
      root, cfg, S, isReplay, el, btn, api, url, toast, popRoot, popMenu, closeMenus, rectOf, ptX, ptY, poll: (n) => poll(n),
    });

    // ── Разметка ───────────────────────────────────────────────────
    root.classList.add('lc', 'lc--' + cfg.mode);
    root.innerHTML = '';
    const head = el('div', 'lc-head');
    const title = el('div', 'lc-title', 'Чат');
    const pill = el('span', 'lc-pill');
    title.append(pill);
    head.append(title);

    const tabs = el('div', 'lc-tabs');
    const tabChat = btn('lc-tab is-active', 'Чат', () => setView('chat'));
    const tabQ = btn('lc-tab', 'Вопросы', () => setView('questions'));
    const qCount = el('span', 'lc-count');
    tabQ.append(qCount);
    tabs.append(tabChat, tabQ);
    if (S.me.team && !isReplay) head.append(tabs);
    // Ученик: «Мои вопросы» — появляются, когда он задал хотя бы один вопрос.
    // Там его вопросы с отметкой «есть ответ» и веткой с ответом.
    const mineQ = !S.me.team && !isReplay;
    if (mineQ) {
      tabQ.firstChild.textContent = 'Мои вопросы';
      tabs.classList.add('lc-tabs--mine');
      tabs.hidden = true;
      head.append(tabs);
    }

    // Когда видны вкладки, они и есть заголовок: «Чат» не пишем дважды,
    // точка статуса переезжает на вкладку «Чат».
    function syncHead() {
      const tabsOn = !!tabs.parentNode && !tabs.hidden;
      title.hidden = tabsOn;
      (tabsOn ? tabChat : title).append(pill);
    }
    // Распорка: всё, что правее, прижато к правому краю шапки.
    const grow = el('span', 'lc-grow');
    head.append(grow);

    // «Ваше имя: Аня К. ✎» — у ученика в настройках (шестерёнка).
    const nameBox = el('div', 'lc-namebox');
    nameBox.hidden = true;

    // Телефон: чат сворачивается в одну строку с последним сообщением и
    // счётчиком новых — для тех, кто хочет просто смотреть.
    const ticker = btn('lc-ticker', '', () => setFolded(false));
    const tickerText = el('span', 'lc-ticker-text', 'Чат свёрнут');
    const tickerCount = el('span', 'lc-ticker-count');
    tickerCount.hidden = true;
    ticker.append(tickerText, tickerCount);
    // Полный экран (ПК) и горизонтальный телефон: в свёрнутой строке вместо
    // последнего сообщения — только кнопки «Чат» и «Мои вопросы» (со счётчиком
    // новых ответов), а сами сообщения всплывают над строкой и тают (floatMsg).
    const foldBar = el('div', 'lc-foldbar');
    const fbChat = btn('lc-fb', '💬 Чат', () => setFolded(false));
    const fbQ = btn('lc-fb', '❓ Мои вопросы', () => { setFolded(false); setView('questions'); });
    const fbQn = el('span', 'lc-fb-n');
    fbQn.hidden = true;
    fbQ.append(fbQn);
    fbQ.hidden = true;
    foldBar.append(fbChat, fbQ);
    const floats = el('div', 'lc-floats');
    const fold = btn('lc-fold', '', () => setFolded(!root.classList.contains('is-folded')));
    fold.setAttribute('aria-label', 'Свернуть чат');
    fold.title = 'Свернуть чат';
    fold.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>';
    // Размер текста чата (A− / A+) — запоминается в браузере.
    const ZOOMS = [['Мелкий', 0.9], ['Обычный', 1], ['Крупный', 1.15], ['Очень крупный', 1.3]];
    // Настройки (шестерёнка): имя в чате и размер текста — меняют редко,
    // а в шапке им тесно.
    const gearBtn = btn('lc-zoom lc-gear', '', () => settingsMenu());
    gearBtn.innerHTML = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12.22 2h-.44a2 2 0 0 0-2 2v.18a2 2 0 0 1-1 1.73l-.43.25a2 2 0 0 1-2 0l-.15-.08a2 2 0 0 0-2.73.73l-.22.38a2 2 0 0 0 .73 2.73l.15.1a2 2 0 0 1 1 1.72v.51a2 2 0 0 1-1 1.74l-.15.09a2 2 0 0 0-.73 2.73l.22.38a2 2 0 0 0 2.73.73l.15-.08a2 2 0 0 1 2 0l.43.25a2 2 0 0 1 1 1.73V20a2 2 0 0 0 2 2h.44a2 2 0 0 0 2-2v-.18a2 2 0 0 1 1-1.73l.43-.25a2 2 0 0 1 2 0l.15.08a2 2 0 0 0 2.73-.73l.22-.39a2 2 0 0 0-.73-2.73l-.15-.08a2 2 0 0 1-1-1.74v-.5a2 2 0 0 1 1-1.74l.15-.09a2 2 0 0 0 .73-2.73l-.22-.38a2 2 0 0 0-2.73-.73l-.15.08a2 2 0 0 1-2 0l-.43-.25a2 2 0 0 1-1-1.73V4a2 2 0 0 0-2-2z"/><circle cx="12" cy="12" r="3"/></svg>';
    gearBtn.title = 'Настройки';
    gearBtn.setAttribute('aria-label', 'Настройки');
    if (cfg.mode !== 'console') head.append(gearBtn);
    function settingsMenu() {
      if (toggleSame(gearBtn)) return;
      closeMenus();
      const menu = el('div', 'lc-menu lc-settings');
      renderNameBox();
      if (!nameBox.hidden) menu.append(el('div', 'lc-set-label', 'Имя в чате'), nameBox);
      menu.append(el('div', 'lc-set-label', 'Размер текста'));
      const sizes = el('div', 'lc-sizes');
      ZOOMS.forEach(([label, z]) => {
        const b = btn('lc-size' + (z === S.zoom ? ' is-on' : ''), 'A', () => {
          setZoom(z);
          sizes.querySelectorAll('.lc-size').forEach((x) => x.classList.toggle('is-on', x === b));
        });
        b.style.fontSize = Math.round(14 * z) + 'px';
        b.title = label;
        b.setAttribute('aria-label', 'Размер текста: ' + label.toLowerCase());
        sizes.append(b);
      });
      menu.append(sizes);
      if (clips.enabled) menu.append(el('div', 'lc-set-label', 'Тиктоки на эфире'), clips.settingsRow());
      // Приглушение видео — только ночью (тёмная тема) и только рядом с
      // плеером урока; значение хранит тема сайта (partials/theme-head).
      if (window.ptTheme && document.documentElement.classList.contains('theme-dark')
          && document.querySelector('iframe[data-kinescope-id]')) {
        const dimHead = el('div', 'lc-set-label lc-dim-head');
        const dimVal = el('span', 'lc-dim-val');
        dimHead.append(document.createTextNode('Приглушить видео'), dimVal);
        const dim = document.createElement('input');
        dim.type = 'range';
        dim.className = 'lc-dim';
        dim.min = '0';
        dim.max = String(window.ptTheme.videoDimMax || 40);
        dim.step = '5';
        dim.setAttribute('aria-label', 'Приглушить видео, процентов');
        const showDim = () => {
          dimVal.textContent = dim.value === '0' ? 'выкл' : dim.value + '%';
          dim.style.setProperty('--fill', (dim.value / dim.max * 100) + '%');
        };
        dim.value = String(window.ptTheme.videoDim());
        showDim();
        dim.addEventListener('input', () => { window.ptTheme.setVideoDim(Number(dim.value)); showDim(); });
        menu.append(dimHead, dim);
      }
      popRoot().append(menu);
      placeMenu(menu, gearBtn);
      armMenu(menu, gearBtn);
    }
    // «Повернуть»: телефон вертикально, рядом видео (страница урока) — см. setRotated().
    const rotBtn = btn('lc-zoom lc-rot', '', () => setRotated(!rotated));
    rotBtn.innerHTML = '<svg viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="9" width="13" height="9" rx="2"/><path d="M14 3h2a5 5 0 0 1 5 5v1"/><path d="m19 7 2 2 2-2"/></svg>';
    rotBtn.hidden = true;
    if (cfg.mode !== 'console' && root.closest('.lc-layout')) head.append(rotBtn);
    function setZoom(z) {
      S.zoom = z;
      root.style.setProperty('--lc-zoom', String(z));
      root.classList.toggle('is-zoomed', z !== 1);
      try { if (z === 1) localStorage.removeItem('lc-zoom'); else localStorage.setItem('lc-zoom', String(z)); } catch (e) { /* приватный режим */ }
    }
    try {
      const z = Number(localStorage.getItem('lc-zoom'));
      if (ZOOMS.some((x) => x[1] === z)) setZoom(z);
    } catch (e) { /* нет — нет */ }
    head.append(ticker, foldBar, fold);

    let replayToggle = null;
    if (isReplay) {
      replayToggle = btn('lc-ghost', 'Весь чат', () => {
        S.replayAll = !S.replayAll;
        replayToggle.textContent = S.replayAll ? 'По видео' : 'Весь чат';
        renderReplay(true);
      });
      replayToggle.classList.add('lc-replay-all');
      head.append(replayToggle);
    }
    // ✕ — убрать чат (с эмоциями и опросами) в полном экране ПК и в
    // горизонтальном виде телефона, и на эфире, и в записи. Возвращается
    // после выхода из полного экрана / горизонтального вида (CSS —
    // .lc-layout.lc-chat-off, сброс — onFullscreen и onOrient). Корм в это
    // время приходит плашкой на месте чата (gift()), а в «повёрнутом» виде
    // остаётся кнопка вернуть вертикальный (.lc-unrot) — иначе не выйти.
    if (cfg.mode !== 'console' && root.closest('.lc-layout')) {
      const off = btn('lc-fsclose', '', () => {
        const box = root.closest('.lc-layout');
        if (!box) return;
        closeMenus();
        closeSheet();
        box.classList.add('lc-chat-off');
      });
      off.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
      off.title = 'Убрать чат до выхода из полноэкранного режима';
      off.setAttribute('aria-label', off.title);
      head.append(off);
    }

    // Пульт эфира — у команды прямо в чате (и на странице урока, и в OBS):
    // онлайн, «Пон / Не пон», перерыв, тишина, итоги урока.
    const consoleBar = el('div', 'lc-console');
    consoleBar.hidden = !S.me.team || isReplay;
    // Онлайн — в строке «Чат», чтобы кнопки пульта помещались в одну строку.
    const onlineEl = el('span', 'lc-online', '');
    onlineEl.title = 'Сейчас в чате';
    // У команды вкладки видны всегда — онлайн сразу за ними.
    if (S.me.team && !isReplay) head.insertBefore(onlineEl, grow);
    syncHead();
    let pollBtn = null;
    const POLL_IDLE = '👍 Опрос';
    if (S.me.admin && !isReplay) {
      pollBtn = btn('lc-cbtn', POLL_IDLE, (e) => pollMenu(e.currentTarget));
      consoleBar.append(
        pollBtn,
        btn('lc-cbtn', '☕ Перерыв', (e) => roomMenu(e.currentTarget, 'break')),
        btn('lc-cbtn', '🤫 Тишина', (e) => roomMenu(e.currentTarget, 'quiet')),
      );
    }
    // «Урок окончен» (только админ): закрыть чат сейчас — если Kinescope не
    // прислал конец эфира, не ждать страховки по расписанию. Видна, пока чат
    // открыт или «эфир прервался». Через подтверждение в меню.
    let endBtn = null;
    if (S.me.admin && !isReplay && cfg.url.close) {
      endBtn = btn('lc-cbtn', '🏁 Урок окончен', (e) => popMenu(e.currentTarget, [['Закрыть чат — урок окончен', endLesson, { danger: true }]]));
      endBtn.title = 'Закрыть чат сейчас, не дожидаясь сигнала Kinescope';
      consoleBar.append(endBtn);
    }
    const statsBtn = btn('lc-cbtn', '📊 Итоги', () => setView(S.view === 'stats' ? 'chat' : 'stats'));
    if (S.me.team && !isReplay) consoleBar.append(statsBtn);
    // Режим награждения: пока включён, нажатие на сообщение ученика — +1 корм
    // (повторно — забрать). На эфире так быстрее, чем меню на каждом ответе.
    let rewardBtn = null;
    if (S.me.team && !isReplay && cfg.url.reward) {
      rewardBtn = btn('lc-cbtn', '🐟 Наградить', () => setRewardMode(!S.rewardMode));
      rewardBtn.title = 'Нажимайте на верные ответы учеников — каждому +' + 1 + ' корм';
      consoleBar.append(rewardBtn);
    }
    // Боты чата (только админ): запустить, темп, остановить. Подсвечена, пока
    // какой-то бот в чате.
    let botBtn = null;
    if (S.me.admin && !isReplay && cfg.url.bots) {
      botBtn = btn('lc-cbtn', '🤖 Боты', (e) => botMenu(e.currentTarget));
      botBtn.title = 'Боты в чате: запустить, выбрать темп, остановить';
      consoleBar.append(botBtn);
    }

    // «Тикток» (только админ): включить, докинуть корм, убрать, запретить на уроке.
    let clipBtn = null;
    if (S.me.admin && !isReplay && cfg.url.clipToggle) {
      clipBtn = btn('lc-cbtn', '🎬 Тикток', (e) => clips.adminMenu(e.currentTarget));
      clipBtn.title = 'Ролики за корм: включить, докинуть, убрать с экрана';
      consoleBar.append(clipBtn);
    }

    const pinBar = el('div', 'lc-pin');
    // Над лентой: опрос «Пон / Не пон» или эмоции учеников (опрос важнее).
    const strip = el('div', 'lc-strip');
    strip.hidden = true;
    const banner = el('div', 'lc-banner');

    const bodyWrap = el('div', 'lc-bodywrap');
    const body = el('div', 'lc-body');
    const feed = el('div', 'lc-feed');
    const qList = el('div', 'lc-feed lc-qlist');
    qList.hidden = true;
    const empty = el('div', 'lc-empty');
    const statsView = el('div', 'lc-stats');
    statsView.hidden = true;
    body.append(feed, qList, statsView, empty);

    const jumpNew = btn('lc-jump', '', () => scrollBottom(true));
    jumpNew.hidden = true;
    const jumpReply = btn('lc-jump lc-jump--reply', '', () => {
      const id = S.unseenReplies.shift();
      updateJumpReply();
      if (!id) return;
      if (S.view !== 'chat') setView('chat');
      // К началу ветки — сообщению, на которое ответили: ответ под ним,
      // и видно, о чём шла речь.
      expand(id, false).then(() => flash(id, 'start'));
    });
    jumpReply.hidden = true;
    // «@ Вас упомянули» — к самому раннему непросмотренному упоминанию.
    const jumpMention = btn('lc-jump lc-jump--mention', '', () => {
      const x = S.unseenMentions.shift();
      updateJumpMention();
      if (!x) return;
      if (S.view !== 'chat') setView('chat');
      if (x.th) expand(x.th, false).then(() => flash(x.id)); else flash(x.id);
    });
    jumpMention.hidden = true;
    const jumps = el('div', 'lc-jumps');
    jumps.append(jumpMention, jumpReply, jumpNew);
    bodyWrap.append(body, jumps);

    const composer = el('div', 'lc-composer');
    const replyBar = el('div', 'lc-replybar');
    replyBar.hidden = true;
    const qTag = el('div', 'lc-qmode');
    qTag.hidden = true;
    // Во время «Тишины» вопрос включён принудительно (applyRoom): вместо крестика —
    // причина, плашка над лентой при открытой клавиатуре скрыта.
    const qText = el('span', '', '❓ Вопрос преподавателю');
    qTag.append(qText, btn('lc-x', '✕', () => setQuestion(false)));
    const notice = el('div', 'lc-notice');
    notice.hidden = true;
    const row = el('div', 'lc-row');
    const clip = btn('lc-clip', '', (e) => clipMenu(e.currentTarget));
    clip.setAttribute('aria-label', 'Прикрепить');
    clip.title = 'Вопрос, эмоция, тикток, стикер';
    clip.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5 12.5 20a5.5 5.5 0 0 1-7.8-7.8l8.9-8.9a3.7 3.7 0 0 1 5.2 5.2l-8.9 8.9a1.8 1.8 0 0 1-2.6-2.6l8.2-8.2"/></svg>';
    const input = document.createElement('textarea');
    input.className = 'lc-input';
    input.rows = 1;
    input.maxLength = cfg.max;
    input.placeholder = 'Сообщение';
    const send = btn('lc-send', '', () => submit());
    send.setAttribute('aria-label', 'Отправить');
    send.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20"><path d="M3.4 20.4 21 12 3.4 3.6 3.4 10.2 15 12 3.4 13.8z" fill="currentColor"/></svg>';
    if (!S.me.team) row.append(clip);
    else if (stickers.size) {
      // У команды скрепки нет — стикеры своей кнопкой на её месте.
      const stk = btn('lc-clip', '', (e) => stickerPicker(e.currentTarget));
      stk.setAttribute('aria-label', 'Стикеры');
      stk.title = 'Стикеры';
      stk.innerHTML = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13V8a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v8a4 4 0 0 0 4 4h5l7-7h-3a4 4 0 0 0-4 4v3M9 9.5v.01M15 9.5v.01M8.5 13a4 4 0 0 0 3 1.5"/></svg>';
      row.append(stk);
    }
    row.append(input, send);
    composer.append(replyBar, qTag, notice, row);

    root.append(head, consoleBar, pinBar, strip, banner, bodyWrap);
    // Нет связи с сервером — видно сразу, а не по «замершему» чату.
    const netBar = el('div', 'lc-banner is-net', 'Нет связи — переподключаюсь…');
    netBar.hidden = true;
    banner.after(netBar);
    if (!isReplay) root.append(composer);

    // Вход в чат: имя показывается при каждом входе, уже подставленное.
    let gate = null;
    if (!S.entered) {
      gate = el('div', 'lc-gate');
      const box = el('div', 'lc-gate-box');
      const lbl = el('label', 'lc-gate-label', 'В чате вы будете:');
      const nameInput = document.createElement('input');
      nameInput.className = 'lc-gate-input';
      nameInput.maxLength = cfg.nameMax;
      nameInput.value = S.me.name;
      const enter = btn('lc-btn', 'Войти в чат', async () => {
        const name = nameInput.value.trim();
        if (!name) return nameInput.focus();
        if (name !== S.me.name) {
          const ok = await saveName(name);
          if (!ok) return;
        }
        S.entered = true;
        gate.remove();
        renderComposer();
        // Телефон: видео + чат ровно на экран.
        if (phone) fitScreen();
        else input.focus();
      });
      nameInput.addEventListener('keydown', (e) => { if (e.key === 'Enter') enter.click(); });
      box.append(lbl, nameInput, enter);
      gate.append(box);
      root.append(gate);
    }
    let unreadFolded = 0;
    function setFolded(on) {
      if (on) { closeFloat(); closeMenus(); } // выбор реакций и меню живут поверх страницы — без чата повисли бы
      root.classList.toggle('is-folded', on);
      const hostEl = root.closest('.lc-host');
      if (hostEl) hostEl.classList.toggle('is-folded', on);
      fold.title = on ? 'Развернуть чат' : 'Свернуть чат';
      try { localStorage.setItem('lc-folded', on ? '1' : ''); } catch (e) { /* приватный режим */ }
      // опрос — карточкой над свёрнутым чатом, эмоции — слева внизу (или обратно)
      if (S.poll || S.emo.length) renderStrip();
      if (!on) {
        unreadFolded = 0;
        tickerCount.hidden = true;
        clearFloats();
        scrollBottom(false);
      } else if (hostEl && floats.parentNode !== hostEl) {
        hostEl.append(floats);
      }
    }
    function overlayMode() {
      return !!root.closest('.lc-layout') && (!!fsRoot || document.documentElement.classList.contains('lc-landscape'));
    }
    // Новое сообщение при свёрнутом чате в полном экране — полупрозрачной
    // плашкой над строкой; держится несколько секунд, на экране не больше 4.
    // Нажали — чат раскрывается на этом сообщении.
    function floatMsg(m) {
      if (!overlayMode() || !root.classList.contains('is-folded') || m.th || m.del || !m.text) return;
      const hostEl = root.closest('.lc-host');
      if (!hostEl) return;
      if (floats.parentNode !== hostEl) hostEl.append(floats);
      const b = el('div', 'lc-fmsg' + (m.team ? ' is-team' : ''));
      b.append(el('b', '', m.n), el('span', '', m.text));
      b.addEventListener('click', () => { setFolded(false); setView('chat'); setTimeout(() => flash(m.id), 60); });
      floats.append(b);
      void b.offsetWidth; // стартовое положение — до класса, иначе без анимации
      b.classList.add('is-in');
      const live = Array.from(floats.querySelectorAll('.lc-fmsg:not(.is-out)'));
      live.slice(0, Math.max(0, live.length - 4)).forEach(dropFloat);
      b._t = setTimeout(() => dropFloat(b), 9000);
    }
    function dropFloat(b) {
      clearTimeout(b._t);
      if (b.classList.contains('is-out')) return;
      b.classList.add('is-out');
      setTimeout(() => b.remove(), 400);
    }
    function clearFloats() {
      floats.querySelectorAll('.lc-fmsg').forEach((b) => { clearTimeout(b._t); b.remove(); });
    }
    // Ответы на мои вопросы, ещё не просмотренные во вкладке «Мои вопросы».
    const qAnsNew = new Set();
    function markAnswer(id) {
      if (S.view === 'questions' && !root.classList.contains('is-folded')) return;
      qAnsNew.add(id);
      updateFb();
    }
    function updateFb() {
      fbQn.hidden = !qAnsNew.size;
      fbQn.textContent = String(qAnsNew.size);
      fbQ.title = qAnsNew.size ? qAnsNew.size + ' ' + plural(qAnsNew.size, 'новый ответ', 'новых ответа', 'новых ответов') : '';
    }
    function tick(m) {
      tickerText.textContent = m.n + ': ' + m.text;
      if (root.classList.contains('is-folded') && m.uid !== S.me.id) {
        unreadFolded++;
        tickerCount.textContent = unreadFolded > 99 ? '99+' : String(unreadFolded);
        tickerCount.hidden = false;
      }
    }

    function fitScreen() {
      const layout = root.closest('.lc-layout');
      if (layout) layout.scrollIntoView({ block: 'start', behavior: 'smooth' });
    }

    // ── Утилиты ────────────────────────────────────────────────────
    function el(tag, cls, text) {
      const n = document.createElement(tag);
      if (cls) n.className = cls;
      if (text !== undefined) n.textContent = text;
      return n;
    }
    function btn(cls, text, onClick) {
      const b = el('button', cls, text);
      b.type = 'button';
      if (onClick) b.addEventListener('click', onClick);
      return b;
    }
    function url(name, m) {
      const u = cfg.url[name];
      return m === undefined ? u : u.replace(/\/(messages|mutes|emotions|statuses|clips)\/0(?=\/|$)/, '/$1/' + m);
    }
    async function api(method, u, data) {
      const res = await fetch(u, {
        method,
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
        body: data ? JSON.stringify(data) : undefined,
      });
      let json = {};
      try { json = await res.json(); } catch (e) { /* пусто */ }
      if (res.status === 419) toast('Страница устарела — обновите её');
      return { ok: res.ok, status: res.status, json };
    }
    async function getJson(u) {
      const res = await fetch(u, { credentials: 'omit', headers: { Accept: 'application/json' } });
      if (!res.ok) throw new Error(res.status);
      return res.json();
    }
    function hhmm(ts) {
      const d = new Date(ts * 1000);
      return String(d.getHours()).padStart(2, '0') + ':' + String(d.getMinutes()).padStart(2, '0');
    }
    function clock(sec) {
      sec = Math.max(0, Math.floor(sec));
      const h = Math.floor(sec / 3600), m = Math.floor((sec % 3600) / 60), s = sec % 60;
      return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(s).padStart(2, '0');
    }
    function plural(n, one, few, many) {
      const m10 = n % 10, m100 = n % 100;
      if (m10 === 1 && m100 !== 11) return one;
      if (m10 >= 2 && m10 <= 4 && (m100 < 12 || m100 > 14)) return few;
      return many;
    }
    let toastTimer;
    function toast(text) {
      let t = root.querySelector('.lc-toast');
      if (!t) { t = el('div', 'lc-toast'); root.append(t); }
      t.textContent = text;
      t.classList.add('is-on');
      clearTimeout(toastTimer);
      toastTimer = setTimeout(() => t.classList.remove('is-on'), 3000);
    }
    const HUES = [210, 340, 25, 145, 265, 190, 5, 300, 95, 45];
    function avatar(uid, name, av, cls) {
      const a = el('div', cls || 'lc-av');
      if (av) {
        const img = el('img');
        img.src = av;
        img.alt = '';
        img.loading = 'lazy';
        a.append(img);
      } else {
        a.textContent = (name || '?').trim().charAt(0).toUpperCase();
        a.style.background = 'hsl(' + HUES[uid % HUES.length] + ' 70% 88%)';
        a.style.color = 'hsl(' + HUES[uid % HUES.length] + ' 55% 32%)';
      }
      return a;
    }
    function nodesOf(id) {
      return root.querySelectorAll('.lc-msg[data-id="' + id + '"]');
    }
    function findMsg(id) {
      if (S.msgs.has(id)) return S.msgs.get(id);
      if (S.qOnly.has(id)) return S.qOnly.get(id);
      for (const t of S.threads.values()) if (t.has(id)) return t.get(id);
      return null;
    }

    // ── Упоминания @Имя ────────────────────────────────────────────
    // Упоминание — просто текст «@Аня К.». Подсвечиваются имена тех, кто
    // уже писал в чате; упомянули меня — сообщение выделено, как ответ мне.
    function chatPeople() {
      const out = new Map(); // имя → {uid, n, av, team, last}
      const add = (m) => {
        if (!m || m.del || (m.card && !isSticker(m)) || !m.n) return;
        const x = out.get(m.n);
        if (!x || x.last < m.id) out.set(m.n, { uid: m.uid, n: m.n, av: m.av || null, team: !!m.team, last: m.id });
      };
      S.msgs.forEach(add);
      S.qOnly.forEach(add);
      S.threads.forEach((t) => t.forEach(add));
      return out;
    }
    const isMe = (n) => !!(n && S.me.name && n.toLowerCase() === S.me.name.toLowerCase());
    // Имена героев в карточке итогов — тоже упоминания (в тексте сообщения их нет).
    function heroNames(card) {
      const h = card && card.type === 'summary' && card.blocks && card.blocks.heroes;
      if (!h) return [];
      return (h.top || []).map((t) => t.n).concat([h.first, h.msg, h.bird, h.curious, h.chatty, h.soul].filter(Boolean).map((x) => x.n));
    }
    function mentionsMe(m) {
      if (!m || m.uid === S.me.id || !S.me.name) return false;
      if (m.card) return heroNames(m.card).some(isMe);
      return !!m.text && m.text.toLowerCase().includes('@' + S.me.name.toLowerCase());
    }
    const escRe = (x) => x.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    function textWithMentions(text) {
      const box = el('div', 'lc-text');
      if (!text || text.indexOf('@') < 0) { box.textContent = text; return box; }
      const names = Array.from(chatPeople().keys());
      if (S.me.name && !names.includes(S.me.name)) names.push(S.me.name);
      if (!names.length) { box.textContent = text; return box; }
      names.sort((a, b) => b.length - a.length); // «Аня Ко.» раньше «Аня»
      const re = new RegExp('@(' + names.map(escRe).join('|') + ')', 'gi');
      let at = 0, mt;
      while ((mt = re.exec(text))) {
        if (mt.index > at) box.append(document.createTextNode(text.slice(at, mt.index)));
        const me = S.me.name && mt[1].toLowerCase() === S.me.name.toLowerCase();
        box.append(el('span', 'lc-at' + (me ? ' is-me' : ''), mt[0]));
        at = mt.index + mt[0].length;
      }
      if (at < text.length) box.append(document.createTextNode(text.slice(at)));
      return box;
    }
    function updateJumpMention() {
      const c = S.unseenMentions.length;
      jumpMention.hidden = !c;
      jumpMention.textContent = c > 1 ? '@ Вас упомянули · ' + c : '@ Вас упомянули';
    }
    // Меня упомянули, а сообщения не видно (ветка свёрнута, лента не внизу,
    // открыта другая вкладка) — плашка «@ Вас упомянули» и счётчик во вкладке.
    function noteMention(m) {
      if (!mentionsMe(m) || S.unseenMentions.some((x) => x.id === m.id)) return;
      bumpTitle();
      const visible = m.th ? S.open.has(m.th) && S.view === 'chat' : (S.view === 'chat' && following() && !held());
      if (visible) return;
      S.unseenMentions.push({ id: m.id, th: m.th || null });
      updateJumpMention();
    }

    // ── Отрисовка сообщения ────────────────────────────────────────
    // ctx: feed — общая лента; questions — вкладка «Вопросы»; thread — ответ в ветке.
    function renderMsg(m, ctx) {
      const n = el('div', 'lc-msg');
      n._m = m; // обработчики читают актуальное сообщение отсюда (см. morph)
      n.dataset.id = m.id;
      n.dataset.uid = m.uid;
      n.dataset.ts = isReplay && m.t !== undefined ? m.t : m.ts;
      if (m.q || m.reply) n.dataset.solo = '1'; // вопрос и цитата начинают новую группу
      if (m.team) n.classList.add('is-team');
      if (m.uid === S.me.id) n.classList.add('is-mine');
      if (m.reply && m.reply.uid === S.me.id && m.uid !== S.me.id) n.classList.add('is-to-me');
      if (ctx === 'thread') n.classList.add('is-reply');
      if (ctx !== 'thread' && S.open.has(m.id)) n.classList.add('is-open-root');

      n.append(avatar(m.uid, m.n, m.av));
      n.append(el('span', 'lc-gtime', isReplay && m.t !== undefined ? clock(m.t + S.replayShift) : hhmm(m.ts)));
      const main = el('div', 'lc-main');
      const top = el('div', 'lc-top');
      const name = el('span', 'lc-name', m.n);
      if (m.real) {
        name.classList.add('has-real');
        name.dataset.real = m.real;
        name.addEventListener('click', (e) => { e.stopPropagation(); name.classList.toggle('show-real'); });
      }
      top.append(name);
      if (m.b) top.append(el('span', 'lc-badge', m.b));
      if (m.st) top.append(el('span', 'lc-badge lc-status is-' + m.st.c, m.st.t));
      // Одна метка у вопроса: до ответа — «❓ Вопрос», после — «✓ Вопрос · есть ответ».
      if (m.q) {
        const a = el('span', 'lc-qtag' + (m.ans ? ' is-done' : ''), m.ans ? '✓ Вопрос · есть ответ' : '❓ Вопрос');
        if (m.ans && isReplay && m.ansT !== undefined) {
          a.classList.add('is-link');
          a.title = 'Перемотать к ответу';
          a.addEventListener('click', () => seekVideo(m.ansT + S.replayShift));
        }
        top.append(a);
      }
      const time = el('span', 'lc-time', isReplay && m.t !== undefined ? clock(m.t + S.replayShift) : hhmm(m.ts));
      if (isReplay) {
        time.classList.add('is-link');
        time.title = 'Перемотать видео сюда';
        time.addEventListener('click', () => seekVideo(m.t + S.replayShift));
      }
      if (m.ed) {
        const ed = el('span', 'lc-edited', 'изм.');
        ed.title = 'Сообщение изменено';
        top.append(ed);
      }
      top.append(time);
      main.append(top);

      if (m.reply) {
        const q = el('div', 'lc-quote');
        q.append(el('b', '', m.reply.n), el('span', '', m.reply.text));
        q.addEventListener('click', () => flash(m.reply.id));
        main.append(q);
      }
      if (m.card && m.card.type === 'summary') main.append(summaryCard(m.card));
      else if (clips.isClip(m)) {
        n.classList.add('is-clip'); // у кого тиктоки выключены — скрыты (CSS .no-clips)
        n.dataset.solo = '1';
        main.append(clips.card(m.card));
      }
      else if (isSticker(m) && stickers.has(m.card.code)) {
        n.classList.add('is-sticker');
        main.append(stickerImg(stickers.get(m.card.code), 'lc-sticker'));
      }
      else main.append(textWithMentions(m.text)); // стикера больше нет в наборе — подпись
      if (mentionsMe(m)) n.classList.add('is-to-me');
      main.append(renderChips(m, n));
      if (ctx !== 'thread' && m.tc && m.tc.c && !S.open.has(m.id)) main.append(threadLine(m, n));
      n.append(main);

      if (!isReplay) attachActions(n, m, ctx);
      return n;
    }

    // «💬 5 ответов» с аватарками ответивших — раскрывает ветку под сообщением.
    function threadLine(m, n) {
      const t = m.tc;
      const b = btn('lc-thline', '', () => toggleThread(n._m.id));
      const faces = el('span', 'lc-thfaces');
      (t.who || []).forEach((w) => faces.append(avatar(w.uid, w.n, w.av, 'lc-av lc-av--xs')));
      b.append(faces, el('span', '', t.c + ' ' + plural(t.c, 'ответ', 'ответа', 'ответов')));
      if (t.teach) b.append(el('span', 'lc-thteach', '· ответ преподавателя'));
      else if (t.last && !isReplay) b.append(el('span', 'lc-thlast', '· ' + hhmm(t.last)));
      return b;
    }

    // Эмодзи в плашке реакции проигрывает анимацию (~2 с), когда реакция
    // появилась или её стало больше — в том числе от своего нажатия. Сообщение
    // перерисовывается целиком, поэтому «играет до» помним по сообщению:
    // новая плашка подхватывает анимацию, а не обрывает её.
    const chipSeen = new Map(); // id сообщения → {ключ реакции → число}
    const chipAnim = new Map(); // 'id|ключ' → до какого времени играет
    const ANIM_MS = 2200;
    const calm = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function chipImg(r, mid, key, grew) {
      const img = reactionImg(r, false);
      if (img.tagName !== 'IMG' || !r.anim || !r.still || r.anim === r.still) return img;
      const k = mid + '|' + key;
      if (grew && !calm()) chipAnim.set(k, Date.now() + ANIM_MS);
      const left = (chipAnim.get(k) || 0) - Date.now();
      if (left > 0) {
        img.src = r.anim;
        setTimeout(() => { img.src = r.still; }, left);
      } else {
        chipAnim.delete(k);
      }
      return img;
    }

    function renderChips(m, n) {
      const box = el('div', 'lc-chips');
      const seen = chipSeen.get(m.id);
      const now = {};
      const grew = (key, c) => { now[key] = c; return !!seen && (seen[key] || 0) < c; };
      // Корм за верный ответ — первой плашкой: иконка корма, «+1» и кто дал.
      if (m.fd) {
        const f = S.me.team && cfg.url.reward
          ? btn('lc-chip lc-chip--fd', '', () => toggleReward(n._m))
          : el('span', 'lc-chip lc-chip--fd');
        f.title = 'Корм за верный ответ · ' + m.fd.by + (S.me.team ? ' · нажмите, чтобы забрать' : '');
        const ic = el('img', 'lc-fd-img');
        ic.src = cfg.corm && cfg.corm.chip ? cfg.corm.chip : '';
        ic.alt = '';
        f.append(ic, el('span', 'lc-chip-n', '+' + m.fd.c), avatar(m.fd.uid, m.fd.by, m.fd.av, 'lc-av lc-av--chip'));
        if (grew('fd', 1) && !calm()) {
          f.classList.add('is-new');
          setTimeout(() => { if (f.isConnected) cormBurst(f); }, 60);
        }
        box.append(f);
      }
      // Реакции команды — как в Telegram: такая же плашка, но справа вместо
      // числа — аватарка преподавателя. В общий счётчик не входят.
      (m.tr || []).forEach(([rid, uid, name, av]) => {
        const r = reactions.get(rid);
        if (!r) return;
        const mine = uid === S.me.id;
        const t = mine ? btn('lc-chip lc-chip--tr is-mine', '', () => react(n._m, rid, t)) : el('span', 'lc-chip lc-chip--tr');
        t.dataset.rid = rid;
        t.title = name + ' — реакция';
        t.append(chipImg(r, m.id, 't' + rid + ':' + uid, grew('t' + rid + ':' + uid, 1)), avatar(uid, name, av, 'lc-av lc-av--chip'));
        box.append(t);
      });
      (m.rx || []).forEach(([rid, count, mine]) => {
        const r = reactions.get(rid);
        if (!r || count < 1) return;
        const c = btn('lc-chip' + (mine ? ' is-mine' : ''), '', () => react(n._m, rid, c));
        c.dataset.rid = rid;
        c.append(chipImg(r, m.id, 'r' + rid, grew('r' + rid, count)), el('span', 'lc-chip-n', String(count)));
        c.disabled = !canReact();
        box.append(c);
      });
      // Кто поставил: до 3 аватарок последних учеников, по нажатию — окошко с
      // именами (reactorsPop). Реакции команды сюда не входят — они на плашках.
      if ((m.ra || []).length && (m.rx || []).some((x) => x[1] > 0)) {
        const total = m.rx.reduce((a, x) => a + x[1], 0);
        const faces = btn('lc-rav', '', () => reactorsPop(faces, n._m.id));
        faces.title = 'Кто поставил реакции';
        const st = el('span', 'lc-thfaces');
        m.ra.forEach(([uid, name, av]) => st.append(avatar(uid, name, av, 'lc-av lc-av--xs')));
        faces.append(st);
        if (total > m.ra.length) faces.append(el('span', 'lc-rav-more', '+' + (total - m.ra.length)));
        box.append(faces);
      }
      chipSeen.set(m.id, now);
      return box;
    }

    function reactionImg(r, animated) {
      if (r.format === 'lottie' && (animated || !r.still)) {
        const holder = el('span', 'lc-lottie');
        loadLottie().then((lottie) => {
          if (!lottie) { holder.textContent = r.emoji || '★'; return; }
          lottie.loadAnimation({ container: holder, renderer: 'svg', loop: !!animated && animated !== 'once', autoplay: !!animated, path: r.anim });
        });
        return holder;
      }
      const img = el('img', 'lc-rimg');
      img.alt = r.emoji || r.name;
      img.draggable = false;
      img.src = animated ? r.anim : (r.still || r.anim);
      if (r.format === 'png') img.classList.add('is-png');
      return img;
    }

    let lottiePromise = null;
    function loadLottie() {
      if (window.lottie) return Promise.resolve(window.lottie);
      if (!lottiePromise) {
        lottiePromise = new Promise((resolve) => {
          const s = document.createElement('script');
          s.src = cfg.lottie;
          s.onload = () => resolve(window.lottie || null);
          s.onerror = () => resolve(null);
          document.head.append(s);
        });
      }
      return lottiePromise;
    }

    function canReact() {
      return !isReplay && !S.me.demo && (S.state.s === 'open' || S.state.s === 'break');
    }

    // ── Действия над сообщением ────────────────────────────────────
    // «Ответить»: на исходное — ответ в его ветку; на ответ в ветке — с цитатой.
    function replyTo(m) {
      if (!canWriteNow()) return;
      const rootId = m.th || m.id;
      const rootMsg = m.th ? findMsg(m.th) : m;
      if (!rootMsg) return;
      // «Тишина»: отвечать можно только в ветке вопроса (как на сервере) —
      // говорим сразу, а не после набора текста
      if (S.quietForced && !rootMsg.q) { toast('Сейчас тишина — отвечать можно только на вопросы'); return; }
      expand(rootId, false);
      setTarget(rootMsg, m.th ? m : null);
    }

    // Двойной клик / двойной тап по сообщению — ❤ (первая реакция), как в Telegram.
    // Повтор снимает. По кнопкам, реакциям, цитате, имени — не срабатывает.
    function doubleHeart(n) {
      const skip = '.lc-actions, button, a, input, textarea, .lc-chip, .lc-rav, .lc-tr, .lc-quote, .lc-name, .lc-thline, .lc-thread, .lc-sum';
      const go = (e, x, y) => {
        if (e.target.closest(skip) || !canReact() || !firstMain() || S.rewardMode) return false;
        const m = n._m;
        if (!m || m.del || (m.card && !isSticker(m))) return false;
        const sel = window.getSelection ? window.getSelection() : null;
        if (sel) sel.removeAllRanges(); // двойной клик выделил слово — убираем
        const at = { isConnected: true, getBoundingClientRect: () => ({ left: x, top: y, right: x, bottom: y, width: 0, height: 0 }) };
        react(m, firstMain().id, at);
        return true;
      };
      if (!touch) {
        n.addEventListener('dblclick', (e) => go(e, e.clientX, e.clientY));
        return;
      }
      let last = 0, lx = 0, ly = 0, moved = false;
      n.addEventListener('touchstart', () => { moved = false; }, { passive: true });
      n.addEventListener('touchmove', () => { moved = true; last = 0; }, { passive: true });
      n.addEventListener('touchend', (e) => {
        if (moved || e.touches.length || !e.changedTouches.length) return;
        const p = e.changedTouches[0];
        const now = Date.now();
        if (now - last < 300 && Math.abs(p.clientX - lx) < 30 && Math.abs(p.clientY - ly) < 30) {
          last = 0;
          if (go(e, p.clientX, p.clientY)) e.preventDefault(); // экранные: rectOf переведёт
        } else {
          last = now; lx = p.clientX; ly = p.clientY;
        }
      });
    }

    function attachActions(n, m, ctx) {
      doubleHeart(n);
      if (!touch) {
        const bar = el('div', 'lc-actions');
        if (canReact() && firstMain()) {
          const heart = btn('lc-act lc-heart', '', () => react(n._m, firstMain().id, heart));
          heart.append(reactionImg(firstMain(), false));
          hoverPicker(heart, n);
          bar.append(heart);
        }
        if (canWriteNow()) {
          const r = btn('lc-act', '↩', () => replyTo(n._m));
          r.title = 'Ответить';
          bar.append(r);
        }
        // Своё сообщение: ⋯ — «Изменить» (первые 2 мин) и «Удалить».
        if (!S.me.admin && canDelete(m)) {
          const more = btn('lc-act', '⋯', (e) => popMenu(e.currentTarget, ownItems(n._m)));
          more.title = 'Изменить или удалить';
          bar.append(more);
        }
        if (S.me.team && m.q) bar.append(btn('lc-act lc-act--ok' + (m.ans ? ' is-on' : ''), '✓', () => answer(n._m)));
        if (canReward(m)) {
          const fd = btn('lc-act lc-act--fd' + (m.fd ? ' is-on' : ''), '🐟', () => toggleReward(n._m));
          fd.title = m.fd ? 'Забрать корм' : 'Корм за верный ответ (+1)';
          bar.append(fd);
        }
        if (S.me.admin) bar.append(btn('lc-act', '⋯', (e) => adminMenu(n._m, e.currentTarget)));
        if (bar.childElementCount) n.append(bar);
      } else {
        longPress(n, () => sheet(n));
        swipeReply(n, () => replyTo(n._m));
      }
    }

    // Обновление показанного сообщения на месте: меняются только изменившиеся
    // части. Если пересоздавать сообщение целиком (а реакции приходят часто),
    // клик, начатый на старом элементе и отпущенный на новом, теряется.
    function morph(old, fresh) {
      old._m = fresh._m;
      old.className = fresh.className;
      const a = Array.from(old.children), b = Array.from(fresh.children);
      if (a.length !== b.length || a.some((x, i) => x.className !== b[i].className)) { old.replaceWith(fresh); return fresh; }
      b.forEach((y, i) => {
        const x = a[i];
        if (x.outerHTML === y.outerHTML) return;
        const xa = Array.from(x.children), ya = Array.from(y.children);
        if (x.classList.contains('lc-main') && xa.length === ya.length) {
          ya.forEach((yy, j) => { if (xa[j]._set && yy._card) xa[j]._set(yy._card()); else if (xa[j].outerHTML !== yy.outerHTML) xa[j].replaceWith(yy); });
        } else {
          x.replaceWith(y);
        }
      });
      return old;
    }

    // Подряд идущие сообщения одного человека (меньше 2 минут) — группой, как в
    // Telegram: аватарка и имя только у первого. Ветка, вопрос, цитата —
    // начинают новую группу.
    function regroup(list) {
      let prev = null;
      Array.from(list.children).forEach((x) => {
        if (!x.classList.contains('lc-msg')) { prev = null; return; }
        const cont = prev && !x.dataset.solo && prev.dataset.uid === x.dataset.uid
          && Math.abs(Number(x.dataset.ts) - Number(prev.dataset.ts)) < 120
          && !prev.classList.contains('is-open-root');
        x.classList.toggle('is-cont', !!cont);
        prev = x.classList.contains('is-clip') ? null : x; // карточка ролика может быть скрыта
      });
    }

    function firstMain() {
      return cfg.reactions.find((r) => r.main && r.active) || cfg.reactions.find((r) => r.active);
    }

    // ПК: наведение на ❤️ раскрывает основной ряд, «›» или свайп влево — все
    // реакции (повторно «‹» — свернуть). Выбор живёт поверх страницы
    // (position: fixed), иначе его обрезает край ленты.
    // Закрывается не сразу: 0,7 с на то, чтобы довести мышь, а пока курсор
    // идёт по «коридору» между сердечком и панелью — не закрывается вовсе.
    let floatPicker = null, floatTimer = null;
    function closeFloat() {
      clearTimeout(floatTimer);
      floatTimer = null;
      document.removeEventListener('mousemove', floatCorridor);
      document.removeEventListener('mouseover', floatCorridor);
      if (floatPicker) { floatPicker.remove(); floatPicker = null; setTimeout(release, 0); }
    }
    function floatCorridor(e) {
      if (!floatPicker || !floatPicker._heart) return;
      // Место сердечка — на момент открытия: без наведения на сообщение оно скрыто,
      // его размер — ноль, и «коридор» растягивался от угла экрана.
      const a = floatPicker._heart;
      const b = floatPicker.getBoundingClientRect();
      const pad = 12;
      // над плеером (iframe) движения мыши не видно — считаем, что ушла
      const inside = e.target.tagName !== 'IFRAME' && e.clientX >= Math.min(a.left, b.left) - pad && e.clientX <= Math.max(a.right, b.right) + pad
        && e.clientY >= Math.min(a.top, b.top) - pad && e.clientY <= Math.max(a.bottom, b.bottom) + pad;
      if (inside) { clearTimeout(floatTimer); floatTimer = null; }
      else if (!floatTimer) floatTimer = setTimeout(closeFloat, 350);
    }
    function hoverPicker(heart, n) {
      const leave = () => { clearTimeout(floatTimer); floatTimer = setTimeout(closeFloat, 700); };
      heart.addEventListener('mouseenter', () => {
        clearTimeout(floatTimer);
        if (floatPicker && floatPicker.dataset.id === String(n._m.id)) return;
        closeFloat();
        floatPicker = picker(n, closeFloat, false);
        floatPicker.dataset.id = n._m.id;
        floatPicker._heart = heart.getBoundingClientRect();
        document.addEventListener('mousemove', floatCorridor);
        document.addEventListener('mouseover', floatCorridor);
        floatPicker.classList.add('is-float');
        popRoot().append(floatPicker);
        const r = heart.getBoundingClientRect();
        const fb = fitBox();
        floatPicker.style.left = Math.max(fb.L, Math.min(r.right - floatPicker.offsetWidth, fb.R - floatPicker.offsetWidth)) + 'px';
        const top = r.top - floatPicker.offsetHeight - 6;
        floatPicker.style.top = (top > 8 ? top : r.bottom + 6) + 'px';
        floatPicker.dataset.bottom = (top > 8 ? top : r.bottom + 6) + floatPicker.offsetHeight;
        floatPicker.dataset.up = top > 8 ? '1' : '';
        floatPicker.addEventListener('mouseenter', () => clearTimeout(floatTimer));
        floatPicker.addEventListener('mouseleave', leave);
      });
      heart.addEventListener('mouseleave', leave);
    }

    // holder — элемент сообщения (берём актуальное n._m) или само сообщение.
    function picker(holder, done, forSheet) {
      const cur = () => holder._m || holder;
      const p = el('div', 'lc-picker' + (forSheet ? ' is-sheet' : ''));
      const mainRow = el('div', 'lc-picker-row');
      const extraRow = el('div', 'lc-picker-row lc-picker-extra');
      let extraIndex = 0;
      let mainIndex = 0;
      cfg.reactions.filter((r) => r.active).forEach((r) => {
        const b = btn('lc-pick', '', () => {
          react(cur(), r.id, b);
          if (done) done();
        });
        b.title = r.name;
        const img = reactionImg(r, false);
        b.append(img);
        // Анимация грузится только при наведении — так выбор весит ~5 КБ на реакцию.
        if (!touch && r.format !== 'lottie') {
          b.addEventListener('mouseenter', () => { img.src = r.anim; });
          b.addEventListener('mouseleave', () => { img.src = r.still || r.anim; });
        }
        b.style.setProperty('--i', r.main ? mainIndex++ : extraIndex++);
        (r.main ? mainRow : extraRow).append(b);
      });
      p.append(mainRow);
      if (extraRow.childElementCount) {
        const more = btn('lc-pick lc-more', '', () => setAll(!p.classList.contains('is-all')));
        more.innerHTML = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m9 6 6 6-6 6"/></svg>';
        more.title = 'Все реакции';
        mainRow.append(more);
        p.append(extraRow);
        const setAll = (on) => {
          p.classList.toggle('is-all', on);
          more.title = on ? 'Свернуть' : 'Все реакции';
          // Раскрылся вверх — нижний край остаётся у сердечка.
          if (p.classList.contains('is-float') && p.dataset.up) {
            p.style.top = Math.max(8, Number(p.dataset.bottom) - p.offsetHeight) + 'px';
          }
        };
        // Свайп влево по реакциям — раскрыть, вправо — свернуть.
        let x0 = null;
        p.addEventListener('touchstart', (e) => { x0 = ptX(e.touches[0]); }, { passive: true });
        p.addEventListener('touchmove', (e) => {
          if (x0 === null) return;
          const dx = ptX(e.touches[0]) - x0;
          if (dx < -30) { x0 = null; setAll(true); } else if (dx > 30) { x0 = null; setAll(false); }
        }, { passive: true });
        p.addEventListener('wheel', (e) => { if (Math.abs(e.deltaX) > 20) setAll(e.deltaX > 0); }, { passive: true });
      }
      return p;
    }

    async function react(m, rid, fromEl) {
      if (!canReact()) return;
      const r = reactions.get(rid);
      let added;
      // Сразу у себя (оптимистично), сервер подтвердит следующим опросом
      // (и уберёт самую раннюю, если у ученика их стало больше трёх).
      if (S.me.team) {
        const tr = (m.tr || []).slice();
        const i = tr.findIndex((x) => x[0] === rid && x[1] === S.me.id);
        added = i < 0;
        if (added) tr.push([rid, S.me.id, S.me.name, null]); else tr.splice(i, 1);
        refresh(Object.assign({}, m, { tr }));
      } else {
        const mine = (m.rx || []).some(([id, , me]) => id === rid && me);
        added = !mine;
        const rx = (m.rx || []).map((x) => x.slice());
        const ex = rx.find((x) => x[0] === rid);
        if (ex) { ex[1] += mine ? -1 : 1; ex[2] = !mine; } else rx.push([rid, 1, true]);
        refresh(Object.assign({}, m, { rx: rx.filter((x) => x[1] > 0) }));
      }
      // Чуть позже: на телефоне сначала закрывается лист с реакциями.
      if (added && r) setTimeout(() => burst(r, fromEl, m.id, rid), 40);
      if (navigator.vibrate && touch) navigator.vibrate(10);
      const res = await api('POST', url('react', m.id), { reaction: rid });
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
    }

    // Появление реакции — один из четырёх вариантов, чтобы не приедалось.
    const BURSTS = ['rise', 'ring', 'confetti', 'pop'];
    let lastBurst = '';
    function burst(r, fromEl, id, rid) {
      if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      const node = Array.from(nodesOf(id)).find((x) => x.offsetParent);
      // Анимация — от той реакции, которую нажали, а не от первой своей.
      const chip = node && node.querySelector('.lc-chip.is-mine[data-rid="' + rid + '"], .lc-tr.is-mine[data-rid="' + rid + '"]');
      const anchor = (chip && chip.isConnected ? chip : (fromEl && fromEl.isConnected ? fromEl : null)) || node;
      if (!anchor || !anchor.getBoundingClientRect) return;
      const rect = rectOf(anchor);
      const kind = BURSTS.filter((k) => k !== lastBurst)[Math.floor(Math.random() * (BURSTS.length - 1))];
      lastBurst = kind;
      const fx = el('div', 'lc-burst lc-burst--' + kind);
      fx.style.left = rect.left + rect.width / 2 + 'px';
      fx.style.top = rect.top + rect.height / 2 + 'px';
      const emoji = (size, cls) => {
        // Сначала статичный кадр (уже в кэше) — анимация подменит его, как загрузится.
        const big = reactionImg(r, r.format === 'lottie' ? 'once' : false);
        big.classList.add(cls || 'lc-fx-main');
        big.style.setProperty('--s', size + 'px');
        if (r.format !== 'lottie' && r.anim !== big.src && !cls) {
          const pre = new Image();
          pre.onload = () => { big.src = r.anim; };
          pre.src = r.anim;
        }
        return big;
      };
      fx.append(emoji(kind === 'confetti' ? 34 : 54));
      if (kind === 'ring') fx.append(el('i', 'lc-fx-ring'), el('i', 'lc-fx-ring lc-fx-ring--2'));
      if (kind === 'rise') {
        for (let i = 0; i < 3; i++) {
          const s = emoji(18 + i * 4, 'lc-fx-mini');
          s.style.setProperty('--dx', (i - 1) * 22 + 'px');
          s.style.animationDelay = 90 + i * 110 + 'ms';
          fx.append(s);
        }
      }
      if (kind === 'confetti') {
        for (let i = 0; i < 6; i++) {
          const s = emoji(16 + (i % 3) * 3, 'lc-fx-mini');
          const a = -Math.PI / 2 + (i - 2.5) * 0.45;
          s.style.setProperty('--dx', Math.cos(a) * (52 + (i % 2) * 18) + 'px');
          s.style.setProperty('--dy', Math.sin(a) * (52 + (i % 2) * 18) + 'px');
          s.style.setProperty('--rot', (i % 2 ? 1 : -1) * (40 + i * 15) + 'deg');
          fx.append(s);
        }
      }
      if (kind === 'pop') {
        for (let i = 0; i < 6; i++) {
          const p = el('i', 'lc-spark');
          const a = (Math.PI * 2 * i) / 6 + 0.3;
          p.style.setProperty('--dx', Math.cos(a) * 34 + 'px');
          p.style.setProperty('--dy', Math.sin(a) * 34 + 'px');
          p.style.background = 'hsl(' + (200 + i * 30) + ' 85% 70%)';
          fx.append(p);
        }
      }
      popRoot().append(fx);
      setTimeout(() => fx.remove(), 1300);
      const n = chip && chip.querySelector('.lc-chip-n');
      if (n) n.classList.add('is-bump');
    }

    async function answer(m) {
      const res = await api('POST', url('answer', m.id), { answered: !m.ans });
      if (!res.ok) toast('Не получилось');
      poll(true);
    }

    // Одно открытое меню; повторное нажатие на ту же кнопку его закрывает.
    // Раньше обработчик «нажали мимо» от прошлого открытия закрывал новое меню —
    // скрепка открывалась через раз.
    let menuAnchor = null;
    let menuOff = null;
    let hintTimer = null;
    function armMenu(menu, anchor) {
      menuAnchor = anchor;
      const off = (e) => {
        // !isConnected — кнопка меню убрала себя по клику («Показать всех»):
        // это нажатие внутри, а не мимо.
        if (!e.target.isConnected || menu.contains(e.target) || (anchor && anchor.contains(e.target))) return;
        closeMenus();
      };
      menuOff = off;
      setTimeout(() => { if (menuOff === off) document.addEventListener('click', off); }, 0);
    }
    function toggleSame(anchor) {
      if (anchor && menuAnchor === anchor && document.querySelector('.lc-menu')) { closeMenus(); return true; }
      return false;
    }
    function popMenu(anchor, items, above) {
      if (toggleSame(anchor)) return;
      closeMenus();
      const menu = el('div', 'lc-menu');
      items.forEach(([label, fn, opts]) => {
        opts = opts || {};
        const b = btn('lc-menu-item' + (opts.danger ? ' is-danger' : ''), label, () => { closeMenus(); fn(); });
        if (opts.disabled) {
          b.disabled = true;
          if (opts.hint) {
            const h = el('span', 'lc-menu-hint', opts.hint);
            if (opts.until) h.dataset.until = opts.until; // живой отсчёт
            b.append(h);
          }
        }
        menu.append(b);
      });
      popRoot().append(menu);
      placeMenu(menu, anchor, above);
      if (menu.querySelector('[data-until]')) {
        hintTimer = setInterval(() => {
          menu.querySelectorAll('[data-until]').forEach((h) => {
            const l = Math.max(0, Number(h.dataset.until) - Math.floor(Date.now() / 1000));
            if (l > 0) { h.textContent = 'через ' + Math.floor(l / 60) + ':' + String(l % 60).padStart(2, '0'); return; }
            h.closest('button').disabled = false;
            h.remove();
          });
        }, 1000);
      }
      armMenu(menu, anchor);
    }
    function placeMenu(menu, anchor, above) {
      const r = rectOf(anchor);
      fitPop(menu, above ? r.top - menu.offsetHeight - 6 : r.bottom + 4, above ? r.left : r.right - menu.offsetWidth);
    }
    // Всплывашки — в пределах чата, а не поверх видео (и в полном экране
    // тоже). Чат свёрнут в строку — тогда в пределах экрана.
    function fitBox() {
      const b = { L: 8, T: 8, R: viewW() - 8, B: viewH() - 8 };
      if (!root.classList.contains('is-folded') && root.offsetParent) {
        const c = rectOf(root);
        b.L = Math.max(b.L, c.left + 4); b.R = Math.min(b.R, c.right - 4);
        b.T = Math.max(b.T, c.top + 4); b.B = Math.min(b.B, c.bottom - 4);
      }
      return b;
    }
    // Окно больше чата — по центру чата, немного выходит за края (но не за экран).
    function fitPop(pop, top, left) {
      const b = fitBox();
      const w = pop.offsetWidth, h = pop.offsetHeight;
      left = w > b.R - b.L ? (b.L + b.R - w) / 2 : Math.max(b.L, Math.min(left, b.R - w));
      top = h > b.B - b.T ? Math.min(top, viewH() - 8 - h) : Math.max(b.T, Math.min(top, b.B - h));
      pop.style.left = Math.max(8, Math.min(left, viewW() - 8 - w)) + 'px';
      pop.style.top = Math.max(8, top) + 'px';
    }
    // Окошко выросло (подгрузились имена) — снова вписать.
    function refit(pop, anchor) {
      const r = rectOf(anchor);
      fitPop(pop, r.bottom + 6, parseFloat(pop.style.left) || r.left);
    }
    function closeMenus() {
      document.querySelectorAll('.lc-menu').forEach((x) => x.remove());
      if (menuOff) document.removeEventListener('click', menuOff);
      menuOff = null;
      menuAnchor = null;
      clearInterval(hintTimer);
      setTimeout(release, 0);
    }
    function adminMenu(m, anchor) {
      popMenu(anchor, adminItems(m));
    }
    // Своё сообщение можно удалить всегда, изменить — первые 2 мин.
    function canDelete(m) {
      return !!(cfg.url.delete && !isReplay && m && !m.del && (!m.card || isSticker(m)) && !S.me.demo && !S.me.guest
        && (S.me.admin || m.uid === S.me.id));
    }
    function ownItems(m) {
      const out = [];
      if (canEdit(m)) out.push(['Изменить', () => startEdit(m)]);
      out.push(['Удалить', () => del(m), { danger: true }]);
      return out;
    }
    function adminItems(m) {
      const out = [];
      if (canEdit(m)) out.push(['Изменить', () => startEdit(m)]);
      if (!m.th) out.push([S.pinned && S.pinned.id === m.id ? 'Открепить' : 'Закрепить', () => pin(m)]);
      if (!m.team && cfg.url.status && m.uid < 1000000000) out.push([m.st ? '🏷 Статус: ' + m.st.t : '🏷 Дать статус', () => statusMenu(m)]);
      if (!m.team) {
        out.push(['Замьютить на 10 мин', () => mute(m, '10m')]);
        out.push(['Замьютить до конца эфира', () => mute(m, 'lesson')]);
        out.push(['Замьютить навсегда', () => mute(m, 'forever')]);
        out.push(['Снять мьют', () => unmute(m)]);
      }
      out.push(['Удалить сообщение', () => del(m), { danger: true }]);
      return out;
    }
    // Статус ученика: текст (до 24), цвет, на урок или навсегда; поменять, убрать.
    const ST_PRESETS = ['Отличник', 'Староста', 'Легенда чата', '100-балльник', 'Новичок', 'Знаток'];
    const ST_COLORS = ['blue', 'green', 'amber', 'pink', 'violet'];
    function statusMenu(m) {
      closeMenus();
      closeSheet();
      const cur = m.st || {};
      let color = cur.c || 'blue';
      let forever = !!cur.f;
      const back = el('div', 'lc-modal');
      const box = el('div', 'lc-modal-box lc-st-box');
      const head = el('div', 'lc-modal-head');
      head.append(el('b', '', 'Статус · ' + m.n), btn('lc-x', '✕', () => back.remove()));
      const input = document.createElement('input');
      input.className = 'lc-st-input';
      input.maxLength = 24;
      input.placeholder = 'Например: Отличник';
      input.value = cur.t || '';
      const prev = el('span', 'lc-badge lc-status');
      const draw = () => {
        prev.className = 'lc-badge lc-status is-' + color;
        prev.textContent = input.value.trim() || 'Статус';
        colors.querySelectorAll('button').forEach((b) => b.classList.toggle('is-on', b.dataset.c === color));
        scope.querySelectorAll('button').forEach((b) => b.classList.toggle('is-on', (b.dataset.f === '1') === forever));
      };
      const presets = el('div', 'lc-st-presets');
      ST_PRESETS.forEach((t) => presets.append(btn('lc-st-preset', t, () => { input.value = t; draw(); })));
      const colors = el('div', 'lc-st-colors');
      ST_COLORS.forEach((c) => { const b = btn('lc-st-color is-' + c, '', () => { color = c; draw(); }); b.dataset.c = c; colors.append(b); });
      const scope = el('div', 'lc-st-scope');
      [['0', 'На этот урок'], ['1', 'Навсегда']].forEach(([f, l]) => { const b = btn('lc-st-opt', l, () => { forever = f === '1'; draw(); }); b.dataset.f = f; scope.append(b); });
      input.addEventListener('input', draw);
      const save = btn('lc-btn', 'Сохранить', async () => {
        if (!input.value.trim()) { input.focus(); return; }
        const res = await api('POST', url('status', m.uid), { text: input.value.trim(), color, forever }).catch(() => ({ ok: false, json: {} }));
        if (!res.ok) { toast(res.json.message || 'Не получилось'); return; }
        back.remove();
        poll(true);
      });
      const foot = el('div', 'lc-modal-foot');
      if (m.st) {
        foot.append(btn('lc-ghost lc-st-del', 'Убрать статус', async () => {
          const res = await api('DELETE', url('status', m.uid)).catch(() => ({ ok: false, json: {} }));
          if (!res.ok) { toast('Не получилось'); return; }
          back.remove();
          poll(true);
        }));
      }
      foot.append(btn('lc-ghost', 'Отмена', () => back.remove()), save);
      const preview = el('div', 'lc-st-preview');
      preview.append(el('b', '', m.n), prev);
      box.append(head, preview, input, presets, colors, scope, foot);
      back.append(box);
      back.addEventListener('click', (e) => { if (e.target === back) back.remove(); });
      popRoot().append(back);
      draw();
      input.focus();
    }

    async function pin(m) {
      const res = S.pinned && S.pinned.id === m.id ? await api('DELETE', url('unpin')) : await api('POST', url('pin', m.id));
      if (!res.ok) toast('Не получилось');
      poll(true);
    }
    async function mute(m, duration) {
      const res = await api('POST', url('mute', m.uid), { duration });
      toast(res.ok ? m.n + ' не может писать' : (res.json.message || 'Не получилось'));
      poll(true);
    }
    async function unmute(m) {
      const res = await api('DELETE', url('unmute', m.uid));
      toast(res.ok ? 'Мьют снят' : 'Не получилось');
      poll(true);
    }
    async function del(m) {
      if (!confirm('Удалить сообщение «' + m.text.slice(0, 60) + '»?')) return;
      const res = await api('DELETE', url('delete', m.id));
      if (!res.ok) { toast(res.json.message || 'Не получилось'); return; }
      if (S.editing && S.editing.id === m.id) cancelEdit();
      put({ id: m.id, th: m.th || null, del: true }); // сразу, не дожидаясь опроса
      poll(true);
    }

    // Скрепка: вопрос преподавателю, эмоция, стикеры.
    function clipMenu(anchor) {
      const inThread = !!S.target;
      popMenu(anchor, [
        ['❓ Вопрос преподавателю', () => setQuestion(true), { disabled: inThread, hint: inThread ? 'не в ответе' : '' }],
        emotionItem(),
        clips.clipItem(),
        stickerItem(),
      ], true);
    }
    function stickerItem() {
      const label = '🎨 Стикеры';
      const off = (hint) => [label, () => {}, { disabled: true, hint }];
      if (!stickers.size) return off('скоро');
      if (S.quietForced && !S.target) return off('сейчас тишина');
      return [label, () => setTimeout(() => stickerPicker(clip), 0)];
    }
    function stickerPicker(anchor) {
      const pop = el('div', 'lc-stk-grid');
      pop.append(el('div', 'lc-pop-title', 'Стикеры'));
      const grid = el('div', 'lc-stk-cells');
      stickers.forEach((s) => {
        const b = btn('lc-stk-cell', '', () => { closeMenus(); sendSticker(s); });
        b.title = s.label;
        b.append(stickerImg(s, ''));
        grid.append(b);
      });
      pop.append(grid);
      showPop(anchor, pop);
      // Поле теряет фокус (на телефоне ещё и уезжает клавиатура) — строка ввода
      // сдвигается, панель встаёт над ней заново.
      const place = () => {
        if (!pop.isConnected) return;
        const r = rectOf(anchor);
        fitPop(pop, r.top - pop.offsetHeight - 8, r.left);
      };
      place();
      [60, 300, 600].forEach((ms) => setTimeout(place, ms));
    }
    // Уходит сразу, набранный текст остаётся в поле.
    async function sendSticker(s) {
      if (sending || !canWriteNow()) return;
      if (Date.now() < S.slowUntil) { toast('Не так быстро'); return; }
      const target = S.target;
      let pend = null;
      if (!target) {
        pend = pendingNode('');
        pend.querySelector('.lc-text').replaceWith(stickerImg(s, 'lc-sticker'));
        feed.append(pend);
        updateEmpty();
        scrollBottom(false);
      }
      const ok = await deliver({ sticker: s.code, thread: target ? target.root.id : null, reply_to: target && target.quote ? target.quote.id : null }, pend);
      if (ok && target) clearTarget();
    }
    function setQuestion(on) {
      // во время «Тишины» вопрос не выключается (после отправки — тоже)
      if (!on && S.quietForced && !S.target) on = true;
      S.question = on && !S.target;
      qTag.hidden = !S.question;
      clip.classList.toggle('is-on', S.question);
      input.placeholder = S.question ? 'Ваш вопрос преподавателю…' : 'Сообщение';
      if (on) input.focus();
    }

    // Телефон: долгое нажатие → меню с реакциями (как в Telegram).
    function longPress(n, fn) {
      let t = null, x = 0, y = 0;
      n.addEventListener('touchstart', (e) => {
        if (e.target.closest('.lc-chip,.lc-quote,.lc-name,.lc-thline,.lc-tr,.lc-thread,.lc-rav')) return;
        x = e.touches[0].clientX; y = e.touches[0].clientY;
        t = setTimeout(() => { t = null; if (navigator.vibrate) navigator.vibrate(15); fn(); }, 400);
      }, { passive: true });
      n.addEventListener('touchmove', (e) => {
        if (t && (Math.abs(e.touches[0].clientX - x) > 8 || Math.abs(e.touches[0].clientY - y) > 8)) { clearTimeout(t); t = null; }
      }, { passive: true });
      n.addEventListener('touchend', () => { if (t) { clearTimeout(t); t = null; } });
      n.addEventListener('contextmenu', (e) => e.preventDefault());
    }

    function swipeReply(n, fn) {
      let x0 = null, y0 = 0, dx = 0;
      n.addEventListener('touchstart', (e) => { x0 = ptX(e.touches[0]); y0 = ptY(e.touches[0]); dx = 0; }, { passive: true });
      n.addEventListener('touchmove', (e) => {
        if (x0 === null) return;
        const ddx = ptX(e.touches[0]) - x0, ddy = ptY(e.touches[0]) - y0;
        if (Math.abs(ddy) > Math.abs(ddx)) { x0 = null; n.style.transform = ''; return; }
        dx = Math.min(0, Math.max(-70, ddx));
        n.style.transform = 'translateX(' + dx + 'px)';
      }, { passive: true });
      n.addEventListener('touchend', () => {
        n.style.transform = '';
        if (dx <= -55) fn();
        x0 = null;
      });
    }

    let sheetEl = null;
    function sheet(n) {
      const m = n._m;
      closeSheet();
      sheetEl = el('div', 'lc-sheet');
      const back = el('div', 'lc-sheet-back');
      back.addEventListener('click', closeSheet);
      const wrap = el('div', 'lc-sheet-wrap');
      if (canReact()) wrap.append(picker(n, closeSheet, true));
      const clone = n.cloneNode(true);
      clone.classList.add('is-lifted');
      clone.querySelectorAll('.lc-actions, .lc-thline').forEach((x) => x.remove());
      wrap.append(clone);
      const menu = el('div', 'lc-sheet-menu');
      const item = (label, fn, opts) => menu.append(btn('lc-menu-item' + (opts && opts.danger ? ' is-danger' : ''), label, () => { closeSheet(); fn(); }));
      if (canWriteNow()) item('Ответить', () => replyTo(m));
      if (canEdit(m) && !S.me.admin) item('Изменить', () => startEdit(m));
      if (!m.th && m.tc && m.tc.c) item(S.open.has(m.id) ? 'Свернуть ответы' : 'Показать ответы', () => toggleThread(m.id));
      if (!isSticker(m)) item('Копировать', () => { navigator.clipboard && navigator.clipboard.writeText(m.text); toast('Скопировано'); });
      if (S.me.team && m.q) item(m.ans ? 'Снять «есть ответ»' : '✓ Есть ответ', () => answer(m));
      if (canReward(m)) item(m.fd ? 'Забрать корм' : '🐟 Корм за ответ (+1)', () => toggleReward(m));
      if (S.me.admin) adminItems(m).forEach(([l, f, o]) => item(l, f, o));
      else if (canDelete(m)) item('Удалить', () => del(m), { danger: true });
      wrap.append(menu);
      sheetEl.append(back, wrap);
      popRoot().append(sheetEl);
      requestAnimationFrame(() => sheetEl && sheetEl.classList.add('is-on'));
    }
    function closeSheet() {
      if (sheetEl) { sheetEl.remove(); sheetEl = null; }
      setTimeout(release, 0);
    }

    function flash(id, block) {
      const node = Array.from(nodesOf(id)).find((x) => x.offsetParent);
      if (!node) { toast('Сообщение выше — прокрутите чат'); return; }
      node.scrollIntoView({ block: block || 'center', behavior: 'smooth' });
      node.classList.remove('is-flash');
      void node.offsetWidth;
      node.classList.add('is-flash');
    }

    // ── Ветки: раскрываются под сообщением ─────────────────────────
    function toggleThread(id) {
      if (S.open.has(id)) collapse(id); else expand(id, false);
    }
    async function expand(id, scroll) {
      S.unseenReplies = S.unseenReplies.filter((x) => x !== id);
      if (S.unseenMentions.some((x) => x.th === id)) {
        S.unseenMentions = S.unseenMentions.filter((x) => x.th !== id);
        updateJumpMention();
      }
      updateJumpReply();
      const was = S.open.has(id);
      S.open.add(id);
      refreshRoot(id);
      if (!S.threads.has(id)) {
        S.threads.set(id, new Map());
        if (isReplay) {
          replayMsgs.filter((m) => m.th === id).forEach((m) => S.threads.get(id).set(m.id, m));
        } else {
          try {
            const data = await getJson(cfg.url.thread + '&root=' + id);
            (data.msgs || []).forEach((m) => S.threads.get(id).set(m.id, m));
          } catch (e) {
            S.threads.delete(id);
            toast('Не удалось загрузить ответы');
          }
        }
      }
      syncThread(id);
      if (scroll || !was) {
        const blk = feed.querySelector('.lc-thread[data-root="' + id + '"]');
        if (blk && scroll) blk.scrollIntoView({ block: 'nearest', behavior: 'smooth' });
      }
    }
    function collapse(id) {
      S.open.delete(id);
      if (S.target && S.target.root.id === id) clearTarget();
      refreshRoot(id);
      syncThread(id);
      regroup(feed);
    }
    // Исходное перерисовать (строка «N ответов» ↔ «Свернуть ответы»).
    function refreshRoot(id) {
      const m = S.msgs.get(id) || S.qOnly.get(id);
      if (m) refresh(m);
    }
    // Блок ответов под исходным сообщением — в ленте и во вкладке «Вопросы».
    function syncThread(id) {
      [feed, qList].forEach((list) => {
        const host = list.querySelector('.lc-msg[data-id="' + id + '"]');
        let blk = list.querySelector('.lc-thread[data-root="' + id + '"]');
        if (!host || !S.open.has(id)) { if (blk) blk.remove(); return; }
        if (!blk) {
          blk = el('div', 'lc-thread');
          blk.dataset.root = id;
          blk.dataset.id = id + '.5';
          blk.classList.add('is-new');
          blk.addEventListener('animationend', () => blk.classList.remove('is-new'), { once: true });
        }
        if (host.nextElementSibling !== blk) host.after(blk);
        const items = Array.from((S.threads.get(id) || new Map()).values()).sort((a, b) => a.id - b.id)
          .filter((m) => !isReplay || S.replayAll || m.t + S.replayShift <= S.videoTime);
        const keep = new Map(Array.from(blk.querySelectorAll(':scope > .lc-msg')).map((x) => [Number(x.dataset.id), x]));
        const nodes = items.map((m) => (keep.has(m.id) ? morph(keep.get(m.id), renderMsg(m, 'thread')) : renderMsg(m, 'thread')));
        const foot = el('div', 'lc-thread-foot');
        if (canWriteNow()) foot.append(btn('lc-link', 'Ответить', () => { const r = S.msgs.get(id) || S.qOnly.get(id); if (r) replyTo(r); }));
        foot.append(btn('lc-link lc-link--muted', 'Свернуть ответы', () => collapse(id)));
        if (!items.length) nodes.push(el('div', 'lc-thread-empty', S.threads.has(id) ? 'Ответов пока нет' : 'Загружаю…'));
        blk.replaceChildren(...nodes, foot);
        regroup(blk);
      });
    }

    // ── Корм за верный ответ ──────────────────────────────────────
    function canReward(m) {
      return !!(S.me.team && cfg.url.reward && !isReplay && m && !m.del && !m.team && !m.card && m.uid < 1000000000);
    }
    function setRewardMode(on) {
      S.rewardMode = on;
      root.classList.toggle('is-reward', on);
      if (rewardBtn) {
        rewardBtn.classList.toggle('is-on', on);
        rewardBtn.textContent = on ? '🐟 Награждаю · выкл' : '🐟 Наградить';
      }
      if (on) toast('Нажимайте на верные ответы — каждому +1 корм');
    }
    // В режиме награждения нажатие на сообщение ученика (не на кнопку, цитату,
    // реакцию) — дать или забрать корм.
    body.addEventListener('click', (e) => {
      if (!S.rewardMode) return;
      if (e.target.closest('button, a, .lc-quote, .lc-chips, .lc-actions, .lc-name, .lc-thread-foot')) return;
      const n = e.target.closest('.lc-msg');
      if (!n || !n._m) return;
      if (!canReward(n._m)) { toast(n._m.team ? 'Это сообщение команды' : 'Корм — только ученикам'); return; }
      toggleReward(n._m);
    });
    const rewarding = new Set();
    async function toggleReward(m) {
      if (!canReward(m) || rewarding.has(m.id)) return;
      rewarding.add(m.id);
      const give = !m.fd;
      // Сразу у себя; сервер подтвердит (или скажет, что корм уже дал коллега).
      refresh(Object.assign({}, m, { fd: give ? { c: 1, by: S.me.name, uid: S.me.id, av: S.me.av || null } : undefined }));
      if (navigator.vibrate && touch) navigator.vibrate(10);
      const res = await api(give ? 'POST' : 'DELETE', url('reward', m.id)).catch(() => ({ ok: false, json: {} }));
      rewarding.delete(m.id);
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
    }

    // Уведомление ученику: «+1 корма · за верный ответ». В чате, а не поверх
    // видео; несколько подряд — складываются; само уходит через 5 с.
    let giftEl = null;
    let giftTimer = null;
    // why — за что: «за ответ 💬» (по умолчанию) или «за 👀» (просмотр эфира);
    // подряд за одно и то же — складываются.
    // Где показать: чат открыт — в нём сверху; свёрнут — над свёрнутой
    // строкой; убран крестиком — на месте чата (поверх видео).
    function giftParent() {
      const box = root.closest('.lc-layout');
      if (box && box.classList.contains('lc-chat-off')) return box;
      const hostEl = root.closest('.lc-host');
      if (hostEl && root.classList.contains('is-folded')) {
        if (overlayMode()) { if (floats.parentNode !== hostEl) hostEl.append(floats); return floats; }
        return hostEl;
      }
      return bodyWrap;
    }
    function giftPlace() {
      const p = giftParent();
      if (giftEl.parentNode !== p) p.append(giftEl);
      giftEl.classList.toggle('is-docked', p !== bodyWrap);
    }
    function gift(fd, why) {
      why = why || 'за ответ 💬';
      if (navigator.vibrate && touch) navigator.vibrate([20, 40, 20]);
      if (root.classList.contains('is-folded')) {
        tickerText.textContent = '🐟 +' + fd.c + ' корма ' + why;
      }
      if (giftEl && giftEl.isConnected && giftEl._why !== why) hideGift();
      if (giftEl && giftEl.isConnected) {
        giftPlace();
        giftEl._n += fd.c;
        giftEl.querySelector('.lc-gift-title b').textContent = '+' + giftEl._n;
        giftEl.classList.remove('is-bump');
        void giftEl.offsetWidth;
        giftEl.classList.add('is-bump');
      } else {
        giftEl = el('div', 'lc-gift');
        giftEl._n = fd.c;
        giftEl._why = why;
        giftEl.setAttribute('role', 'status');
        const ic = el('div', 'lc-gift-icon');
        const img = el('img');
        img.src = (cfg.corm && (cfg.corm.mine || cfg.corm.chip)) || '';
        img.alt = '';
        ic.append(img);
        const txt = el('div', 'lc-gift-text');
        const title = el('div', 'lc-gift-title');
        title.append(el('b', '', '+' + fd.c), document.createTextNode(' корма ' + why));
        txt.append(title, el('div', 'lc-gift-sub', fd.by));
        giftEl.append(ic, txt);
        giftEl.addEventListener('click', hideGift);
        giftPlace();
        requestAnimationFrame(() => giftEl && giftEl.classList.add('is-in'));
      }
      clearTimeout(giftTimer);
      giftTimer = setTimeout(hideGift, 5000);
    }
    // Корм за просмотр эфира: начисляет сервер на отметке просмотра,
    // уведомление вызывает watch-tracker (страница урока) — здесь, в чате.
    if (cfg.mode === 'live' && !S.me.team) {
      window.lcCormGift = (n, minutes) => gift({ c: n, by: '+1 за каждые ' + (minutes || 10) + ' минут на эфире' }, 'за 👀');
      // для песочницы: показать, как выглядит корм за верный ответ
      window.lcAnswerGift = (n, by) => gift({ c: n, by });
    }
    function hideGift() {
      clearTimeout(giftTimer);
      const g = giftEl;
      giftEl = null;
      if (!g) return;
      g.classList.remove('is-in');
      setTimeout(() => g.remove(), 400);
    }

    // Крупинки корма разлетаются от плашки.
    function cormBurst(anchor) {
      const r = rectOf(anchor);
      const fx = el('div', 'lc-crumbs');
      fx.style.left = r.left + 12 + 'px';
      fx.style.top = r.top + r.height / 2 + 'px';
      for (let i = 0; i < 7; i++) {
        const c = el('i');
        c.style.setProperty('--dx', Math.round(rnd(-34, 34)) + 'px');
        c.style.setProperty('--dy', Math.round(rnd(-38, -14)) + 'px');
        c.style.animationDelay = i * 25 + 'ms';
        fx.append(c);
      }
      popRoot().append(fx);
      setTimeout(() => fx.remove(), 1100);
    }
    function rnd(a, b) { return a + Math.random() * (b - a); }

    // ── Итоги урока: карточка в ленте ─────────────────────────────
    function dayTime(ts) {
      const d = new Date(ts * 1000);
      return d.toLocaleDateString('ru-RU', { weekday: 'short', day: 'numeric', month: 'long' }) + ', ' + hhmm(ts);
    }
    function summaryCard(card, preview) {
      const B = card.blocks || {};
      const c = el('div', 'lc-sum');
      c.append(el('div', 'lc-sum-title', '📊 Итоги урока'));
      if (card.note) c.append(el('div', 'lc-sum-note', card.note));
      const sec = (icon, title, ...rows) => {
        const x = el('div', 'lc-sum-sec');
        const h = el('div', 'lc-sum-h');
        h.append(el('span', 'lc-sum-ico', icon), el('span', '', title));
        x.append(h, ...rows.filter(Boolean));
        c.append(x);
      };
      const line = (text) => el('div', 'lc-sum-row', text);
      const e = B.emotion;
      if (e) {
        const r = el('div', 'lc-sum-row lc-sum-emo');
        const info = emotionOf(e.code);
        const img = emojiImg(info.img ? info : e, 'lc-sum-emo-img');
        r.append(img, el('b', '', info.label || e.label), el('span', '', '× ' + e.c));
        sec('🎭', 'Эмоция урока', r);
      }
      const h = B.heroes;
      if (h) {
        const rows = [];
        const medals = ['🥇', '🥈', '🥉'];
        // Герои — через @: у них загорается «@ Вас упомянули» (см. mentionsMe).
        const at = (n) => el('span', 'lc-at' + (isMe(n) ? ' is-me' : ''), '@' + n);
        const hero = (pre, n, post) => { const r = el('div', 'lc-sum-row'); r.append(document.createTextNode(pre), at(n), document.createTextNode(post || '')); return r; };
        if (h.top && h.top.length) {
          const podium = el('div', 'lc-sum-podium');
          h.top.forEach((t, i) => { const x = el('div', 'lc-sum-place'); x.append(el('span', 'lc-sum-medal', medals[i]), at(t.n), el('span', '', '+' + t.c)); podium.append(x); });
          rows.push(podium);
        }
        // Каждая номинация — настоящему лидеру; несколько у одного человека —
        // одной строкой: «🧐 Самый любопытный · 🗣 Общительный — @Боря (10 вопросов, 17 сообщений)».
        const noms = [
          [h.first, '⚡ Первый верный ответ', () => ''],
          [h.bird, '🌅 Ранняя пташка', (x) => 'в ' + hhmm(x.ts) + ', до начала урока'],
          [h.curious, '🧐 Самый любопытный', (x) => x.c + ' ' + plural(x.c, 'вопрос', 'вопроса', 'вопросов')],
          [h.chatty, '🗣 Общительный', (x) => x.c + ' ' + plural(x.c, 'сообщение', 'сообщения', 'сообщений')],
          [h.soul, '💛 Душа чата', (x) => x.c + ' ' + plural(x.c, 'реакция', 'реакции', 'реакций')],
        ];
        const byWho = new Map();
        noms.forEach(([x, title, det]) => {
          if (!x) return;
          const key = x.uid != null ? 'u' + x.uid : 'n' + x.n; // в старых карточках uid нет
          if (!byWho.has(key)) byWho.set(key, { n: x.n, titles: [], dets: [] });
          const g = byWho.get(key);
          g.titles.push(title);
          const d = det(x);
          if (d) g.dets.push(d);
        });
        byWho.forEach((g) => rows.push(hero(g.titles.join(' · ') + ' — ', g.n, g.dets.length ? ' (' + g.dets.join(', ') + ')' : '')));
        if (h.msg) {
          // Цитата: клик — к самому сообщению в ленте.
          const q = el(preview ? 'div' : 'button', 'lc-sum-quote');
          if (!preview) { q.type = 'button'; q.addEventListener('click', () => { setView('chat'); flash(h.msg.id); }); }
          const head = el('div', 'lc-sum-quote-h');
          head.append(document.createTextNode('💬 Сообщение урока — '), at(h.msg.n), el('span', 'lc-sum-quote-c', ' · ' + h.msg.c + ' ' + plural(h.msg.c, 'реакция', 'реакции', 'реакций')));
          q.append(head, el('div', 'lc-sum-quote-t', '«' + h.msg.text + '»'));
          rows.push(q);
        }
        sec('🏆', 'Герои урока', ...rows);
      }
      const nx = B.next;
      if (nx) {
        const rows = [];
        if (nx.hw) {
          const r = el('div', 'lc-sum-row');
          r.append(document.createTextNode('📚 Домашка «' + nx.hw.title + '»' + (nx.hw.due ? ' — до ' + dayTime(nx.hw.due) : '')));
          if (nx.hw.url && !S.me.team && !preview) {
            const a = el('a', 'lc-sum-link', 'Открыть');
            a.href = nx.hw.url;
            a.target = '_blank';
            r.append(document.createTextNode(' '), a);
          }
          rows.push(r);
        }
        if (nx.lesson) rows.push(line('📅 Следующий урок — ' + dayTime(nx.lesson.ts)));
        sec('➡️', 'Что дальше', ...rows);
      }
      // Личная строка: без числа сообщений (подталкивало спамить); пустая — не показываем.
      const me = card.mine;
      const meParts = [];
      if (me) {
        if (me.answers) meParts.push(me.answers + ' ' + plural(me.answers, 'верный ответ', 'верных ответа', 'верных ответов'));
        // Корм: за ответы + за просмотр эфира (watch — со старых карточек может не быть).
        const corm = (me.corm || 0) + (me.watch || 0);
        if (corm) {
          const how = [];
          if (me.corm && me.watch) how.push(me.corm + ' за ответы', me.watch + ' за эфир');
          meParts.push('🐟 +' + corm + ' корма' + (how.length ? ' (' + how.join(', ') + ')' : (me.watch ? ' за эфир' : '')));
        }
        if (me.votes) meParts.push('пон ' + me.yes + ' из ' + me.votes);
        if (me.qa) meParts.push({ qa: me.qa });
        if (me.streak >= 2) meParts.push('🔥 ' + me.streak + '-й эфир подряд');
      }
      if (meParts.length || preview === 'me') {
        const x = el('div', 'lc-sum-me');
        x.append(el('b', '', 'Вы: '));
        if (!meParts.length) x.append(document.createTextNode('у каждого ученика — своя строка: верные ответы, корм, «пон», ответы на вопросы, серия эфиров'));
        meParts.forEach((p, i) => {
          if (i) x.append(document.createTextNode(' · '));
          if (typeof p === 'string') { x.append(document.createTextNode(p)); return; }
          x.append(document.createTextNode('на ' + p.qa + ' ' + plural(p.qa, 'ваш вопрос', 'ваших вопроса', 'ваших вопросов') + ' ответили '));
          x.append(btn('lc-sum-link', 'Мои вопросы', () => setView('questions')));
        });
        c.append(x);
      }
      return c;
    }

    // ── Итоги урока: окно отправки (админ) ───────────────────────
    const SUM_BLOCKS = [['emotion', 'Эмоция урока'], ['heroes', 'Герои урока'], ['next', 'Что дальше'], ['me', 'Личная строка каждому ученику']];
    async function openSummary() {
      closeMenus();
      let data;
      try {
        const res = await fetch(cfg.url.summary, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
        if (!res.ok) throw new Error(res.status);
        data = (await res.json()).blocks || {};
      } catch (e) { toast('Не удалось собрать итоги'); return; }
      const on = new Set(SUM_BLOCKS.map(([k]) => k).filter((k) => k === 'me' || data[k]));
      const back = el('div', 'lc-modal');
      const box = el('div', 'lc-modal-box');
      const head = el('div', 'lc-modal-head');
      head.append(el('b', '', 'Итоги урока в чат'), btn('lc-x', '✕', () => back.remove()));
      const toggles = el('div', 'lc-sum-toggles');
      const note = document.createElement('textarea');
      note.className = 'lc-input lc-sum-noteinput';
      note.placeholder = 'Пара слов от вас (необязательно)';
      note.maxLength = 500;
      const prev = el('div', 'lc-sum-preview');
      const draw = () => {
        const blocks = {};
        on.forEach((k) => { if (k !== 'me' && data[k]) blocks[k] = data[k]; });
        prev.replaceChildren(summaryCard({ blocks, note: note.value.trim() }, on.has('me') ? 'me' : true));
      };
      SUM_BLOCKS.forEach(([k, label]) => {
        const l = el('label', 'lc-sum-toggle' + (k !== 'me' && !data[k] ? ' is-empty' : ''));
        const cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = on.has(k);
        cb.disabled = k !== 'me' && !data[k];
        cb.addEventListener('change', () => { if (cb.checked) on.add(k); else on.delete(k); draw(); });
        l.append(cb, el('span', '', label + (k !== 'me' && !data[k] ? ' — пока нечего' : '')));
        toggles.append(l);
      });
      note.addEventListener('input', draw);
      const sendBtn = btn('lc-btn', 'Отправить в чат', async () => {
        sendBtn.disabled = true;
        const res = await api('POST', cfg.url.summary, { blocks: Array.from(on), note: note.value.trim() || null }).catch(() => ({ ok: false, json: {} }));
        sendBtn.disabled = false;
        if (!res.ok) { toast(res.json.message || 'Не получилось отправить'); return; }
        back.remove();
        toast('Итоги отправлены в чат');
        if (S.view !== 'chat') setView('chat');
        poll(true);
      });
      const foot = el('div', 'lc-modal-foot');
      foot.append(btn('lc-ghost', 'Отмена', () => back.remove()), sendBtn);
      box.append(head, el('div', 'lc-modal-label', 'Что показать'), toggles, note, el('div', 'lc-modal-label', 'Так увидят ученики'), prev, foot);
      back.append(box);
      back.addEventListener('click', (e) => { if (e.target === back) back.remove(); });
      popRoot().append(back);
      draw();
    }

    // ── Ответ: в ветку, по желанию с цитатой ───────────────────────
    function setTarget(rootMsg, quote) {
      if (!S.entered) return;
      if (S.editing) cancelEdit();
      // Был внизу — запоминаем до того, как строка ответа сделает ленту ниже:
      // после отправки или отмены лента опустится к новым сообщениям.
      const stick = following();
      S.target = { root: rootMsg, quote };
      setQuestion(false);
      renderReplyBar();
      if (stick) hold();
      input.focus();
    }
    // Строка «Ответ Кате: …» над полем. Нажатие — к исходному сообщению
    // (ученик мог уйти вниз). gone — исходное удалили, пока он писал.
    function renderReplyBar(gone) {
      replyBar.innerHTML = '';
      replyBar.classList.toggle('is-gone', !!gone);
      const t = el('div', 'lc-replybar-text');
      if (gone) {
        t.append(el('b', '', 'Сообщение удалено'), el('span', '', gone));
      } else {
        const who = S.target.quote || S.target.root;
        t.append(el('b', '', '↩ ' + who.n), el('span', '', who.text.slice(0, 90)));
        t.classList.add('is-link');
        t.title = 'Показать сообщение';
        t.addEventListener('click', () => {
          if (!S.target) return;
          const id = (S.target.quote || S.target.root).id;
          if (S.target.quote && !S.open.has(S.target.root.id)) expand(S.target.root.id, false).then(() => flash(id));
          else flash(id);
        });
      }
      replyBar.append(t, btn('lc-x', '✕', clearTarget));
      replyBar.hidden = false;
    }
    function clearTarget() {
      S.target = null;
      replyBar.hidden = true;
      replyBar.classList.remove('is-gone');
      if (S.quietForced) setQuestion(true); // тишина: из ветки — обратно в режим вопроса
      setTimeout(release, 0);
    }

    // ── Правка своего сообщения (первые 2 мин) ─────────────────────
    // ↑ в пустом поле, ✎ у сообщения или «Изменить» в меню на телефоне.
    // Текст сообщения встаёт в поле, черновик откладывается и потом возвращается.
    function canEdit(m) {
      return !!(cfg.url.edit && m && m.uid === S.me.id && !m.del && !m.card && canWriteNow()
        && Date.now() / 1000 - m.ts < (cfg.editSec || 120) - 3);
    }
    let editDraft = '';
    function startEdit(m) {
      if (!canEdit(m)) return false;
      if (S.target) clearTarget();
      setQuestion(false);
      if (!S.editing) editDraft = input.value;
      S.editing = m;
      replyBar.innerHTML = '';
      replyBar.classList.remove('is-gone');
      const t = el('div', 'lc-replybar-text is-link');
      t.append(el('b', '', '✎ Изменение'), el('span', '', m.text.slice(0, 90)));
      t.title = 'Показать сообщение';
      t.addEventListener('click', () => flash(m.id));
      replyBar.append(t, btn('lc-x', '✕', () => cancelEdit()));
      replyBar.hidden = false;
      input.value = m.text;
      autosize();
      input.focus();
      input.setSelectionRange(input.value.length, input.value.length);
      return true;
    }
    function cancelEdit() {
      if (!S.editing) return;
      S.editing = null;
      replyBar.hidden = true;
      input.value = editDraft;
      editDraft = '';
      autosize();
    }
    async function submitEdit() {
      const m = S.editing;
      const text = input.value.trim();
      if (!text || sending) return;
      if (text === m.text) { cancelEdit(); return; }
      sending = true;
      send.disabled = true;
      let res;
      try { res = await api('PATCH', url('edit', m.id), { text }); } catch (e) { res = { ok: false, status: 0, json: {} }; }
      sending = false;
      send.disabled = !!S.slowUntil;
      if (!res.ok) {
        toast(res.status === 0 ? 'Нет связи — не изменилось' : (res.json.message || 'Не получилось изменить'));
        if (res.json.error === 'late' || res.json.error === 'forbidden') cancelEdit();
        return;
      }
      const cur = findMsg(m.id);
      if (cur) refresh(Object.assign({}, cur, { text, ed: true }));
      cancelEdit();
      if (touch) input.blur();
      poll(true);
    }
    // Последнее своё сообщение, которое ещё можно поправить.
    function lastEditable() {
      let best = null;
      const look = (m) => { if (canEdit(m) && (!best || m.id > best.id)) best = m; };
      S.msgs.forEach(look);
      S.threads.forEach((t) => t.forEach(look));
      return best;
    }

    // ── Отправка ───────────────────────────────────────────────────
    function canWriteNow() {
      return !isReplay && S.entered && S.me.write;
    }

    let sending = false;
    async function submit() {
      if (S.editing) return submitEdit();
      const text = input.value.trim();
      if (!text || sending || !canWriteNow()) return;
      if (Date.now() < S.slowUntil) return;
      const target = S.target;
      const payload = {
        text,
        thread: target ? target.root.id : null,
        reply_to: target && target.quote ? target.quote.id : null,
        question: S.question,
      };
      // Обычное сообщение — сразу в ленте («отправляю…»), поле пустеет.
      // Ответ в ветку ждёт сервера: ветка рисуется из его данных.
      let pend = null;
      if (!target) {
        pend = pendingNode(text);
        feed.append(pend);
        updateEmpty();
        scrollBottom(false);
        input.value = '';
        autosize();
      }
      const ok = await deliver(payload, pend);
      if (ok) {
        if (target) { input.value = ''; autosize(); }
        saveDraft();
        // телефон: после отправки клавиатура убирается, повёрнутый вид возвращается
        if (touch) input.blur();
        clearTarget();
        if (payload.question) setQuestion(false);
      }
    }

    // true — ушло. Сбой связи: сообщение остаётся в ленте «Не отправлено».
    // Отказ сервера (медленный режим, мьют, чат закрыт) — текст возвращается в поле.
    async function deliver(payload, pend) {
      sending = true;
      send.disabled = true;
      let res;
      try {
        res = await api('POST', url('send'), payload);
      } catch (e) {
        res = { ok: false, status: 0, json: {} };
      }
      sending = false;
      send.disabled = !!S.slowUntil;
      if (res.ok) {
        if (pend) pend.remove();
        put(res.json.msg);
        if (!payload.thread) scrollBottom(true);
        if (res.json.slow && res.json.slow.slow) startSlow(res.json.slow.wait);
        poll(true);
        return true;
      }
      const network = res.status === 0 || res.status >= 500;
      if (pend && network) { failPending(pend, payload); return false; }
      if (pend) {
        pend.remove();
        updateEmpty();
        if (payload.text && !input.value.trim()) { input.value = payload.text; autosize(); }
      }
      if (res.json.error === 'slow') {
        startSlow(res.json.wait);
      } else if (res.json.error === 'muted' || res.json.error === 'closed') {
        poll(true, true);
        toast(res.json.message);
      } else {
        toast(network ? 'Нет связи — сообщение не отправлено' : (res.json.message || 'Не отправилось, попробуйте ещё раз'));
      }
      return false;
    }

    function pendingNode(text) {
      const n = el('div', 'lc-msg is-mine is-pending');
      n.dataset.id = '9000000000000000'; // всегда последним в ленте
      n.dataset.uid = S.me.id;
      n.dataset.solo = '1';
      n.append(avatar(S.me.id, S.me.name, S.me.av || null));
      const main = el('div', 'lc-main');
      const top = el('div', 'lc-top');
      top.append(el('span', 'lc-name', S.me.name), el('span', 'lc-time lc-sending', 'отправляю…'));
      main.append(top, el('div', 'lc-text', text));
      n.append(main);
      return n;
    }
    function failPending(n, payload) {
      n.classList.remove('is-pending');
      n.classList.add('is-failed');
      n.querySelector('.lc-sending').textContent = 'не отправлено';
      const bar = el('div', 'lc-failbar');
      bar.append(
        btn('lc-link', 'Повторить', async () => {
          if (sending) return;
          bar.remove();
          n.classList.remove('is-failed');
          n.classList.add('is-pending');
          n.querySelector('.lc-sending').textContent = 'отправляю…';
          if (await deliver(payload, n) && payload.question) setQuestion(false);
        }),
        btn('lc-link lc-link--muted', 'Удалить', () => {
          n.remove();
          updateEmpty();
          if (payload.text && !input.value.trim()) { input.value = payload.text; autosize(); saveDraft(); }
        }),
      );
      const stick = following();
      n.querySelector('.lc-main').append(bar);
      if (stick) scrollBottom(false);
    }

    // Черновик — в браузере, на каждый урок свой: перезагрузил страницу,
    // повернул телефон, вышел и вернулся — недописанное на месте (сутки).
    const draftKey = 'lc-draft:' + (cfg.url.send || '');
    let draftTimer = null;
    function saveDraft() {
      if (S.editing) return; // в поле — текст правки, черновик ждёт отдельно
      try {
        if (input.value.trim()) localStorage.setItem(draftKey, JSON.stringify({ t: Date.now(), text: input.value }));
        else localStorage.removeItem(draftKey);
      } catch (e) { /* приватный режим */ }
    }
    function loadDraft() {
      try {
        const d = JSON.parse(localStorage.getItem(draftKey) || 'null');
        if (d && Date.now() - d.t < 864e5 && !input.value) { input.value = d.text; autosize(); }
      } catch (e) { /* нет — нет */ }
    }
    input.addEventListener('input', () => { clearTimeout(draftTimer); draftTimer = setTimeout(saveDraft, 300); });

    // Ответили мне, а вкладка не на экране — «(1) Ответ в чате» в её названии.
    const baseTitle = document.title;
    let titleCount = 0;
    function bumpTitle() {
      if (!document.hidden) return;
      titleCount++;
      document.title = '(' + titleCount + ') Ответ в чате · ' + baseTitle;
    }

    // «Новые сообщения»: ушёл со вкладки дольше чем на 20 с — вернулся, и в
    // ленте черта, с которой начинается непрочитанное.
    let hiddenAt = 0;
    let seenId = 0;
    let divFrom = 0;
    function lastFeedId() {
      const ids = Array.from(S.msgs.keys());
      return ids.length ? Math.max(...ids) : 0;
    }
    function placeDivider() {
      if (!divFrom || isReplay) return;
      const first = Array.from(feed.querySelectorAll(':scope > .lc-msg'))
        .find((x) => Number(x.dataset.id) > divFrom && Number(x.dataset.uid) !== S.me.id && !x.classList.contains('is-pending'));
      if (!first) return;
      divFrom = 0;
      feed.querySelectorAll('.lc-newline').forEach((x) => x.remove());
      const line = el('div', 'lc-newline', 'Новые сообщения');
      line.dataset.id = Number(first.dataset.id) - 0.5;
      first.before(line);
      regroup(feed);
      // Непрочитанного больше, чем видно, — к началу непрочитанного.
      if (line.offsetTop < body.scrollTop) body.scrollTop = line.offsetTop - 6;
    }
    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        hiddenAt = Date.now();
        seenId = lastFeedId();
        feed.querySelectorAll('.lc-newline').forEach((x) => x.remove());
        regroup(feed);
        return;
      }
      titleCount = 0;
      document.title = baseTitle;
      if (hiddenAt && Date.now() - hiddenAt > 20000 && seenId) { divFrom = seenId; placeDivider(); }
    });

    let slowTimer = null;
    function startSlow(wait) {
      S.slowUntil = Date.now() + wait * 1000;
      clearInterval(slowTimer);
      // Отсчёт — прямо на кнопке отправки, без отдельной строки.
      const tick = () => {
        const left = Math.ceil((S.slowUntil - Date.now()) / 1000);
        if (left <= 0) {
          clearInterval(slowTimer);
          S.slowUntil = 0;
          send.classList.remove('is-wait');
          send.title = '';
          renderComposer();
          return;
        }
        send.dataset.wait = left;
        send.classList.add('is-wait');
        send.title = 'Медленный режим: следующее сообщение через ' + left + ' с';
        send.disabled = true;
      };
      tick();
      slowTimer = setInterval(tick, 1000);
    }

    async function saveName(name) {
      const res = await api('POST', url('name'), { name });
      if (!res.ok) { toast(res.json.message || 'Не получилось сохранить имя'); return false; }
      if (res.json.name !== name.trim() && !S.me.emojiName) toast('Эмодзи в имени — с ' + cfg.emojiNameLevel + ' уровня акулы');
      S.me.name = res.json.name;
      renderNameBox();
      return true;
    }

    // Высота поля — по тексту; после отправки — снова одна строка.
    function autosize() {
      input.style.height = '';
      if (!input.value) { input.style.overflowY = 'hidden'; return; }
      const frame = input.offsetHeight - input.clientHeight;
      const h = Math.min(input.scrollHeight + frame, 120);
      if (h > input.offsetHeight) input.style.height = h + 'px';
      input.style.overflowY = input.scrollHeight + frame > 120 ? 'auto' : 'hidden';
    }
    input.addEventListener('input', autosize);

    // Подсказка имён после «@»: участники чата (преподаватель — выше, дальше —
    // кто писал недавно). ↑↓ — выбор, Enter/Tab — вставить, Esc — закрыть.
    const mention = (() => {
      let box = null, items = [], idx = 0, start = -1;
      function candidates(q) {
        const all = Array.from(chatPeople().values()).filter((p) => p.uid !== S.me.id);
        all.sort((a, b) => (b.team - a.team) || (b.last - a.last));
        const hit = (p) => {
          const n = p.n.toLowerCase();
          return !q || n.startsWith(q) || n.split(/\s+/).some((w) => w.startsWith(q));
        };
        return all.filter(hit).slice(0, 6);
      }
      function close() { if (box) { box.remove(); box = null; } items = []; idx = 0; }
      function render() {
        if (!box) { box = el('div', 'lc-mention'); composer.append(box); }
        box.replaceChildren(...items.map((p, i) => {
          const b = btn('lc-mention-item' + (i === idx ? ' is-on' : ''), '', () => pick(i));
          b.addEventListener('mousedown', (e) => e.preventDefault()); // фокус остаётся в поле
          b.append(avatar(p.uid, p.n, p.av, 'lc-av lc-av--xs'), el('span', 'lc-mention-name', p.n));
          if (p.team) b.append(el('span', 'lc-badge', 'Преподаватель'));
          return b;
        }));
      }
      function update() {
        const pos = input.selectionStart;
        const mt = input.value.slice(0, pos).match(/(^|\s)@([^\s@]{0,20})$/);
        if (!mt) return close();
        start = pos - mt[2].length - 1;
        items = candidates(mt[2].toLowerCase());
        if (!items.length) return close();
        idx = Math.min(idx, items.length - 1);
        render();
      }
      function pick(i) {
        const p = items[i];
        if (!p) return;
        const end = input.selectionStart;
        const ins = '@' + p.n + ' ';
        input.value = input.value.slice(0, start) + ins + input.value.slice(end);
        const caret = start + ins.length;
        input.setSelectionRange(caret, caret);
        close();
        autosize();
        saveDraft();
        input.focus();
      }
      function key(e) {
        if (!box) return false;
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
          idx = (idx + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length;
          render();
        } else if (e.key === 'Enter' || e.key === 'Tab') {
          pick(idx);
        } else if (e.key === 'Escape') {
          close();
        } else {
          return false;
        }
        e.preventDefault();
        e.stopPropagation();
        return true;
      }
      return { key, update, close };
    })();
    input.addEventListener('input', () => mention.update());
    input.addEventListener('click', () => mention.update());
    input.addEventListener('blur', () => setTimeout(() => mention.close(), 150));
    // Esc где угодно на странице закрывает меню, лист с действиями, реакции.
    document.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape') return;
      if (document.querySelector('.lc-menu') || sheetEl || floatPicker) { closeMenus(); closeSheet(); closeFloat(); }
    });

    input.addEventListener('keydown', (e) => {
      if (mention.key(e)) return;
      if (e.key === 'Enter' && !e.shiftKey && !touch) { e.preventDefault(); submit(); }
      if (e.key === 'Escape') {
        if (S.editing) cancelEdit(); else { clearTarget(); setQuestion(false); }
        e.stopPropagation();
      }
      if (e.key === 'ArrowUp' && !input.value && !S.editing && !e.shiftKey && !e.altKey) {
        const m = lastEditable();
        if (m && startEdit(m)) e.preventDefault();
      }
    });
    // Телефон, открыта клавиатура: видео и чат прикрепляются к видимой части
    // экрана (visualViewport) — видео всегда сверху, чат сжимается до места над
    // клавиатурой, поле ввода — прямо над ней. Иначе браузер сам прокручивает
    // страницу к полю, и видео уезжает за верх экрана.
    // Нижнее меню сайта (fixed) на это время прячем — иначе оно закрывает поле.
    const layout = root.closest('.lc-layout');
    const host = root.closest('.lc-host');
    let pinned = false;
    // Печатали из повёрнутого вида (поворот снят на время набора) — после
    // клавиатура закрылась — повернуть обратно, отправлено сообщение или нет.
    // Открыто меню скрепки, лист или окно — ждём, пока закроют (поворот их
    // закрыл бы), и пока поле снова не в фокусе.
    let rotBack = false;
    let rotBackTimer = 0;
    function tryRotBack() {
      clearTimeout(rotBackTimer);
      if (!rotBack || document.activeElement === input) return;
      if (sheetEl || document.querySelector('.lc-menu, .lc-modal')) {
        rotBackTimer = setTimeout(tryRotBack, 400);
        return;
      }
      rotBack = false;
      window.scrollTo(0, 0); // Safari оставляет страницу прокрученной после клавиатуры
      // Поворачиваем сразу, хотя клавиатура ещё уезжает: размер повёрнутой
      // страницы landFit возьмёт полный, запомненный до набора (rotFull).
      setRotated(true);
    }
    function layoutPin() {
      if (!pinned) return;
      const vv = window.visualViewport;
      const stick = following();
      layout.style.top = vv.offsetTop + 'px';
      layout.style.height = vv.height + 'px';
      const video = layout.firstElementChild.getBoundingClientRect().height;
      host.style.minHeight = '0';
      host.style.height = Math.max(140, Math.floor(vv.height - video - 20)) + 'px';
      if (stick && !S.target) scrollBottom(false);
      fixCaret();
    }
    // Safari на iPhone не двигает курсор вслед за полем, когда fixed-блок с полем
    // в фокусе сдвигается (top/height выше): курсор оставался на строку ниже/выше
    // текста. Повторная установка того же выделения заставляет перерисовать его.
    let caretFrame = 0;
    function fixCaret() {
      if (document.activeElement !== input) return;
      cancelAnimationFrame(caretFrame);
      caretFrame = requestAnimationFrame(() => {
        if (document.activeElement !== input) return;
        const { selectionStart: s, selectionEnd: e, selectionDirection: d } = input;
        input.setSelectionRange(s, e, d || 'none');
      });
    }
    function pinLayout() {
      if (!touch || !phone || !layout || !host || !window.visualViewport || pinned || landscape.matches) return;
      pinned = true;
      layout.classList.add('is-pinned');
      layoutPin();
      setTimeout(layoutPin, 350); // клавиатура выезжает не сразу
    }
    function unpinLayout() {
      if (!pinned) return;
      pinned = false;
      layout.classList.remove('is-pinned');
      layout.style.top = layout.style.height = host.style.height = host.style.minHeight = '';
      layout.scrollIntoView({ block: 'start' });
    }
    input.addEventListener('focus', () => {
      if (!touch) return;
      if (rotated) { setRotated(false); rotBack = true; } // клавиатура вертикальная — печатать в обычном виде
      document.body.classList.add('lc-typing');
      pinLayout();
    });
    input.addEventListener('blur', () => {
      // Нажатие на скрепку или меню тоже снимает фокус — ждём, вернётся ли он.
      setTimeout(() => {
        if (document.activeElement === input) return;
        document.body.classList.remove('lc-typing');
        unpinLayout();
        tryRotBack();
      }, 200);
    });
    if (window.visualViewport && touch) {
      window.visualViewport.addEventListener('resize', layoutPin);
      window.visualViewport.addEventListener('scroll', layoutPin);
    }


    function renderNameBox() {
      nameBox.innerHTML = '';
      nameBox.hidden = S.me.team || isReplay || !S.entered || S.me.demo;
      if (nameBox.hidden) return;
      const edit = btn('lc-pencil', '', editName);
      edit.innerHTML = PENCIL;
      edit.title = 'Изменить имя';
      edit.setAttribute('aria-label', 'Изменить имя');
      const name = btn('lc-namebox-name', S.me.name, editName);
      name.title = 'Изменить имя';
      nameBox.append(name, edit);
    }

    function editName() {
      const i = document.createElement('input');
      i.className = 'lc-gate-input lc-name-input';
      i.maxLength = cfg.nameMax;
      i.value = S.me.name;
      const ok = btn('lc-btn lc-btn--sm', 'ОК', async () => {
        const v = i.value.trim();
        if (v && v !== S.me.name) await saveName(v); else renderNameBox();
      });
      i.addEventListener('keydown', (e) => { if (e.key === 'Enter') ok.click(); if (e.key === 'Escape') renderNameBox(); });
      nameBox.innerHTML = '';
      nameBox.append(i, ok);
      i.focus();
      i.select();
    }

    function renderComposer() {
      if (isReplay) return;
      // Имя правят в настройках — не стирать открытое поле ввода.
      if (!nameBox.querySelector('.lc-name-input')) renderNameBox();
      const blocked = S.me.muted
        ? 'Вы не можете писать в этом чате' + (S.me.muted.until ? ' до ' + hhmm(S.me.muted.until) : (S.me.muted.lesson ? ' до конца эфира' : ''))
        : S.me.demo ? 'В демо-режиме писать в чат нельзя' : null;
      row.hidden = !!blocked || !S.me.write;
      if (blocked) {
        notice.textContent = blocked;
        notice.hidden = false;
        notice.classList.add('is-block');
      } else if (!S.slowUntil) {
        notice.hidden = true;
        notice.classList.remove('is-block');
      }
      composer.hidden = !blocked && !S.me.write;
      send.disabled = !!S.slowUntil;
    }

    // ── Лента: слияние и прокрутка ─────────────────────────────────
    function nearBottom() {
      return body.scrollHeight - body.scrollTop - body.clientHeight < 90;
    }
    // Лента «прилипла» к низу и едет за новыми сообщениями, пока человек сам не
    // прокрутит вверх (колесо, палец, клавиши, полоса прокрутки). Положение ленты
    // в момент прихода сообщения не годится: во время плавной прокрутки, после
    // длинного сообщения или выросших реакций она на миг не у низа — и на ПК
    // автопрокрутка выключалась насовсем (жалобы 30.11.2026). Клик по ленте
    // (реакция, меню) прокруткой не считается.
    let stuck = true;
    let userScrollAt = 0;
    let barDrag = false;
    const userScroll = () => { userScrollAt = Date.now(); };
    ['wheel', 'touchmove', 'keydown'].forEach((t) => body.addEventListener(t, userScroll, { passive: true }));
    body.addEventListener('mousedown', (e) => {
      // нажали на полосу прокрутки (она правее/ниже содержимого)
      if (e.offsetX >= body.clientWidth || e.offsetY >= body.clientHeight) { barDrag = true; userScroll(); }
    });
    document.addEventListener('mouseup', () => { barDrag = false; });
    body.addEventListener('scroll', () => {
      if (nearBottom()) stuck = true;
      else if (barDrag || Date.now() - userScrollAt < 800) stuck = false;
    }, { passive: true });
    function following() {
      return stuck;
    }
    function scrollBottom(smooth) {
      holdTop = null;
      stuck = true;
      body.scrollTo({ top: body.scrollHeight, behavior: smooth ? 'smooth' : 'auto' });
      S.unseen = 0;
      jumpNew.hidden = true;
      lastGap = 0;
      if (S.view === 'chat' && S.unseenMentions.some((x) => !x.th)) {
        S.unseenMentions = S.unseenMentions.filter((x) => x.th);
        updateJumpMention();
      }
    }

    // ── Лента не двигается, пока ученик с ней работает ────────────
    // Пишет ответ (читает исходное), открыто меню/реакции/карточка, палец на
    // чате, выделен текст — новые сообщения не утаскивают ленту вниз, растёт
    // «N новых ↓». Отпустил — лента опускается, если он сам её не прокрутил.
    let fingerDown = 0;   // когда коснулся чата (0 — пальца нет)
    let deferred = null;  // ответ сервера, отложенный до того, как палец уберут
    let holdTop = null;   // где стояла лента, когда прокрутку вниз пришлось придержать
    let mouseAt = 0;      // когда мышь последний раз двигалась над лентой
    const MOUSE_HOLD = 1500;
    function held() {
      if (S.target || fingerDown) return true;
      if (mouseAt && Date.now() - mouseAt < MOUSE_HOLD) return true;
      if (document.querySelector('.lc-menu, .lc-picker.is-float, .lc-sheet')) return true;
      const sel = window.getSelection ? window.getSelection() : null;
      return !!(sel && !sel.isCollapsed && sel.anchorNode && body.contains(sel.anchorNode));
    }
    // Прокрутил ли ученик ленту сам, пока она была придержана, — решает stuck
    // (только прокрутка вверх; клик по реакции или кнопке — нет).
    function hold() {
      if (holdTop !== null) return;
      holdTop = body.scrollTop;
    }
    function release() {
      if (holdTop === null || held()) return;
      holdTop = null;
      if (stuck && S.view === 'chat') scrollBottom(true);
    }
    // Пока палец на чате, раскладку не трогаем (до 1,5 с): иначе реакция или
    // кнопка сдвинется в момент нажатия и палец попадёт не туда.
    root.addEventListener('touchstart', () => { fingerDown = Date.now(); }, { passive: true });
    const fingerUp = () => {
      if (!fingerDown) return;
      fingerDown = 0;
      setTimeout(() => {
        if (fingerDown) return;
        if (deferred) { const d = deferred; deferred = null; apply(d); }
        release();
      }, 300);
    };
    root.addEventListener('touchend', fingerUp, { passive: true });
    root.addEventListener('touchcancel', fingerUp, { passive: true });
    document.addEventListener('selectionchange', () => { if (holdTop !== null) setTimeout(release, 0); });
    // Мышь двигается над лентой — человек читает или целится в кнопку: ленту не
    // листаем. Замерла на 1,5 с или ушла с чата — догоняем новые. Сравниваем
    // координаты: браузер шлёт mousemove и при прокрутке под неподвижной мышью.
    // Дрожь руки на мышке (1–3 px) движением не считаем — иначе лента, пока
    // курсор лежит на чате, не догоняет новые сообщения вовсе.
    let mouseX = -1, mouseY = -1, mouseTimer = 0;
    body.addEventListener('pointermove', (e) => {
      if (e.pointerType !== 'mouse' || Math.abs(e.clientX - mouseX) + Math.abs(e.clientY - mouseY) < 6) return;
      mouseX = e.clientX; mouseY = e.clientY;
      mouseAt = Date.now();
      clearTimeout(mouseTimer);
      mouseTimer = setTimeout(() => { mouseAt = 0; release(); }, MOUSE_HOLD + 50);
    }, { passive: true });
    body.addEventListener('pointerleave', (e) => {
      if (e.pointerType !== 'mouse') return;
      clearTimeout(mouseTimer);
      mouseAt = 0; mouseX = mouseY = -1;
      release();
    });

    // Плашки над лентой (эмоции, опрос, закреп, баннер) появляются и исчезают —
    // читаемое место не прыгает: лента сдвигается вместе с ними.
    let lastGap = 0;
    const trackGap = () => { lastGap = body.scrollHeight - body.scrollTop - body.clientHeight; };
    body.addEventListener('scroll', trackGap, { passive: true });
    if (window.ResizeObserver) {
      const heights = new Map();
      const ro = new ResizeObserver((entries) => {
        let dh = 0;
        entries.forEach((e) => {
          const h = e.target.offsetHeight;
          dh += h - (heights.has(e.target) ? heights.get(e.target) : h);
          heights.set(e.target, h);
        });
        if (!dh || S.view !== 'chat') return;
        if (stuck && !held()) scrollBottom(false);
        else {
          body.scrollTop += dh;
        }
        trackGap();
      });
      [consoleBar, pinBar, strip, banner, netBar].forEach((x) => ro.observe(x));
    }
    body.addEventListener('scroll', () => {
      closeFloat();
      if (nearBottom()) { S.unseen = 0; jumpNew.hidden = true; }
      if (body.scrollTop < 40 && S.more && !loadingOlder && !isReplay && S.view === 'chat') loadOlder();
    });

    function insertSorted(container, node, id) {
      const items = container.children;
      for (let i = items.length - 1; i >= 0; i--) {
        if (Number(items[i].dataset.id) < id) {
          // за исходным может стоять его раскрытая ветка
          const after = items[i].classList.contains('lc-msg') && items[i].nextElementSibling && items[i].nextElementSibling.classList.contains('lc-thread')
            ? items[i].nextElementSibling : items[i];
          after.after(node);
          return;
        }
      }
      container.prepend(node);
    }

    // Изменённое сообщение — туда, где оно показано (лента, ветка, вопросы).
    function refresh(m) {
      if (m.th) {
        const t = S.threads.get(m.th);
        if (t) { if (m.del) t.delete(m.id); else t.set(m.id, m); syncThread(m.th); }
        return;
      }
      if (S.msgs.has(m.id) || !S.qOnly.has(m.id)) upsertFeed(m, true);
      if (S.qOnly.has(m.id)) S.qOnly.set(m.id, m);
      renderQuestions();
    }

    // Новое/изменённое сообщение с сервера. silent — без «новых сообщений».
    function put(m, silent) {
      if (!silent && !m.del && m.fd && m.uid === S.me.id && !S.me.team) {
        const prev = findMsg(m.id);
        if (!prev || !prev.fd) gift(m.fd);
      }
      if (m.th) {
        const t = S.threads.get(m.th);
        const isNew = t ? !t.has(m.id) : true;
        if (t) { if (m.del) t.delete(m.id); else t.set(m.id, m); syncThread(m.th); }
        if (m.del && S.target && S.target.quote && S.target.quote.id === m.id) {
          S.target.quote = null; // цитата пропала — ответ всё равно уйдёт в ветку
          renderReplyBar();
          toast('Сообщение, на которое вы отвечали, удалено — ответ уйдёт в ветку');
        }
        // Ответили в моей ветке, а она свёрнута — кнопка «↩ N ответов вам».
        const r = S.msgs.get(m.th) || S.qOnly.get(m.th);
        if (!silent && isNew && !m.del && m.uid !== S.me.id && ((r && r.uid === S.me.id) || (m.reply && m.reply.uid === S.me.id))) bumpTitle();
        else if (!silent && isNew && !m.del) noteMention(m);
        if (!silent && isNew && !m.del && r && r.q && r.uid === S.me.id && m.uid !== S.me.id) markAnswer(r.id);
        if (!silent && isNew && !m.del && r && r.uid === S.me.id && m.uid !== S.me.id && !S.open.has(m.th)
          && !S.unseenReplies.includes(m.th)) {
          S.unseenReplies.push(m.th);
          updateJumpReply();
        }
        return;
      }
      if (m.del) {
        S.open.delete(m.id);
        S.threads.delete(m.id);
        // Исходное удалили, пока ученик писал ответ: текст не теряем, ответ
        // уйдёт обычным сообщением — и он об этом знает.
        if (S.target && S.target.root.id === m.id) {
          S.target = null;
          renderReplyBar('Ответ уйдёт в общий чат');
        }
      }
      if (!silent && !m.del && m.q && m.ans && m.uid === S.me.id) {
        const p = findMsg(m.id);
        if (p && !p.ans) markAnswer(m.id);
      }
      if (!silent && !m.del && !S.msgs.has(m.id) && m.reply && m.reply.uid === S.me.id && m.uid !== S.me.id) bumpTitle();
      else if (!silent && !m.del && !S.msgs.has(m.id) && !S.qOnly.has(m.id)) noteMention(m);
      upsertFeed(m, silent);
    }

    function upsertFeed(m, silent) {
      if (m.del) {
        S.msgs.delete(m.id);
        S.qOnly.delete(m.id);
        root.querySelectorAll('.lc-msg[data-id="' + m.id + '"], .lc-thread[data-root="' + m.id + '"]').forEach((x) => x.remove());
        renderQuestions();
        return;
      }
      const isNew = !S.msgs.has(m.id);
      S.msgs.set(m.id, m);
      if (isReplay) return;
      const node = renderMsg(m, 'feed');
      const old = feed.querySelector('.lc-msg[data-id="' + m.id + '"]');
      if (old) morph(old, node); else insertSorted(feed, node, m.id);
      if (S.open.has(m.id)) syncThread(m.id);
      regroup(feed);
      // строка свёрнутого чата — всегда последнее сообщение ленты
      if (clips.skip(m)) return;
      if (isNew && m.id >= Number(tickerText.dataset.last || 0)) {
        tickerText.dataset.last = m.id;
        if (silent) tickerText.textContent = m.n + ': ' + m.text; else { tick(m); floatMsg(m); }
      }
      if (S.pinned && S.pinned.id === m.id) renderPinned(m);
      if (isNew && !silent && m.uid !== S.me.id && (!following() || held() || S.view !== 'chat')) {
        S.unseen++;
        jumpNew.textContent = S.unseen + ' ' + plural(S.unseen, 'новое сообщение', 'новых сообщения', 'новых сообщений') + ' ↓';
        jumpNew.hidden = S.view !== 'chat';
      }
    }
    function updateJumpReply() {
      jumpReply.hidden = !S.unseenReplies.length;
      jumpReply.textContent = '↩ ' + S.unseenReplies.length + ' ' + plural(S.unseenReplies.length, 'ответ вам', 'ответа вам', 'ответов вам');
    }

    function renderPinned(m) {
      pinBar.innerHTML = '';
      pinBar.hidden = !m;
      if (!m) return;
      const t = el('div', 'lc-pin-text');
      t.append(el('b', '', '📌 ' + m.n), el('span', '', m.text));
      t.addEventListener('click', () => { if (isReplay) return; setView('chat'); flash(m.id); });
      pinBar.append(t);
      if (S.me.admin && !isReplay) pinBar.append(btn('lc-x', '✕', () => pin(m)));
    }

    function renderQuestions() {
      if (isReplay) return;
      const open = [];
      if (mineQ) {
        // Свои вопросы — все, и с ответом тоже; в счётчике — ждущие ответа.
        S.qOnly.forEach((m) => { if (m.uid === S.me.id) open.push(m); });
        S.msgs.forEach((m) => { if (m.q && m.uid === S.me.id && !S.qOnly.has(m.id)) open.push(m); });
      } else {
        S.qOnly.forEach((m) => { if (!m.ans) open.push(m); });
        S.msgs.forEach((m) => { if (m.q && !m.ans && !S.qOnly.has(m.id)) open.push(m); });
      }
      open.sort((a, b) => a.id - b.id);
      const waiting = mineQ ? open.filter((m) => !m.ans).length : open.length;
      qCount.textContent = waiting ? ' ' + waiting : '';
      if (mineQ) {
        tabs.hidden = !open.length;
        fbQ.hidden = !open.length;
        syncHead();
        if (!open.length && S.view === 'questions') { setView('chat'); return; }
      }
      const keep = new Map(Array.from(qList.querySelectorAll(':scope > .lc-msg')).map((x) => [Number(x.dataset.id), x]));
      const nodes = open.map((m) => (keep.has(m.id) ? morph(keep.get(m.id), renderMsg(m, 'questions')) : renderMsg(m, 'questions')));
      qList.replaceChildren(...nodes);
      regroup(qList);
      open.forEach((m) => { if (S.open.has(m.id)) syncThread(m.id); });
      if (S.view === 'questions') empty.textContent = open.length ? '' : (mineQ ? 'Вы ещё не задавали вопросов' : 'Вопросов пока нет');
    }

    function setView(v) {
      S.view = v;
      if (v === 'questions' && qAnsNew.size) { qAnsNew.clear(); updateFb(); }
      tabChat.classList.toggle('is-active', v === 'chat');
      tabQ.classList.toggle('is-active', v === 'questions');
      feed.hidden = v !== 'chat';
      qList.hidden = v !== 'questions';
      statsView.hidden = v !== 'stats';
      statsBtn.classList.toggle('is-on', v === 'stats');
      if (v === 'stats') loadStats(); else clearInterval(statsTimer);
      jumpNew.hidden = v !== 'chat' || !S.unseen;
      renderQuestions();
      updateEmpty();
      if (v === 'questions' || v === 'stats') body.scrollTop = 0; else scrollBottom(false);
    }

    function updateEmpty() {
      if (S.view === 'questions') return;
      if (S.view === 'stats') { empty.textContent = ''; return; }
      empty.textContent = feed.childElementCount ? '' : (isReplay ? (S.replayAll ? 'В чате не было сообщений' : 'Сообщения появятся по ходу видео') : 'Сообщений пока нет');
    }

    // Пока идёт эфир, экран телефона не гаснет (как в YouTube): ученик просто
    // смотрит и не трогает экран — без этого через минуту он погаснет.
    let wakeLock = null;
    async function keepAwake() {
      const live = S.state.s === 'open' || S.state.s === 'break';
      if (!touch || isReplay || !('wakeLock' in navigator)) return;
      if (!live || document.hidden) {
        if (wakeLock) { wakeLock.release().catch(() => {}); wakeLock = null; }
        return;
      }
      if (wakeLock) return;
      try {
        wakeLock = await navigator.wakeLock.request('screen');
        wakeLock.addEventListener('release', () => { wakeLock = null; });
      } catch (e) { /* не разрешили — не страшно */ }
    }

    function applyState() {
      keepAwake();
      const s = S.state.s;
      // Статус — кружком: зелёный — чат открыт, жёлтый — эфир прервался,
      // серый — закрыт, ещё не открылся или это запись. Словами — в подсказке.
      pill.className = 'lc-pill is-' + (isReplay ? 'replay' : s);
      pill.textContent = '';
      pill.title = isReplay ? 'Запись эфира' : ({ waiting: 'Чат скоро откроется', open: 'Чат открыт', break: 'Эфир прервался', closed: 'Эфир завершён' })[s] || '';
      let text = '';
      if (!isReplay) {
        if (s === 'waiting') text = 'Чат откроется' + (S.state.opensLabel ? ' в ' + S.state.opensLabel : ' перед уроком');
        else if (s === 'break') text = 'Эфир прервался, ждём преподавателя';
        else if (s === 'closed') text = 'Эфир завершён';
      }
      banner.textContent = text;
      banner.hidden = !text;
      if (endBtn) endBtn.hidden = !(s === 'open' || s === 'break');
      banner.className = 'lc-banner is-' + s;
      applyRoom();
      renderComposer();
    }

    // ── Опрос сервера ──────────────────────────────────────────────
    let pollTimer = null;
    let lastPresence = 0;
    let polling = false;
    let failures = 0;
    async function poll(now, full) {
      if (isReplay) return;
      clearTimeout(pollTimer);
      if (polling) { pollTimer = setTimeout(() => poll(), 300); return; }
      polling = true;
      try {
        const presence = Date.now() - lastPresence > 20000;
        if (presence) lastPresence = Date.now();
        const res = await fetch(cfg.url.feed + '&v=' + (full ? 0 : S.v) + (presence ? '&p=1' : ''), { credentials: 'omit', headers: { Accept: 'application/json' } });
        if (res.status === 401) { banner.textContent = 'Сессия чата устарела — обновите страницу'; banner.hidden = false; return; }
        if (!res.ok) throw new Error(res.status);
        const data = await res.json();
        if (fingerDown && Date.now() - fingerDown < 1500) {
          deferred = deferred && deferred.reset && !data.reset ? deferred : data;
        } else {
          deferred = null;
          apply(data);
        }
        failures = 0;
        netBar.hidden = true;
      } catch (e) {
        failures++;
        if (failures >= 2) netBar.hidden = false;
      } finally {
        polling = false;
        const base = document.hidden ? cfg.poll[1] : cfg.poll[0];
        pollTimer = setTimeout(() => poll(), base * Math.min(8, 1 + failures));
      }
    }

    function apply(data) {
      const stateChanged = JSON.stringify(data.state) !== JSON.stringify(S.state);
      S.state = data.state;
      if (data.me) {
        const writeBefore = S.me.write;
        S.me = data.me;
        if (writeBefore !== S.me.write) rerenderAll();
      }
      if (data.reset) {
        S.msgs.clear();
        S.qOnly.clear();
        S.threads.clear();
        feed.innerHTML = '';
        S.more = !!data.more;
        (data.questions || []).forEach((m) => S.qOnly.set(m.id, m));
        (data.msgs || []).forEach((m) => put(m, true));
        Array.from(S.open).forEach((id) => { S.open.delete(id); if (S.msgs.has(id) || S.qOnly.has(id)) expand(id, false); });
        scrollBottom(false);
      } else if (data.msgs) {
        const stick = following();
        data.msgs.forEach((m) => {
          if (!m.th && S.qOnly.has(m.id)) {
            if (m.del) S.qOnly.delete(m.id); else S.qOnly.set(m.id, m);
            if (!S.msgs.has(m.id)) { renderQuestions(); return; }
          }
          // Изменение старого сообщения, которого нет в загруженной ленте, — пропускаем.
          if (!m.th && !S.msgs.has(m.id) && !m.del && S.msgs.size && m.id < Math.min(...S.msgs.keys())) return;
          put(m);
        });
        if (stick && S.view === 'chat') {
          if (held()) hold(); else scrollBottom(false);
        }
        placeDivider();
      }
      trackGap();
      if ('pinned' in data) { S.pinned = data.pinned; renderPinned(data.pinned); }
      if ('online' in data) { S.online = data.online; onlineEl.textContent = '👥 ' + data.online; }
      if ('bots' in data) { S.bots = data.bots || []; syncBotBtn(); }
      if (data.room) { S.room = data.room; applyRoom(); }
      if ('emo' in data) S.emo = data.emo || [];
      if ('poll' in data) S.poll = data.poll;
      if (data.clips) clips.apply(data.clips); else if (data.me) clips.updateCards();
      if ('emo' in data || 'poll' in data) { renderStrip(); renderConsole(); }
      S.v = data.v;
      if (stateChanged) { applyState(); rerenderAll(); }
      renderQuestions();
      updateEmpty();
    }

    // Права на действия зависят от состояния (реакции — только пока чат открыт).
    function rerenderAll() {
      S.msgs.forEach((m) => {
        const old = feed.querySelector('.lc-msg[data-id="' + m.id + '"]');
        if (old) morph(old, renderMsg(m, 'feed'));
      });
      S.open.forEach((id) => syncThread(id));
      renderComposer();
    }

    let loadingOlder = false;
    async function loadOlder() {
      const ids = Array.from(S.msgs.keys());
      if (!ids.length) return;
      loadingOlder = true;
      try {
        const data = await getJson(cfg.url.older + '&before=' + Math.min(...ids));
        const h = body.scrollHeight;
        data.msgs.forEach((m) => put(m, true));
        S.more = data.more;
        body.scrollTop += body.scrollHeight - h;
      } catch (e) { /* следующая прокрутка попробует снова */ }
      loadingOlder = false;
    }

    document.addEventListener('visibilitychange', () => {
      if (!document.hidden) poll(true);
      keepAwake();
    });

    // ── Запись: сообщения по времени видео ─────────────────────────
    let replayMsgs = [];
    async function startReplay() {
      try {
        const data = await getJson(cfg.url.replay);
        S.replayShift = data.shift || 0;
        replayMsgs = data.msgs;
        replayRoom = { emos: data.emos || [], polls: data.polls || [], res: data.pollResultSec || 15 };
        clips.setRecords(data.clips);
        renderReplay(true);
      } catch (e) {
        empty.textContent = 'Не удалось загрузить чат';
      }
    }
    let shown = 0;
    // Эмоции и опросы эфира в записи: по секунде видео собираем то же, что
    // живой чат получает с сервера (S.emo, S.poll), — сроки переводим в
    // «сейчас + сколько осталось по видео», и полоска над лентой рисуется как
    // на эфире. Голосовать и поддерживать в записи нельзя — опрос сразу итогом.
    let replayRoom = { emos: [], polls: [], res: 15 };
    function replayStrip() {
      if (S.replayAll) { S.emo = []; S.poll = null; strip.hidden = true; return; } // «Весь чат» — без привязки ко времени
      const vt = S.videoTime - S.replayShift;
      const now = nowSec();
      S.emo = replayRoom.emos.filter((x) => x.t <= vt && vt < x.t + x.d).map((x) => {
        const sup = x.sup.filter((s) => s[0] <= vt);
        return {
          id: x.id, code: x.code, n: x.n, uid: x.uid, mine: false,
          ends: now + Math.ceil(x.t + x.d - vt),
          c: sup.length,
          names: sup.map((s) => s[1]).reverse(),
        };
      });
      const p = replayRoom.polls.filter((x) => x.t <= vt && vt < x.tEnd + replayRoom.res).pop();
      S.poll = p ? Object.assign({}, p, {
        active: false, my: null, mine: null,
        at: now - Math.floor(vt - p.t),
        ends: now - 1,
        hideAt: now + Math.ceil(p.tEnd + replayRoom.res - vt),
      }) : null;
      if (pollVisible()) renderPoll(); else { strip.classList.remove('is-poll'); renderStrip(); }
    }
    function replayView(m, limit) {
      // Счётчик ветки — только из уже прозвучавших ответов.
      const answers = replayMsgs.filter((x) => x.th === m.id && (S.replayAll || x.t + S.replayShift <= limit));
      return m.tc ? Object.assign({}, m, { tc: answers.length ? Object.assign({}, m.tc, { c: answers.length }) : null }) : m;
    }
    function renderReplay(rebuild) {
      const limit = S.replayAll ? Infinity : S.videoTime;
      const visible = replayMsgs.filter((m) => !m.th && m.t + S.replayShift <= limit);
      // перемотка/пересборка — всплывающих сообщений не нужно, только по ходу видео
      const fresh = !rebuild && visible.length >= shown && visible.length - shown <= 3;
      if (rebuild || visible.length < shown) {
        feed.innerHTML = '';
        shown = 0;
      }
      const stick = rebuild ? !S.replayAll : following();
      for (let i = shown; i < visible.length; i++) {
        const m = replayView(visible[i], limit);
        S.msgs.set(m.id, m);
        feed.append(renderMsg(m, 'feed'));
        if (fresh && !clips.skip(m)) floatMsg(m);
      }
      shown = visible.length;
      // свёрнутый чат — в строке последнее прозвучавшее сообщение, как на эфире
      const lastMsg = visible[visible.length - 1];
      tickerText.textContent = lastMsg ? lastMsg.n + ': ' + lastMsg.text : 'Чат свёрнут';
      S.open.forEach((id) => syncThread(id));
      regroup(feed);
      updateEmpty();
      if (stick && S.view === 'chat') scrollBottom(false);
      replayStrip();
      clips.replayTick();
    }
    function seekVideo(t) {
      if (S.player && S.player.seekTo) {
        S.player.seekTo(Math.max(0, t));
        if (S.player.play) S.player.play();
      }
    }
    if (isReplay) {
      window.addEventListener('kinescope-player', (e) => {
        // плеер рядом с этим чатом: запись или (если её нет) плеер эфира
        const box = root.closest('.lc-layout');
        const mine = e.detail.frame && box && box.contains(e.detail.frame);
        if (!mine && e.detail.kind !== 'recording') return;
        S.player = e.detail.player;
        const E = S.player.Events;
        S.player.on(E.TimeUpdate, (ev) => {
          const t = Number((ev && ev.data && ev.data.currentTime) || 0);
          const back = t < S.videoTime - 2;
          S.videoTime = t;
          if (!S.replayAll) renderReplay(back);
        });
      });
    }

    // Телефон повёрнут: видео на весь экран, чат полупрозрачной колонкой
    // поверх (CSS — .lc-landscape). Страница под ним не прокручивается.
    const landscape = window.matchMedia('(hover: none) and (orientation: landscape) and (max-height: 520px)');
    // Вертикальный телефон и «повёрнутый» вид по кнопке — см. setRotated() ниже.
    const portraitPhone = window.matchMedia('(hover: none) and (orientation: portrait) and (max-width: 520px)');
    let rotated = false;
    let fitRetry = 0;
    let rotFull = null; // полный размер экрана в повёрнутом виде {w, h}
    // Высота — по видимой области экрана: «inset: 0» у fixed в мобильных
    // браузерах считается от другой высоты, и низ чата уезжал за экран.
    function landFit() {
      if (!layout || pinned) return;
      const vv = window.visualViewport;
      const bs = document.body.style;
      if (rotated) {
        // повёрнута вся страница (CSS — .lc-rotated): её ширина — высота экрана
        // и наоборот; блок с видео — fixed внутри неё, на всю её площадь
        let w = Math.round(vv ? vv.width : window.innerWidth);
        let h = Math.round(vv ? vv.height : window.innerHeight);
        // iPhone: после набора клавиатура уезжает дольше, чем длится blur, и
        // видимая высота — примерно полэкрана; по ней страница ложилась на
        // половину экрана. Пока высота не полная — берём полный размер,
        // запомненный раньше (или высоту окна: клавиатура её не уменьшает),
        // и пересчитываем, пока она не станет полной.
        const short = h < screen.height * 0.7;
        if (short) {
          if (rotFull) { w = rotFull.w; h = rotFull.h; } else h = Math.max(h, window.innerHeight);
        } else rotFull = { w, h };
        rotW = w;
        bs.left = w + 'px';
        bs.width = h + 'px';
        bs.height = w + 'px';
        layout.style.top = layout.style.height = layout.style.width = '';
        if (short && fitRetry < 10) { fitRetry++; setTimeout(landFit, 300); } else if (!short) fitRetry = 0;
        return;
      }
      rotW = 0;
      bs.left = bs.width = bs.height = '';
      if (landscape.matches) {
        layout.style.top = (vv ? vv.offsetTop : 0) + 'px';
        layout.style.height = (vv ? vv.height : window.innerHeight) + 'px';
      } else {
        layout.style.top = layout.style.height = '';
      }
    }
    function onOrient() {
      if (!layout) return;
      const wide = landscape.matches || rotated;
      document.documentElement.classList.toggle('lc-landscape', wide);
      if (!wide) clearFloats();
      placeStrip();
      // Страница под видео зафиксирована (CSS: body fixed) — без прокрутки:
      // в Safari прокрученная под fixed-блоком страница сдвигала места нажатий,
      // и кнопки «не нажимались».
      if (wide) window.scrollTo(0, 0);
      landFit();
      // Размер экрана после поворота браузер отдаёт не сразу (панели адреса
      // прячутся позже) — без повторной подгонки внизу оставалась пустая полоса.
      [150, 450, 1000].forEach((t) => setTimeout(landFit, t));
      if (!wide) {
        layout.classList.remove('lc-chat-off'); // убранный крестиком чат — снова на месте
        setLupa(false);
        layout.scrollIntoView({ block: 'start' });
      }
    }
    if (landscape.addEventListener) landscape.addEventListener('change', onOrient);

    // Кнопка «Повернуть» (телефон вертикально). Safari на iPhone не даёт сайту
    // повернуть экран, поэтому видео с чатом поворачиваются на 90° внутри
    // страницы и показываются как в горизонтальном режиме (стили .lc-landscape):
    // телефон кладут боком, блокировка поворота не мешает. Для набора текста
    // поворот снимается (клавиатура остаётся вертикальной), при настоящем
    // повороте телефона — тоже.
    function setRotated(on) {
      if (!layout) return;
      rotated = !!on && portraitPhone.matches;
      if (rotated) rotBack = false;
      closeMenus();
      closeSheet();
      document.documentElement.classList.toggle('lc-rotated', rotated);
      onOrient();
      renderRotate();
    }
    function renderRotate() {
      rotBtn.hidden = !layout || !(portraitPhone.matches || rotated);
      rotBtn.classList.toggle('is-on', rotated);
      const label = rotated ? 'Вернуть вертикальный вид' : 'Повернуть: видео и чат горизонтально';
      rotBtn.title = label;
      rotBtn.setAttribute('aria-label', label);
    }
    // Чат убран крестиком в «повёрнутом» виде — кнопка «Повернуть» в его шапке
    // пропала вместе с ним, а телефоном такой вид не отменить. Та же кнопка —
    // поверх видео справа сверху (CSS показывает её только в этом случае).
    if (layout) {
      const unrot = btn('lc-unrot', '', () => setRotated(false));
      unrot.innerHTML = rotBtn.innerHTML;
      unrot.title = 'Вернуть вертикальный вид';
      unrot.setAttribute('aria-label', unrot.title);
      layout.append(unrot);
    }
    const onPortrait = () => { if (rotated && !portraitPhone.matches) setRotated(false); else renderRotate(); };
    if (portraitPhone.addEventListener) portraitPhone.addEventListener('change', onPortrait);
    renderRotate();
    window.addEventListener('resize', landFit);
    if (window.visualViewport) window.visualViewport.addEventListener('resize', landFit);

    // ── Видео с чатом на весь экран (ПК) ──
    // Полный экран Kinescope разворачивает только фрейм плеера — наш чат
    // пропадал, а поверх чужого полноэкранного фрейма браузер ничего нажимать
    // не даёт. Поэтому на ПК фрейму настоящий полный экран не разрешён, а плеер
    // создан с fullscreenFallback 'pseudo' (live-chat/no-native-fullscreen):
    // его кнопка «Во весь экран» остаётся и сообщает о нажатии событием
    // FullscreenChange — по нему на весь экран уходит блок .lc-layout: видео
    // вместе с чатом, вид как в горизонтальном телефоне. Нажатие было только
    // что, поэтому браузер разрешает. Выход — той же кнопкой плеера или Esc.
    const fsElement = () => document.fullscreenElement || document.webkitFullscreenElement || null;
    let fsPlayer = null;
    let fsPlayerOn = false; // плеер считает, что он «во весь экран»
    function fsExit() {
      if (fsElement() === layout) (document.exitFullscreen || document.webkitExitFullscreen).call(document);
    }
    function fsEnter() {
      const req = layout.requestFullscreen || layout.webkitRequestFullscreen;
      const r = req ? req.call(layout) : null;
      // не дали — возвращаем плеер, иначе он растянут по окну без чата
      const fail = () => { if (fsPlayer && fsPlayerOn) fsPlayer.setFullscreen(false).catch(() => {}); };
      if (r && r.catch) r.catch(fail); else if (!req) fail();
    }
    function onFullscreen() {
      const on = !!layout && fsElement() === layout;
      if (on === !!fsRoot) return;
      closeMenus();
      closeSheet();
      document.querySelectorAll('.lc-modal').forEach((x) => x.remove());
      fsRoot = on ? layout : null;
      document.documentElement.classList.toggle('lc-fs', on);
      layout.classList.remove('lc-chat-off'); // убранный крестиком чат — снова на месте
      clearFloats();
      // запись: в полном экране кнопки «Весь чат» нет — чат идёт по видео
      if (on && isReplay && S.replayAll) {
        S.replayAll = false;
        if (replayToggle) replayToggle.textContent = 'Весь чат';
        renderReplay(true);
      }
      // вышли по Esc — плеер ещё «во весь экран», выводим и его
      if (!on && fsPlayer && fsPlayerOn) fsPlayer.setFullscreen(false).catch(() => {});
      // на обычной странице ПК стрелки нет — свёрнутый чат иначе не раскрыть
      if (!on && root.classList.contains('is-folded')) setFolded(false);
      // эмоции при свёрнутом чате — поверх видео слева внизу, как на телефоне
      placeStrip();
      // после смены размера — к последним сообщениям, если их и читали
      requestAnimationFrame(() => { if (!held()) feed.scrollTop = feed.scrollHeight; });
    }
    if (layout) {
      window.addEventListener('kinescope-player', (e) => {
        const d = e.detail || {};
        if (!d.player || !d.frame || !d.frame.dataset.lcFs || !layout.contains(d.frame)) return;
        fsPlayer = d.player;
        fsPlayer.on(fsPlayer.Events.FullscreenChange, (ev) => {
          fsPlayerOn = !!(ev && ev.data && ev.data.isFullscreen);
          if (fsPlayerOn) fsEnter(); else fsExit();
        });
      });
      document.addEventListener('fullscreenchange', onFullscreen);
      document.addEventListener('webkitfullscreenchange', onFullscreen);
    }

    // Горизонтальный вид, ученик приближает видео щипком. Масштабируется вся
    // страница; раскладка остаётся прежней (landFit её не пересчитывает), а
    // колонку чата уменьшаем обратно и держим на её месте видимой области —
    // на экране чат не меняется, приближается только видео.
    // ── Лупа: приблизить видео в горизонтальном виде ──
    // Плеер Kinescope — чужая страница во фрейме и сам запрещает щипок, а жесты
    // над фреймом до нас не доходят. Кнопка-лупа кладёт поверх плеера прозрачный
    // слой: два пальца — приблизить, один — двигать, двойное касание — ×2.5 /
    // обратно. Масштабируется только фрейм, чат не меняется. Кнопки плеера в это
    // время закрыты слоем — лупа (✕) возвращает обычный вид. Щипок страницы в
    // горизонтальном виде выключен (CSS touch-action) — раскладка не прыгает.
    const vbox = layout ? layout.querySelector('.lc-video') : null;
    const Z = { on: false, s: 1, x: 0, y: 0 };
    let lupaBtn = null, lupaPad = null, lupaHint = null;
    const LUPA_IN = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><circle cx="10.5" cy="10.5" r="6.5"/><path d="m20 20-4.6-4.6M10.5 7.8v5.4M7.8 10.5h5.4"/></svg>';
    const LUPA_OFF = '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6 6 18"/></svg>';
    function lupaFrame() { return vbox ? vbox.querySelector('iframe') : null; }
    function lupaApply() {
      const W = vbox.clientWidth, H = vbox.clientHeight;
      Z.s = Math.min(4, Math.max(1, Z.s));
      Z.x = Math.min(0, Math.max(W - W * Z.s, Z.x));
      Z.y = Math.min(0, Math.max(H - H * Z.s, Z.y));
      const f = lupaFrame();
      if (!f) return;
      f.style.transformOrigin = '0 0';
      f.style.transform = Z.s > 1 ? 'translate(' + Z.x + 'px, ' + Z.y + 'px) scale(' + Z.s + ')' : '';
    }
    function setLupa(on) {
      if (!lupaBtn) return;
      Z.on = !!on;
      lupaPad.hidden = !Z.on;
      lupaBtn.classList.toggle('is-on', Z.on);
      lupaBtn.innerHTML = Z.on ? LUPA_OFF : LUPA_IN;
      const label = Z.on ? 'Обычный вид видео' : 'Приблизить видео';
      lupaBtn.title = label;
      lupaBtn.setAttribute('aria-label', label);
      if (!Z.on) { Z.s = 1; Z.x = Z.y = 0; }
      lupaApply();
      if (Z.on) {
        lupaHint.classList.remove('is-gone');
        clearTimeout(lupaHint._t);
        lupaHint._t = setTimeout(() => lupaHint.classList.add('is-gone'), 2500);
      }
    }
    if (vbox && touch) {
      lupaBtn = btn('lc-lupa', '', () => setLupa(!Z.on));
      lupaPad = el('div', 'lc-lupa-pad');
      lupaHint = el('div', 'lc-lupa-hint', 'Два пальца — приблизить, один — двигать');
      lupaPad.append(lupaHint);
      vbox.append(lupaPad, lupaBtn);
      const pts = new Map();
      let prev = null, lastTap = 0;
      // точка в координатах блока с видео (в повёрнутом виде — тоже, см. rectOf)
      const local = (e) => { const r = rectOf(vbox); return { x: ptX(e) - r.left, y: ptY(e) - r.top }; };
      const snap = () => {
        const p = Array.from(pts.values());
        if (p.length >= 2) {
          return { n: 2, d: Math.hypot(p[0].x - p[1].x, p[0].y - p[1].y) || 1, x: (p[0].x + p[1].x) / 2, y: (p[0].y + p[1].y) / 2 };
        }
        return p.length ? { n: 1, x: p[0].x, y: p[0].y } : null;
      };
      lupaPad.addEventListener('pointerdown', (e) => {
        lupaPad.setPointerCapture(e.pointerId);
        pts.set(e.pointerId, local(e));
        prev = snap();
        if (pts.size === 1) {
          const t = Date.now();
          if (t - lastTap < 300) {
            // двойное касание: приблизить к этой точке или вернуть
            const p = local(e), ns = Z.s > 1 ? 1 : 2.5;
            Z.x = p.x - (p.x - Z.x) * (ns / Z.s);
            Z.y = p.y - (p.y - Z.y) * (ns / Z.s);
            Z.s = ns;
            lupaApply();
            lastTap = 0;
          } else lastTap = t;
        }
      });
      lupaPad.addEventListener('pointermove', (e) => {
        if (!pts.has(e.pointerId)) return;
        pts.set(e.pointerId, local(e));
        const cur = snap();
        if (!cur || !prev || cur.n !== prev.n) { prev = cur; return; }
        if (cur.n === 2) {
          const ns = Math.min(4, Math.max(1, Z.s * cur.d / prev.d));
          Z.x = cur.x - (prev.x - Z.x) * (ns / Z.s);
          Z.y = cur.y - (prev.y - Z.y) * (ns / Z.s);
          Z.s = ns;
        } else {
          Z.x += cur.x - prev.x;
          Z.y += cur.y - prev.y;
        }
        lupaApply();
        prev = snap();
      });
      const up = (e) => { pts.delete(e.pointerId); prev = snap(); };
      lupaPad.addEventListener('pointerup', up);
      lupaPad.addEventListener('pointercancel', up);
      // Safari: свои жесты масштаба — не отдаём их странице
      lupaPad.addEventListener('touchmove', (e) => e.preventDefault(), { passive: false });
      lupaPad.addEventListener('gesturestart', (e) => e.preventDefault());
      setLupa(false);
    }
    onOrient();

    // ── Пульт: перерыв, тишина, «Пон / Не пон» ─────────────────────
    const nowSec = () => Math.floor(Date.now() / 1000);
    const left = (ts) => Math.max(0, ts - nowSec());
    const mmss = (sec) => Math.floor(sec / 60) + ':' + String(sec % 60).padStart(2, '0');

    function roomMenu(anchor, kind) {
      const active = kind === 'break' ? S.room.breakUntil : S.room.quietUntil;
      const set = async (minutes) => {
        const res = await api('POST', url(kind), { minutes });
        if (!res.ok) toast(res.json.message || 'Не получилось');
        poll(true);
      };
      const items = [5, 10, 15].map((m) => [m + ' минут', () => set(m)]);
      if (active && left(active)) items.push([kind === 'break' ? 'Закончить перерыв' : 'Закончить тишину', () => set(0), { danger: true }]);
      popMenu(anchor, items);
    }
    async function endLesson() {
      closeMenus();
      const res = await api('POST', url('close'), {}).catch(() => ({ ok: false, json: {} }));
      toast(res.ok ? 'Чат закрыт' : (res.json.message || 'Не получилось'));
      poll(true);
    }
    // ── Боты чата ──────────────────────────────────────────────────
    // Темп выбирается чипами над кнопками; у запущенного бота меняется сразу,
    // у остановленного — запоминается до «Запустить» (опрос ленты раз в 2 с
    // не должен сбрасывать выбор, поэтому он в S.botTempo, а не в S.bots).
    const BOT_TEMPOS = [['quiet', 'Тихий'], ['normal', 'Обычный'], ['lively', 'Живой'], ['real', 'Как настоящий']];
    S.botTempo = {};
    const botTempo = (b) => S.botTempo[b.key] || b.tempo || 'normal';
    function syncBotBtn() {
      if (botBtn) botBtn.classList.toggle('is-on', (S.bots || []).some((b) => b.running));
    }
    function botMenu(anchor) {
      const bots = S.bots || [];
      if (!bots.length) { toast('Ботов пока нет'); return; }
      const items = [];
      bots.forEach((b) => {
        items.push(b.running
          ? ['⏹ Остановить «' + b.name + '»', () => botAction(b, 'stop'), { danger: true }]
          : ['▶ Запустить «' + b.name + '»', () => botAction(b, 'start')]);
        if (cfg.url.botsLearned) items.push(['🎓 Чему научили ребята', () => botLearned(anchor, b)]);
      });
      popMenu(anchor, items);
      const menu = document.querySelector('.lc-menu');
      if (menu) bots.slice().reverse().forEach((b) => menu.prepend(botTempoRow(b)));
    }
    function botTempoRow(b) {
      const row = el('div', 'lc-pdur');
      row.append(el('span', 'lc-pdur-label', '🤖 ' + b.name + (b.running ? ' · в чате' : '') + ' · темп'));
      const draw = () => row.querySelectorAll('.lc-pdur-opt').forEach((x) => x.classList.toggle('is-on', x.dataset.t === botTempo(b)));
      BOT_TEMPOS.forEach(([v, label]) => {
        const x = btn('lc-pdur-opt', label, () => {
          S.botTempo[b.key] = v;
          draw();
          if (b.running) botAction(b, 'tempo');
        });
        x.dataset.t = v;
        row.append(x);
      });
      draw();
      return row;
    }
    // Чему ребята научили бота (BotMemory): нажал на строку — бот это забыл.
    async function botLearned(anchor, b) {
      const res = await api('GET', cfg.url.botsLearned + '?persona=' + encodeURIComponent(b.key)).catch(() => ({ ok: false, json: {} }));
      if (!res.ok) { toast('Не получилось'); return; }
      const list = res.json.items || [];
      if (!list.length) { toast(b.name + ' пока ничему не научили'); return; }
      popMenu(anchor, list.map((l) => [
        '✕ ' + l.text + (l.by ? ' · ' + l.by : '') + (l.strength > 1 ? ' · ×' + l.strength : ''),
        async () => {
          const r = await api('POST', url('bots'), { persona: b.key, action: 'forget', id: l.id }).catch(() => ({ ok: false, json: {} }));
          toast(r.ok ? b.name + ' это забыл' : (r.json.message || 'Не получилось'));
        },
      ]));
      const menu = document.querySelector('.lc-menu');
      if (menu) menu.prepend(el('div', 'lc-pdur-label', '🎓 Нажми — забудет'));
    }
    async function botAction(b, action) {
      const tempo = botTempo(b);
      const res = await api('POST', url('bots'), { persona: b.key, action, tempo }).catch(() => ({ ok: false, json: {} }));
      if (!res.ok) { toast(res.json.message || 'Не получилось'); return; }
      const label = (BOT_TEMPOS.find(([v]) => v === tempo) || [0, tempo])[1];
      if (action === 'start') { b.running = true; toast(b.name + ' в чате · ' + label); }
      else if (action === 'stop') { b.running = false; toast(b.name + ' вышел из чата'); }
      else toast('Темп: ' + label);
      b.tempo = tempo;
      syncBotBtn();
      poll(true);
    }
    // Кнопка опроса: идёт опрос — закрыть; нет — выбрать, какой запустить.
    function pollMenu(anchor) {
      if (S.poll && S.poll.active && left(S.poll.ends)) { pollRequest('DELETE', url('pollClose')); return; }
      popMenu(anchor, [
        ['👍 Пон / Не пон', () => pollRequest('POST', url('pollStart'), { seconds: pollSec() })],
        ['1️⃣ 1 или 2', () => pollRequest('POST', url('pollStart'), { options: ['1', '2'], seconds: pollSec() })],
        ['✏️ Свой опрос…', () => customPoll()],
      ]);
      const menu = document.querySelector('.lc-menu');
      if (menu) menu.prepend(pollDurRow());
    }
    // Сколько идёт голосование — выбирает преподаватель: у учеников разная
    // задержка эфира, кто-то увидит вопрос на 20–30 с позже. Выбор помнится.
    const POLL_DURS = [[30, '30 с'], [60, '1 мин'], [120, '2 мин'], [180, '3 мин'], [300, '5 мин']];
    function pollSec() {
      let s = 0;
      try { s = Number(localStorage.getItem('lc-poll-sec')) || 0; } catch (e) { /* приватный режим */ }
      return POLL_DURS.some(([v]) => v === s) ? s : (cfg.pollSeconds || 30);
    }
    function pollDurRow() {
      const row = el('div', 'lc-pdur');
      row.append(el('span', 'lc-pdur-label', '⏱ Время'));
      const draw = () => row.querySelectorAll('.lc-pdur-opt').forEach((b) => b.classList.toggle('is-on', Number(b.dataset.s) === pollSec()));
      POLL_DURS.forEach(([v, label]) => {
        const b = btn('lc-pdur-opt', label, () => {
          try { localStorage.setItem('lc-poll-sec', String(v)); } catch (e) { /* приватный режим */ }
          draw();
        });
        b.dataset.s = v;
        row.append(b);
      });
      draw();
      return row;
    }
    async function pollRequest(method, u, body) {
      const res = await api(method, u, body).catch(() => ({ ok: false, json: {} }));
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
      return res.ok;
    }
    // Свой опрос: вопрос (можно без него) и 2–4 варианта.
    const POLL_MAX = 4;
    function customPoll() {
      closeMenus();
      const back = el('div', 'lc-modal');
      const box = el('div', 'lc-modal-box lc-cp-box');
      const head = el('div', 'lc-modal-head');
      head.append(el('b', '', 'Свой опрос'), btn('lc-x', '✕', () => back.remove()));
      const field = (max, ph) => {
        const i = document.createElement('input');
        i.className = 'lc-st-input';
        i.maxLength = max;
        i.placeholder = ph;
        return i;
      };
      const q = field(120, 'Вопрос — можно не писать');
      const list = el('div', 'lc-cp-list');
      const addBtn = btn('lc-ghost lc-cp-add', '+ Вариант', () => { addOpt(''); list.lastChild.firstChild.focus(); });
      const draw = () => {
        const rows = Array.from(list.children);
        rows.forEach((r, i) => {
          r.firstChild.placeholder = 'Вариант ' + (i + 1);
          r.lastChild.hidden = rows.length <= 2;
        });
        addBtn.hidden = rows.length >= POLL_MAX;
      };
      const start = btn('lc-btn', 'Запустить', async () => {
        const inputs = Array.from(list.querySelectorAll('input'));
        const options = inputs.map((i) => i.value.trim()).filter(Boolean);
        if (options.length < 2) {
          toast('Нужно хотя бы 2 варианта');
          const empty = inputs.find((i) => !i.value.trim());
          if (empty) empty.focus();
          return;
        }
        start.disabled = true;
        const ok = await pollRequest('POST', url('pollStart'), { options, question: q.value.trim() || null, seconds: pollSec() });
        start.disabled = false;
        if (ok) back.remove();
      });
      function addOpt(v) {
        const r = el('div', 'lc-cp-row');
        const i = field(40, '');
        i.value = v;
        // Enter в последнем заполненном — ещё вариант (пока меньше 4), иначе — запуск.
        i.addEventListener('keydown', (e) => {
          if (e.key !== 'Enter') return;
          e.preventDefault();
          const rows = Array.from(list.children);
          if (r === rows[rows.length - 1] && rows.length < POLL_MAX && i.value.trim()) { addOpt(''); list.lastChild.firstChild.focus(); } else start.click();
        });
        r.append(i, btn('lc-x', '✕', () => { r.remove(); draw(); }));
        list.append(r);
        draw();
      }
      addOpt('');
      addOpt('');
      const foot = el('div', 'lc-modal-foot');
      foot.append(btn('lc-ghost', 'Отмена', () => back.remove()), start);
      box.append(head, q, el('div', 'lc-modal-label', 'Варианты ответа'), list, addBtn, pollDurRow(), foot);
      back.append(box);
      back.addEventListener('click', (e) => { if (e.target === back) back.remove(); });
      popRoot().append(back);
      q.focus();
    }
    function renderConsole() {
      if (!pollBtn) return;
      const active = S.poll && S.poll.active && left(S.poll.ends);
      pollBtn.textContent = active ? '⏹ Закрыть · ' + mmss(left(S.poll.ends)) : POLL_IDLE;
      pollBtn.classList.toggle('is-on', !!active);
      if (clipBtn) clipBtn.classList.toggle('is-on', clips.active());
    }

    // Перерыв — плашкой с отсчётом; тишина — ученикам можно только вопросы.
    function applyRoom() {
      if (isReplay) return;
      const s = S.state.s;
      const quiet = S.room.quietUntil && left(S.room.quietUntil);
      if (s === 'open' || s === 'break') {
        const br = S.room.breakUntil && left(S.room.breakUntil);
        const parts = [];
        if (br) parts.push('☕ Перерыв · вернёмся через ' + mmss(br));
        if (quiet) parts.push('🤫 Тишина до ' + hhmm(S.room.quietUntil) + (S.me.team ? '' : ' — можно только задать вопрос'));
        if (s === 'open') {
          banner.textContent = parts.join(' · ');
          banner.hidden = !parts.length;
          banner.className = 'lc-banner is-room';
        }
      }
      const forced = !!quiet && !S.me.team;
      if (forced !== !!S.quietForced) {
        S.quietForced = forced;
        if (forced) setQuestion(true); else setQuestion(false);
        qTag.querySelector('.lc-x').hidden = forced;
        qText.textContent = forced ? '🤫 Тишина — можно только вопрос преподавателю' : '❓ Вопрос преподавателю';
      }
    }

    // ── Над лентой: опрос или эмоции ───────────────────────────────
    function emotionOf(code) {
      return (cfg.emotions || []).find((e) => e.code === code) || { e: '❔', label: code, img: '' };
    }
    // Эмоция «оживает» на ~2 с: появилась, её поддержали, на неё нажали.
    function playEmo(chip) {
      const img = chip && chip.querySelector('img.lc-emo-img');
      const info = chip && chip._e ? emotionOf(chip._e.code) : null;
      if (!img || !info || !info.anim || calm()) return;
      clearTimeout(img._t);
      img.src = info.anim;
      img._t = setTimeout(() => { img.src = info.img; }, ANIM_MS);
    }
    function emojiImg(e, cls) {
      if (!e.img) return el('span', cls || 'lc-emo-img', e.e);
      const i = el('img', cls || 'lc-emo-img');
      i.src = e.img;
      i.alt = e.e;
      return i;
    }
    function activeEmo() {
      return S.emo.filter((x) => left(x.ends) > 0);
    }
    function pollVisible() {
      return S.poll && (S.poll.active && left(S.poll.ends) > 0 || left(S.poll.hideAt) > 0);
    }

    // Горизонтальный вид, чат свёрнут: эмоции — слева внизу поверх видео, на
    // линии со свёрнутым чатом (CSS .lc-strip.is-out). Полоску переносим в блок
    // с видео: внутри колонки чата она бы осталась справа. Опрос — не здесь, он
    // карточкой над свёрнутым чатом (floatPoll).
    function placeStrip() {
      // горизонтальный телефон или видео с чатом на весь экран на ПК
      const out = !!layout && root.classList.contains('is-folded') && !strip.classList.contains('is-poll')
        && (document.documentElement.classList.contains('lc-landscape') || !!fsRoot);
      strip.classList.toggle('is-out', out);
      if (out && strip.parentNode !== layout) layout.append(strip);
      else if (!out && strip.parentNode !== root) root.insertBefore(strip, banner);
    }

    function renderStrip() {
      if (isReplay && S.replayAll) { strip.hidden = true; return; }
      if (pollVisible()) {
        renderPoll(); // опрос заменил эмоции — карточка эмоции закроется (refreshEmoCard)
        placeStrip();
        return;
      }
      const list = activeEmo();
      strip.hidden = !list.length;
      strip.classList.remove('is-poll', 'is-float');
      placeStrip();
      if (voters && voters.pop.isConnected) { closeMenus(); voters = null; } // опрос ушёл с экрана
      if (!list.length) { strip.replaceChildren(); refreshEmoCard(); return; }
      // Эмоции по id — чтобы тающая полоска не начиналась заново при каждом опросе.
      const box = strip.querySelector(':scope > .lc-emos') || el('div', 'lc-emos');
      const keep = new Map(Array.from(box.children).map((x) => [Number(x.dataset.id), x]));
      const nodes = list.map((x) => {
        const info = emotionOf(x.code);
        let b = keep.get(x.id);
        if (!b) {
          b = btn('lc-emo is-new', '', () => tapEmotion(b));
          b.dataset.id = x.id;
          b.dataset.code = x.code; // свой цвет у каждой эмоции (CSS)
          b.addEventListener('animationend', (e) => { if (e.target === b) b.classList.remove('is-new', 'is-bump'); });
          const bar = el('i', 'lc-emo-bar');
          bar.style.animationDuration = left(x.ends) + 's';
          const icon = el('span', 'lc-emo-icon');
          icon.append(emojiImg(info));
          b.append(icon, el('span', 'lc-emo-label', info.label), el('span', 'lc-emo-n'), bar);
          b._c = x.c;
        }
        // Кто-то поддержал — эмоция «вздрагивает», вылетает «+1», эмодзи оживает.
        const fresh = !b._e;
        const grewEmo = x.c > (b._c || 0) && !!b._e;
        if (grewEmo) {
          b.classList.remove('is-bump');
          void b.offsetWidth;
          b.classList.add('is-bump');
          floatText(b, '+' + (x.c - b._c));
        }
        b._c = x.c;
        b._e = x;
        if (fresh || grewEmo) playEmo(b);
        b.classList.toggle('is-mine', !!x.mine);
        b.title = x.n + ' чувствует: ' + info.label + (x.c ? ' · поддержали: ' + x.names.join(', ') : '');
        b.querySelector('.lc-emo-n').textContent = emoCount(x.c);
        return b;
      });
      const ids = new Set(list.map((x) => x.id));
      Array.from(box.children).forEach((c) => { if (!ids.has(Number(c.dataset.id))) c.remove(); });
      nodes.forEach((b) => { if (b.parentNode !== box) box.append(b); });
      if (!box.isConnected) strip.replaceChildren(box);
      refreshEmoCard();
    }

    // Нажатие на эмоцию — карточка: чья, кто поддержал и одна кнопка —
    // «+1», «Убрать поддержку» или «Убрать эмоцию». Сразу не поддерживаем:
    // ученик мог нажать, только чтобы посмотреть, кто её поставил.
    // Число на плашке эмоции — все, кто так чувствует: автор + поддержавшие.
    // Пока никто не поддержал — числа нет, первая поддержка даёт сразу 2.
    function emoCount(c) { return c ? String(c + 1) : ''; }

    function tapEmotion(b) {
      if (isReplay) return; // в записи — только посмотреть (кто — в подсказке)
      emotionPop(b);
    }

    async function supportEmotion(b) {
      const x = b._e;
      x.mine = true;
      x.c += 1;
      x.names = [S.me.name].concat(x.names || []);
      b._c = x.c;
      b.classList.add('is-mine');
      b.querySelector('.lc-emo-n').textContent = emoCount(x.c);
      b.classList.remove('is-bump');
      void b.offsetWidth;
      b.classList.add('is-bump', 'is-pop');
      setTimeout(() => b.classList.remove('is-pop'), 650);
      floatText(b, '+1');
      playEmo(b);
      if (navigator.vibrate && touch) navigator.vibrate(12);
      const res = await api('POST', url('support', x.id));
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
    }

    async function unsupportEmotion(b) {
      const x = b._e;
      x.mine = false;
      x.c = Math.max(0, x.c - 1);
      x.names = (x.names || []).filter((n) => n !== S.me.name);
      b._c = x.c;
      b.classList.remove('is-mine');
      b.querySelector('.lc-emo-n').textContent = emoCount(x.c);
      const res = await api('DELETE', url('support', x.id));
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
    }

    async function withdrawEmotion(b) {
      const x = b._e;
      b.classList.add('is-out'); // тает, а из ленты уйдёт со следующим опросом
      setTimeout(() => { S.emo = (S.emo || []).filter((e) => e.id !== x.id); renderStrip(); }, 220);
      const res = await api('DELETE', url('support', x.id).replace(/\/support$/, ''));
      if (!res.ok) { b.classList.remove('is-out'); toast(res.json.message || 'Не получилось'); }
      poll(true);
    }

    // «+1» и эмодзи, улетающие вверх от элемента.
    function floatText(anchor, text) {
      if (!anchor.isConnected || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
      const r = rectOf(anchor);
      const f = el('div', 'lc-float', text);
      f.style.left = r.left + r.width / 2 + 'px';
      f.style.top = r.top + 'px';
      popRoot().append(f);
      setTimeout(() => f.remove(), 900);
    }

    // Открытая карточка эмоции обновляется на месте с каждым опросом: пока
    // она открыта, могли прийти поддержки (иначе висело «Пока никто не
    // поддержал»). Эмоция исчезла — карточка закрывается.
    let emoCard = null; // {chip, pop, sig}
    const emoSig = (x) => JSON.stringify([x.c, x.names || [], !!x.mine]);
    function refreshEmoCard() {
      if (!emoCard) return;
      const { chip, pop } = emoCard;
      if (!pop.isConnected) { emoCard = null; return; }
      if (!chip.isConnected || !chip._e) { closeMenus(); emoCard = null; return; }
      const sig = emoSig(chip._e);
      if (sig === emoCard.sig) return;
      emoCard.sig = sig;
      fillEmoCard(pop, chip);
      // карточка могла вырасти — не даём ей уйти за низ экрана
      refit(pop, chip);
    }

    function emotionPop(chip) {
      const pop = el('div', 'lc-pop lc-emo-card');
      fillEmoCard(pop, chip);
      showPop(chip, pop);
      emoCard = pop.isConnected ? { chip, pop, sig: emoSig(chip._e) } : null;
    }

    function fillEmoCard(pop, chip) {
      const x = chip._e;
      const info = emotionOf(x.code);
      const own = x.uid === S.me.id;
      pop.replaceChildren();
      pop.dataset.code = x.code;
      // Закрыть — крестиком: в горизонтальном виде мимо карточки — плеер, а
      // нажатия по нему до страницы не доходят.
      pop.append(btn('lc-pop-x', '×', () => closeMenus()));
      const big = el('div', 'lc-pop-emo');
      const icon = el('span', 'lc-pop-icon');
      // при обновлении карточки — та же картинка, иначе анимация начнётся заново
      const live = pop._img || emojiImg(info, 'lc-pop-img');
      if (!pop._img && info.anim && live.tagName === 'IMG' && !calm()) live.src = info.anim;
      pop._img = live;
      icon.append(live);
      const txt = el('div', 'lc-pop-emo-text');
      txt.append(el('b', '', info.label), el('span', '', own ? 'Ваша эмоция' : x.n));
      big.append(icon, txt);
      pop.append(big);

      // кто поддержал — аватарками с именами
      if (x.c) {
        const who = el('div', 'lc-pop-who');
        who.append(el('div', 'lc-pop-who-title', 'Поддержали · ' + x.c));
        // Две колонки; больше 10 — первые 10 и «Показать всех» (список
        // прокручивается). Имён сервер отдаёт до 30, остальные — числом.
        const names = x.names || [];
        const list = el('div', 'lc-pop-who-list' + (names.length > 1 ? ' is-two' : ''));
        const SHORT = 10;
        const fill = (all) => {
          list.replaceChildren();
          (all ? names : names.slice(0, SHORT)).forEach((n) => {
            const row = el('div', 'lc-pop-who-row');
            row.title = n;
            row.append(avatarFor(n), el('span', '', n));
            list.append(row);
          });
          list.classList.toggle('is-all', all);
        };
        fill(!!pop._all);
        who.append(list);
        const hidden = x.c - Math.min(names.length, SHORT);
        if (pop._all) {
          if (x.c > names.length) who.append(el('div', 'lc-pop-who-rest', 'и ещё ' + (x.c - names.length)));
        } else if (hidden > 0) {
          const more = btn('lc-pop-who-more', 'Показать всех · ещё ' + hidden, () => {
            pop._all = true;
            fill(true);
            const rest = x.c - names.length;
            if (rest > 0) more.replaceWith(el('div', 'lc-pop-who-rest', 'и ещё ' + rest));
            else more.remove();
          });
          who.append(more);
        }
        pop.append(who);
      } else if (!own) {
        pop.append(el('div', 'lc-pop-hint', 'Пока никто не поддержал — будьте первым'));
      }

      const can = !!cfg.url.support && canReact() && !S.me.team;
      let action = null;
      if (own) {
        // уже поддержали — убрать нельзя, и ничего не показываем: подсказка
        // выглядела как кнопка, которая ничего не делает
        if (!x.c) action = btn('lc-btn lc-btn--sm lc-btn--ghost', 'Убрать эмоцию', () => { closeMenus(); withdrawEmotion(chip); });
      } else if (x.mine) {
        action = btn('lc-btn lc-btn--sm lc-btn--ghost', 'Убрать поддержку', () => { closeMenus(); unsupportEmotion(chip); });
      } else {
        action = btn('lc-btn lc-btn--sm lc-emo-plus', '', () => { closeMenus(); supportEmotion(chip); });
        action.append(el('b', '', '+1'), el('span', '', 'Я тоже'));
      }
      if (action && can) pop.append(action);
    }

    // Папка картинок Noto — та же, где лежат картинки эмоций.
    function notoBase() {
      const any = (cfg.emotions || []).find((e) => e.img);
      return any ? any.img.replace(/[^/]+$/, '') : '/img/chat-reactions/noto/';
    }

    // Аватар по имени (в сводке эмоции только имена): цвет — от имени.
    function avatarFor(name) {
      let h = 0;
      for (const ch of name || '') h = (h * 31 + ch.charCodeAt(0)) >>> 0;
      return avatar(h, name, null, 'lc-av lc-av--xs');
    }

    function showPop(anchor, pop) {
      if (toggleSame(anchor)) return;
      closeMenus();
      pop.classList.add('lc-menu');
      popRoot().append(pop);
      const r = rectOf(anchor);
      fitPop(pop, r.bottom + 6, r.left);
      armMenu(pop, anchor);
    }

    // «Пон / Не пон» — как опрос в сторис: две большие кнопки, после ответа
    // (или конца опроса) — проценты. Кто как ответил — по наведению (ПК) или
    // долгому нажатию (телефон); у команды «не пон» видно сразу в пульте.
    // Опрос в одном виде: варианты {t, c, names} и мой ответ (номер). Ответ
    // сервера до опросов с вариантами — только yes/no/mine.
    function pollView(P) {
      const pon = P.kind !== 'custom';
      const opts = P.opts || [{ t: 'Пон', c: P.yes, names: P.yesNames }, { t: 'Не пон', c: P.no, names: P.noNames }];
      let my = P.my;
      if (my === undefined) my = P.mine === null || P.mine === undefined ? null : (P.mine ? 0 : 1);
      return { pon, opts, my, total: opts.reduce((a, o) => a + o.c, 0) };
    }
    function renderPoll() {
      const P = S.poll;
      const V = pollView(P);
      strip.hidden = false;
      strip.classList.add('is-poll');
      const active = P.active && left(P.ends) > 0;
      const total = V.total;
      const showRes = !active || V.my !== null || S.me.team;
      let card = strip.querySelector(':scope > .lc-poll');
      if (!card || Number(card.dataset.id) !== P.id) card = buildPoll(P);
      card.classList.toggle('is-open', active && V.my === null && !S.me.team);
      card.classList.toggle('is-done', !active);

      // кольцо-таймер
      const dur = Math.max(1, P.ends - P.at);
      card._ring.style.strokeDashoffset = String(RING * (1 - left(P.ends) / dur));
      card._ring.parentNode.parentNode.hidden = !active;
      card._time.textContent = active ? String(left(P.ends)) : 'итог · ' + total + ' ' + plural(total, 'ответ', 'ответа', 'ответов');
      card._count.textContent = active || S.me.team ? total + ' ' + plural(total, 'ответ', 'ответа', 'ответов') : '';
      if (S.me.team) card._count.title = 'Кто как ответил';

      const top = Math.max(0, ...V.opts.map((x) => x.c));
      const oneTop = V.opts.filter((x) => x.c === top).length === 1;
      card._opts.forEach((o) => {
        const x = V.opts[o._i] || { c: 0, names: [] };
        const pct = total ? Math.round(x.c / total * 100) : 0;
        o.classList.toggle('is-mine', V.my === o._i);
        o.classList.toggle('is-res', showRes);
        // лидер: у «Пон / Не пон» — больше половины, у остальных — больше всех
        o.classList.toggle('is-lead', showRes && total > 0 && (V.pon ? x.c * 2 > total : x.c === top && oneTop));
        o.disabled = !active || V.my !== null || S.me.team || S.me.demo;
        o._fill.style.width = (showRes ? pct : 0) + '%';
        countTo(o._pct, showRes ? pct : null);
        o._names = x.names;
        o.title = o._names && o._names.length ? o._names.join(', ') : x.t;
      });
      const noNames = V.pon ? V.opts[1].names || [] : [];
      card._no.hidden = !(S.me.team && noNames.length);
      card._no.textContent = 'Не пон: ' + noNames.join(', ');
      floatPoll(active, V.my);
      refreshEmoCard();
      if (voters && voters.pop.isConnected) fillVoters(voters.pop);
    }
    // Кто поставил реакции на сообщение: по каждой реакции — имена учеников
    // (кто первым нажал — выше). Админу — ещё настоящее имя мелко.
    async function reactorsPop(anchor, id) {
      const pop = el('div', 'lc-pop lc-voters lc-rpop');
      pop.append(btn('lc-pop-x', '×', () => closeMenus()), el('div', 'lc-voters-none', 'Загружаю…'));
      showPop(anchor, pop);
      if (!pop.isConnected || !cfg.url.reactors) return;
      let data;
      try { data = await getJson(cfg.url.reactors + '&m=' + id); } catch (e) { data = null; }
      if (!pop.isConnected) return;
      pop.replaceChildren(btn('lc-pop-x', '×', () => closeMenus()));
      const list = (data && data.list) || [];
      if (!list.length) { pop.append(el('div', 'lc-voters-none', data ? 'Реакций пока нет' : 'Не удалось загрузить')); return; }
      list.forEach(({ rid, who }) => {
        const r = reactions.get(rid);
        const box = el('div', 'lc-voters-opt');
        const h = el('div', 'lc-voters-h lc-rpop-h');
        const ic = el('span', 'lc-rpop-ic');
        if (r) ic.append(reactionImg(r, false));
        h.append(ic, el('span', '', String(who.length)));
        const rows = el('div', 'lc-pop-who-list');
        who.forEach((w) => {
          const row = el('div', 'lc-pop-who-row' + (w.me ? ' is-me' : ''));
          const txt = el('span', '', w.me ? w.n + ' (вы)' : w.n);
          if (w.real) { txt.title = w.real; txt.append(el('small', 'lc-rpop-real', ' · ' + w.real)); }
          row.append(avatar(w.uid, w.n, w.av, 'lc-av lc-av--xs'), txt);
          rows.append(row);
        });
        box.append(h, rows);
        pop.append(box);
      });
      // окошко выросло — не вылезать за низ экрана
      refit(pop, anchor);
    }

    // Команде: кто за какой вариант проголосовал. Окно обновляется вместе с
    // опросом, пока открыто; опрос пропал — закрывается.
    let voters = null; // {pop, id}
    function votersPop(anchor) {
      const pop = el('div', 'lc-pop lc-voters');
      fillVoters(pop);
      showPop(anchor, pop);
      voters = pop.isConnected ? { pop, id: S.poll && S.poll.id } : null;
    }
    function fillVoters(pop) {
      if (!S.poll || !pollVisible() || (voters && voters.pop === pop && voters.id !== S.poll.id)) { closeMenus(); voters = null; return; }
      const V = pollView(S.poll);
      pop.replaceChildren(btn('lc-pop-x', '×', () => closeMenus()));
      V.opts.forEach((o) => {
        const box = el('div', 'lc-voters-opt');
        const h = el('div', 'lc-voters-h');
        h.append(el('b', '', o.t), el('span', '', String(o.c)));
        box.append(h);
        const names = o.names || [];
        box.append(names.length ? el('div', 'lc-voters-names', names.join(', ') + (o.c > names.length ? ' и ещё ' + (o.c - names.length) : ''))
          : el('div', 'lc-voters-none', o.c ? o.c + ' без имён' : 'никто'));
        pop.append(box);
      });
    }
    // Чат свёрнут (телефон, чаще всего — горизонтальный вид поверх видео):
    // опрос всё равно показываем — карточкой над строкой чата, пока он идёт и
    // ученик не ответил. После ответа карточка держится 2.5 с (видно, что голос
    // принят) и пропадает; опрос закончился — тоже. Команда видит весь опрос.
    function floatPoll(active, my) {
      const on = root.classList.contains('is-folded') && active
        && (S.me.team || my === null || Date.now() - S.votedAt < 2500);
      strip.classList.toggle('is-float', on);
    }

    const RING = 2 * Math.PI * 9;
    function buildPoll(P) {
      const card = el('div', 'lc-poll');
      card.dataset.id = P.id;
      const head = el('div', 'lc-poll-head');
      const V = pollView(P);
      card.classList.toggle('is-custom', !V.pon);
      const title = el('b', '', V.pon ? 'Пон или не пон?' : 'Опрос');
      const right = el('span', 'lc-poll-meta');
      // команде число ответов — кнопка: кто за какой вариант (votersPop)
      card._count = S.me.team ? btn('lc-poll-count', '', () => votersPop(card._count)) : el('span', 'lc-poll-count');
      const ringBox = el('span', 'lc-poll-ring');
      ringBox.innerHTML = '<svg viewBox="0 0 24 24" width="24" height="24"><circle cx="12" cy="12" r="9" class="lc-ring-bg"/><circle cx="12" cy="12" r="9" class="lc-ring-fg" stroke-dasharray="' + RING + '"/></svg>';
      card._ring = ringBox.querySelector('.lc-ring-fg');
      card._time = el('span', 'lc-poll-time');
      ringBox.append(card._time);
      right.append(card._count, ringBox);
      head.append(title, right);
      const opts = el('div', 'lc-poll-opts' + (V.opts.length > 2 ? ' is-many' : ''));
      const PON_ICONS = ['1f44d', '1f914'];
      card._opts = V.opts.map((x, i) => {
        const o = btn('lc-poll-opt ' + (V.pon ? (i === 0 ? 'is-yes' : 'is-no') : 'is-c' + i), '', () => vote(i, o));
        o._i = i;
        o._fill = el('i', 'lc-poll-fill');
        o._pct = el('span', 'lc-poll-pct');
        const lab = el('span', 'lc-poll-label');
        if (V.pon) {
          const em = el('span', 'lc-poll-emoji');
          const img = document.createElement('img');
          img.src = notoBase() + PON_ICONS[i] + '.svg';
          img.alt = '';
          img.draggable = false;
          em.append(img);
          lab.append(em);
        }
        lab.append(el('span', 'lc-poll-name', x.t));
        o._check = el('span', 'lc-poll-check', '✓');
        o.append(o._fill, lab, o._pct);
        lab.append(o._check);
        longPress(o, () => {
          if (o._names && o._names.length) showPop(o, el('div', 'lc-pop-names', x.t + ': ' + o._names.join(', ')));
        });
        opts.append(o);
        return o;
      });
      card._no = el('div', 'lc-poll-no');
      card.append(head);
      if (!V.pon && P.q) card.append(el('div', 'lc-poll-q', P.q));
      card.append(opts, card._no);
      strip.replaceChildren(card);
      return card;
    }

    // Проценты «досчитывают» до нового значения.
    function countTo(elm, target) {
      if (target === null) { elm.textContent = ''; elm._v = 0; return; }
      const from = elm._v || 0;
      if (from === target && elm.textContent) return;
      const t0 = performance.now();
      const step = (t) => {
        const k = Math.min(1, (t - t0) / 450);
        const v = Math.round(from + (target - from) * (1 - Math.pow(1 - k, 3)));
        elm.textContent = v + '%';
        if (k < 1) requestAnimationFrame(step);
      };
      elm._v = target;
      requestAnimationFrame(step);
    }

    async function vote(i, btnEl) {
      if (!S.poll) return;
      const V = pollView(S.poll);
      if (V.my !== null) return;
      S.votedAt = Date.now();
      const opts = V.opts.map((x, k) => (k === i ? Object.assign({}, x, { c: x.c + 1 }) : x));
      S.poll = Object.assign({}, S.poll, { opts, my: i, mine: V.pon ? i === 0 : null, yes: opts[0].c, no: opts[1].c });
      renderPoll();
      if (btnEl) {
        btnEl.classList.remove('is-voted');
        void btnEl.offsetWidth;
        btnEl.classList.add('is-voted');
        floatText(btnEl, V.pon ? (i === 0 ? '👍' : '🤔') : '✓');
      }
      if (navigator.vibrate && touch) navigator.vibrate(12);
      const res = await api('POST', url('vote'), { option: i });
      if (!res.ok) toast(res.json.message || 'Не получилось');
      poll(true);
    }

    // Пункт скрепки «Поделиться эмоцией» — с причиной, если сейчас нельзя.
    function emotionItem() {
      const label = '😊 Поделиться эмоцией';
      if (!cfg.url.emotion || S.me.guest) return [label, () => {}, { disabled: true, hint: 'для учеников' }];
      if (!S.me.emotion) return [label, () => {}, { disabled: true, hint: 'с ' + cfg.emotionLevel + ' уровня акулы' }];
      if (pollVisible() && S.poll.active) return [label, () => {}, { disabled: true, hint: 'идёт опрос' }];
      if (activeEmo().length >= cfg.emotionMax) return [label, () => {}, { disabled: true, hint: 'Максимум эмоций на экране' }];
      const open = () => setTimeout(() => emotionPicker(clip), 0);
      if (S.me.emotionAt && left(S.me.emotionAt)) return [label, open, { disabled: true, hint: 'через ' + mmss(left(S.me.emotionAt)), until: S.me.emotionAt }];
      return [label, open];
    }
    function emotionPicker(anchor) {
      const pop = el('div', 'lc-emo-grid');
      pop.append(el('div', 'lc-pop-title', 'Что вы чувствуете?'));
      const grid = el('div', 'lc-emo-cells');
      (cfg.emotions || []).forEach((e) => {
        const b = btn('lc-emo-cell', '', async () => {
          closeMenus();
          const res = await api('POST', url('emotion'), { code: e.code });
          if (!res.ok) toast(res.json.message || 'Не получилось');
          else if (navigator.vibrate && touch) navigator.vibrate(15);
          poll(true);
        });
        b.append(emojiImg(e, 'lc-emo-cell-img'), el('span', '', e.label));
        grid.append(b);
      });
      pop.append(grid);
      showPop(anchor, pop);
      const r = rectOf(anchor);
      pop.style.top = Math.max(8, r.top - pop.offsetHeight - 8) + 'px';
    }

    // ── Итоги урока (команда) ──────────────────────────────────────
    let statsTimer = null;
    async function loadStats() {
      clearInterval(statsTimer);
      statsTimer = setInterval(() => { if (S.view === 'stats') refreshStats(); }, 10000);
      refreshStats();
    }
    async function refreshStats() {
      if (!cfg.url.stats) return;
      let d;
      try { d = await getJson(cfg.url.stats); } catch (e) { statsView.textContent = 'Не удалось загрузить итоги'; return; }
      const sec = (title, ...kids) => { const x = el('div', 'lc-stats-sec'); x.append(el('div', 'lc-stats-title', title), ...kids); return x; };
      const row = (a, b) => { const r = el('div', 'lc-stats-row'); r.append(el('span', '', a), el('b', '', b)); return r; };
      const nums = el('div', 'lc-stats-nums');
      [['в чате', d.online], ['сообщений', d.messages], ['писали', d.people], ['вопросов', d.questions], ['без ответа', d.unanswered]]
        .forEach(([l, n]) => { const c = el('div', 'lc-stats-num'); c.append(el('b', '', String(n)), el('span', '', l)); nums.append(c); });
      const parts = [nums];
      // Итоги урока — в чат (обычно в конце эфира): кнопка здесь, а не в пульте.
      if (S.me.admin && cfg.url.summary) parts.unshift(btn('lc-btn lc-stats-send', '📨 Отправить итоги в чат', () => openSummary()));
      if (d.top.length) parts.push(sec('Самые активные', ...d.top.map((t, i) => row((i + 1) + '. ' + t.name, String(t.c)))));
      if (d.polls.length) {
        // Средний «пон» — раньше был в итогах для учеников, теперь только здесь.
        const rated = d.polls.filter((p) => p.kind !== 'custom' && p.yes + p.no > 0);
        const avg = rated.length ? Math.round(rated.reduce((a, p) => a + p.yes / (p.yes + p.no) * 100, 0) / rated.length) : null;
        parts.push(sec('Опросы', ...(avg === null ? [] : [row('В среднем «пон» за ' + rated.length + ' ' + plural(rated.length, 'опрос', 'опроса', 'опросов'), avg + '%')]), ...d.polls.map((p) => {
          if (p.kind === 'custom') {
            const V = pollView(p);
            const box = el('div', 'lc-stats-poll');
            box.append(row(hhmm(p.at) + ' · ' + (p.q || V.opts.map((x) => x.t).join(' / ')) + (p.active ? ' · идёт' : ''),
              V.total ? String(V.total) : 'нет ответов'));
            V.opts.forEach((x) => {
              const pct = V.total ? Math.round(x.c / V.total * 100) : 0;
              const bar = el('div', 'lc-stats-bar');
              const f = el('i', 'is-yes');
              f.style.width = pct + '%';
              bar.append(f);
              box.append(row(x.t, pct + '% · ' + x.c), bar);
            });
            return box;
          }
          const tot = p.yes + p.no;
          const box = el('div', 'lc-stats-poll');
          const bar = el('div', 'lc-stats-bar');
          const y = el('i', 'is-yes');
          y.style.width = (tot ? Math.round(p.yes / tot * 100) : 0) + '%';
          bar.append(y);
          box.append(row(hhmm(p.at) + (p.active ? ' · идёт' : ''), tot ? Math.round(p.yes / tot * 100) + '% пон · ' + tot : 'нет ответов'), bar);
          if (p.noNames.length) box.append(el('div', 'lc-stats-names', 'Не пон: ' + p.noNames.join(', ')));
          return box;
        })));
      }
      if (d.open && d.open.length) {
        parts.push(sec('Вопросы без ответа', ...d.open.map((q) => {
          const r = btn('lc-stats-open', '', () => { setView('questions'); setTimeout(() => flash(q.id), 60); });
          r.append(el('b', '', q.n), el('span', '', q.text));
          return r;
        })));
      }
      if (d.emotions.length) parts.push(sec('Эмоции', ...d.emotions.map((e) => row(e.e + ' ' + e.label + ' · ' + e.n, '+' + e.c))));
      if (parts.length === 1) parts.push(el('div', 'lc-empty', 'Итоги появятся по ходу урока'));
      statsView.replaceChildren(...parts);
    }

    // Раз в секунду: отсчёты перерыва и опроса, исчезновение эмоций.
    if (!isReplay) {
      setInterval(() => {
        applyRoom();
        renderConsole();
        if (S.emo.length || S.poll) {
          const hadPoll = !strip.hidden && strip.classList.contains('is-poll');
          if (hadPoll && !pollVisible()) strip.classList.remove('is-poll');
          if (pollVisible()) renderPoll(); else renderStrip();
        }
      }, 1000);
    }

    // ── Старт ──────────────────────────────────────────────────────
    try { if (localStorage.getItem('lc-folded') && touch && !isReplay) setFolded(true); } catch (e) { /* приватный режим */ }
    applyState();
    renderPinned(null);
    if (!isReplay) loadDraft();
    if (isReplay) {
      startReplay();
    } else {
      poll(true, true);
    }
  }
})();
