{{-- Стили тренажёра культуры (.cul-*). Свои, не Tailwind (новые классы
     требовали бы пересборки CSS). Цвета — через переменные тёмной темы
     (rgb(var(--d-…, дневной))), как у личностей. Внутри карточек — заливки
     без обводок (решение автора). --}}
<style>
  /* Картинка экспоната: целиком, без обрезки, на светлой подложке. */
  .cul-pic { position: relative; display: grid; place-items: center; border-radius: 16px; background: rgb(var(--d-slate-100, 238 243 247)); overflow: hidden; }
  .cul-pic img { display: block; max-width: 100%; max-height: var(--h, 340px); width: auto; height: auto; object-fit: contain; }
  .cul-pic-frame { position: relative; display: inline-block; max-width: 100%; line-height: 0; }
  /* Точки деталей на картине и подпись под ней. */
  /* Точка стоит чуть НИЖЕ того, на что указывает (x/y — сама деталь), и не
     закрывает её. У нижнего края картины (--up) — над деталью. Телефон — 20px. */
  .cul-spot { --cul-spot-t: translate(-50%, 4px); position: absolute; transform: var(--cul-spot-t); width: 20px; height: 20px; border-radius: 999px; border: 2px solid rgb(var(--d-surface, 255 255 255)); /* поверх картины — белый в обеих темах */ background: rgb(var(--d-blue-600, 37 99 235) / .92); color: #fff; font-size: 11px; font-weight: 600; line-height: 1; box-shadow: 0 2px 8px rgba(0, 0, 0, .35); cursor: pointer; animation: cul-spot-pulse 2.2s ease-in-out infinite; }
  .cul-spot--up { --cul-spot-t: translate(-50%, calc(-100% - 4px)); }
  @media (min-width: 768px) { .cul-spot { width: 24px; height: 24px; font-size: 12px; } }
  /* Глаз «скрыть/показать метки» — слева сверху на картине.
     Выбор запоминается (localStorage) для всех картин. */
  .cul-spots-toggle { position: absolute; left: 8px; top: 8px; z-index: 4; display: inline-flex; align-items: center; gap: 6px; padding: 5px; border-radius: 999px; background: rgba(0, 0, 0, .4); color: #fff; font-size: 13px; font-weight: 500; line-height: 1; opacity: .75; transition: opacity .15s; -webkit-backdrop-filter: blur(4px); backdrop-filter: blur(4px); }
  .cul-spots-toggle:hover { opacity: 1; }
  .cul-spots-toggle svg { width: 16px; height: 16px; flex: none; }
  .cul-spots-toggle [data-when-on] { display: inline-flex; }
  .cul-spots-toggle [data-when-off], html.cul-spots-off .cul-spots-toggle [data-when-on] { display: none; }
  html.cul-spots-off .cul-spots-toggle [data-when-off] { display: inline-flex; }
  html.cul-spots-off .cul-spot, html.cul-spots-off [data-spot-pop], html.cul-spots-off .cul-spot-cap { display: none; }
  .cul-spot:hover, .cul-spot.is-on { background: rgb(var(--d-amber-500, 245 158 11)); animation: none; transform: var(--cul-spot-t) scale(1.15); }
  @keyframes cul-spot-pulse { 0%, 100% { box-shadow: 0 0 0 0 rgba(37, 99, 235, .55), 0 2px 8px rgba(0, 0, 0, .35); } 50% { box-shadow: 0 0 0 8px rgba(37, 99, 235, 0), 0 2px 8px rgba(0, 0, 0, .35); } }
  .cul-spot-cap { margin-top: 10px; padding: 10px 14px; border-radius: 14px; background: rgb(var(--d-amber-50, 255 251 235)); font-size: 15px; line-height: 1.45; color: rgb(var(--d-gray-900, 15 30 41)); }
  .cul-spot-cap b { font-weight: 600; }
  /* Увеличенный фрагмент: та же картинка фоном, масштаб и сдвиг ставит скрипт. */
  .cul-ill { margin: 0; }
  .cul-ill img { display: block; max-width: 100%; max-height: 440px; margin: 0 auto; border-radius: 14px; box-shadow: 0 4px 14px rgba(0, 0, 0, .18); }
  .cul-ill figcaption { margin-top: 6px; text-align: center; font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-zoom { display: block; background-repeat: no-repeat; background-color: rgb(var(--d-slate-100, 238 243 247)); border-radius: 10px; }
  .cul-zoom[hidden] { display: none; }
  .cul-zoom--cap { height: 170px; margin: 2px 0 10px; }
  /* Окно детали (только компьютер): внутри картины, позицию ставит скрипт. */
  .cul-pop { position: absolute; z-index: 5; width: 300px; padding: 10px; border-radius: 14px; background: rgb(var(--d-surface, 255 255 255)); box-shadow: 0 10px 30px rgba(0, 0, 0, .35); line-height: 1.45; font-size: 14.5px; color: rgb(var(--d-gray-900, 15 30 41)); overflow: auto; }
  .cul-pop[hidden] { display: none; }
  /* Появление окна детали: лёгкое проявление с подъёмом. */
  .cul-pop:not([hidden]) { animation: cul-pop-in .18s ease-out; }
  @keyframes cul-pop-in { from { opacity: 0; transform: translateY(6px) scale(.97); } to { opacity: 1; transform: none; } }
  /* Уход — обратное движение; скрипт ставит hidden после анимации. */
  .cul-pop.is-leaving { animation: cul-pop-out .14s ease-in forwards; pointer-events: none; }
  @keyframes cul-pop-out { to { opacity: 0; transform: translateY(6px) scale(.97); } }
  @media (prefers-reduced-motion: reduce) { .cul-pop:not([hidden]), .cul-pop.is-leaving { animation: none; } }
  .cul-pop .cul-zoom { height: 140px; margin-bottom: 8px; }
  .cul-pop-body { display: block; }
  .cul-pop-body b { font-weight: 600; }
  .cul-pop-close { position: absolute; top: 14px; right: 14px; z-index: 1; width: 26px; height: 26px; border-radius: 999px; background: rgba(0, 0, 0, .55); color: #fff; font-size: 18px; line-height: 1; }
  .cul-spot-hint { font-size: 14px; color: rgb(var(--d-gray-500, 101 123 139)); }
  /* Хоть раз нажал на точку — подсказка больше не нужна (флаг в localStorage). */
  html.cul-spots-seen .cul-spot-hint { display: none; }
  html.cul-spots-seen .cul-spot-cap:not(:has(.cul-spot-text:not([hidden]))) { display: none; }
  /* «Послушать». */
  .cul-listen { margin-top: 14px; display: grid; gap: 12px; }
  .cul-listen-head { font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-track-label { font-size: 15px; font-weight: 500; color: rgb(var(--d-gray-900, 15 30 41)); margin-bottom: 4px; }
  .cul-track audio { width: 100%; height: 40px; }
  .cul-track-credit { margin-top: 2px; font-size: 12px; color: rgb(var(--d-gray-400, 148 169 184)); }
  /* Табличка вместо картины: значок вида и подпись. */
  .cul-plaque { display: grid; place-items: center; gap: 8px; min-height: var(--ph, 150px); padding: 18px; text-align: center; border-radius: 16px; background: linear-gradient(150deg, rgb(var(--d-slate-100, 241 244 247)), rgb(var(--d-indigo-50, 238 244 252))); }
  .cul-plaque-ico { font-size: 40px; line-height: 1; }
  .cul-plaque-kind { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .06em; color: rgb(var(--d-gray-500, 101 123 139)); }

  .cul-kind { display: block; font-size: 13px; font-weight: 600; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-kind-row { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 10px; }
  .cul-ege { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px 3px 8px; border-radius: 999px; font-size: 12.5px; font-weight: 600; background: rgb(var(--d-slate-100, 241 244 247)); color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-ege-3 { background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); }
  .cul-ege-bars { display: inline-flex; align-items: flex-end; gap: 2px; height: 11px; }
  .cul-ege-bars i { width: 3px; border-radius: 1px; background: currentColor; opacity: .25; }
  .cul-ege-bars i:nth-child(1) { height: 5px; } .cul-ege-bars i:nth-child(2) { height: 8px; } .cul-ege-bars i:nth-child(3) { height: 11px; }
  .cul-ege-1 .cul-ege-bars i:nth-child(1), .cul-ege-2 .cul-ege-bars i:nth-child(-n+2), .cul-ege-3 .cul-ege-bars i { opacity: 1; }
  .cul-years { margin-left: 8px; font-size: 13px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-unasked { display: block; margin-top: 1px; font-size: 12.5px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-title { margin-top: 4px; font-size: 22px; line-height: 1.2; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); overflow-wrap: anywhere; }
  @media (min-width: 640px) { .cul-title { font-size: 26px; } }
  .cul-q { margin: 16px 0 10px; font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-700, 52 72 86)); }
  .cul-q small { display: block; margin-top: 2px; font-size: 13px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }

  /* Карточка экспоната: картинка сверху, под ней паспорт. */
  .cul-card { display: grid; gap: 16px; }
  /* Компьютер: форма карточки по форме картинки (на телефоне — всегда столбик). */
  @media (min-width: 768px) {
    /* Узкая/квадратная — слева, колонка по ширине самой картины. */
    .cul-card--tall { grid-template-columns: auto minmax(0, 1fr); gap: 26px; align-items: start; }
    .cul-card--tall .cul-pic img { max-width: min(360px, 42vw); }
    /* Широкая — сверху во всю ширину; под ней паспорт и фраза рядом. */
    .cul-card--wide { gap: 18px; }
    .cul-card--wide .cul-card-media { display: flex; flex-direction: column; align-items: center; }
    .cul-card--wide .cul-spot-cap { align-self: stretch; }
    .cul-card--tall .cul-spot-cap { max-width: min(360px, 42vw); }
    /* Картина — на всю ширину карточки, высота по пропорции (без потолка --h). */
    .cul-card--wide .cul-card-media { align-items: stretch; }
    .cul-card--wide .cul-pic, .cul-card--wide .cul-pic-frame { display: block; width: 100%; }
    .cul-card--wide .cul-pic img { width: 100%; max-height: none; }
    /* Здания и памятники: сверху по центру, как было до «во всю ширину» — высота до --h,
       ширина по пропорции (решение автора 09.12.2026: во всю ширину — только картины). */
    .cul-card--half .cul-card-media { align-items: center; }
    .cul-card--half .cul-pic { display: grid; width: auto; }
    .cul-card--half .cul-pic-frame { display: inline-block; width: auto; }
    .cul-card--half .cul-pic img { width: auto; max-height: var(--h, 420px); }
    .cul-card--wide .cul-facts { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 0 32px; align-items: start; }
    .cul-card--wide .cul-facts-col { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 6px 14px; align-content: start; }
    /* Книги, музыка, наука, театр и пр. — квадратная «обложка» колонкой слева
       (решение автора 09.12.2026: на ПК квадрат, на телефоне как есть).
       Табличка без картинки — тот же квадрат. Портрет режется сверху: лицо выше центра. */
    .cul-card--plaque, .cul-card--cover { grid-template-columns: 280px minmax(0, 1fr); gap: 26px; align-items: start; }
    .cul-card--plaque .cul-plaque { aspect-ratio: 1 / 1; min-height: 0; align-content: center; }
    .cul-card--cover .cul-pic, .cul-card--cover .cul-pic-frame { display: block; width: 100%; }
    .cul-card--cover .cul-pic img { width: 100%; max-width: none; max-height: none; aspect-ratio: 1 / 1; object-fit: cover; object-position: 50% 25%; }
  }
  .cul-facts { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 6px 14px; margin-top: 14px; font-size: 15px; line-height: 1.4; }
  .cul-facts-col { display: contents; margin: 0; }
  .cul-facts dt { color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-facts dd { margin: 0; color: rgb(var(--d-gray-900, 15 30 41)); font-weight: 500; }
  .cul-fact { margin-top: 14px; padding: 11px 14px; border-radius: 14px; background: rgb(var(--d-indigo-50, 238 244 252)); font-size: 15px; line-height: 1.45; color: rgb(var(--d-blue-900, 30 58 95)); /* тёмная тема — светло-голубой */ }
  /* Крупная кнопка «Дальше» на карточке экскурсии: на телефоне во всю ширину. */
  .cul-next-btn { width: 100%; padding: 14px 32px; font-size: 17px; }
  @media (min-width: 640px) { .cul-next-btn { width: auto; min-width: 240px; padding: 15px 56px; font-size: 18px; } }
  .cul-step-no { font-size: 12px; font-weight: 600; letter-spacing: .04em; text-transform: uppercase; color: rgb(var(--d-gray-400, 148 169 184)); }

  /* Под вариантом после ответа — что это (ошибка тоже учит). */
  .cul-owner { display: block; margin-top: 3px; font-size: 12px; font-weight: 600; color: rgb(var(--d-gray-400, 148 169 184)); }
  .cul-owner.is-right { color: rgb(var(--d-emerald-600, 5 150 105)); }

  /* Подсказка стиля после ошибки. */
  .cul-hint-ex { display: flex; align-items: center; gap: 10px; margin: 10px 0 0; }
  .cul-hint-ex img { width: 72px; height: 72px; flex: none; border-radius: 10px; object-fit: cover; }
  .cul-hint-ex figcaption { font-size: 13px; line-height: 1.35; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-hint { display: flex; gap: 8px; margin-top: 14px; padding: 11px 14px; border-radius: 14px; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 14px; line-height: 1.5; color: rgb(var(--d-gray-700, 52 72 86)); }

  /* Плитки экспонатов (Современники, Лишний): картинка-квадрат и название. */
  .cul-tiles { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
  @media (min-width: 640px) { .cul-tiles { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
  .cul-tile { position: relative; display: flex; flex-direction: column; gap: 7px; width: 100%; padding: 7px 7px 10px; border: 0; border-radius: 16px; background: transparent; text-align: center; font-size: 13px; line-height: 1.3; font-weight: 500; color: rgb(var(--d-gray-900, 15 30 41)); cursor: pointer; transition: background-color .2s, opacity .3s, transform .15s; }
  .cul-tile-pic { display: grid; place-items: center; width: 100%; aspect-ratio: 1 / 1; border-radius: 12px; overflow: hidden; background: rgb(var(--d-slate-100, 238 243 247)); box-shadow: 0 1px 2px rgba(15, 30, 41, .06), 0 4px 14px rgba(15, 30, 41, .08); transition: box-shadow .25s; font-size: 34px; }
  .cul-tile-pic img { width: 100%; height: auto; aspect-ratio: 1 / 1; object-fit: cover; object-position: 50% 25%; min-height: 0; }
  @media (hover: hover) { button.cul-tile:hover { background: rgb(var(--d-slate-100, 238 243 247)); } }
  button.cul-tile:active { transform: scale(.98); }
  .cul-tile:disabled { cursor: default; }
  .cul-tile.is-on .cul-tile-pic { box-shadow: 0 0 0 3px #fff, 0 0 0 6px rgb(var(--d-blue-400, 96 165 250)); }
  .cul-tile.is-right { color: rgb(var(--d-emerald-700, 4 120 87)); }
  .cul-tile.is-right .cul-tile-pic { box-shadow: 0 0 0 3px #fff, 0 0 0 6px rgb(var(--d-emerald-400, 52 211 153)); }
  .cul-tile.is-wrong { color: rgb(var(--d-amber-800, 146 64 14)); }
  .cul-tile.is-wrong .cul-tile-pic { box-shadow: 0 0 0 3px #fff, 0 0 0 6px rgb(var(--d-amber-400, 251 191 36)); }
  .cul-tile.is-faded { opacity: .5; }
  .cul-tile-year { font-size: 12px; font-weight: 600; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-tile-miss { font-size: 12px; font-weight: 600; color: rgb(var(--d-amber-700, 180 83 9)); }
  /* Галочка выбранной плитки. */
  .cul-check { position: absolute; top: 12px; right: 12px; display: none; place-items: center; width: 24px; height: 24px; border-radius: 50%; background: rgb(var(--d-blue-500, 59 130 246)); color: #fff; font-size: 14px; font-weight: 600; }
  .cul-tile.is-on .cul-check { display: grid; }

  /* Суждения: строки-переключатели с заливкой. */
  .cul-stmts { display: grid; gap: 8px; }
  .cul-stmt { display: flex; align-items: flex-start; gap: 12px; width: 100%; padding: 11px 14px; border: 0; border-radius: 14px; background: rgb(var(--d-slate-100, 241 244 247)); text-align: left; font-size: 15px; line-height: 1.45; color: rgb(var(--d-gray-900, 15 30 41)); cursor: pointer; transition: background-color .2s; }
  @media (hover: hover) { button.cul-stmt:hover { background: rgb(var(--d-slate-200, 226 232 240)); } }
  .cul-stmt:disabled { cursor: default; }
  .cul-box { flex: none; display: grid; place-items: center; width: 22px; height: 22px; margin-top: 1px; border-radius: 7px; background: rgb(var(--d-surface, 255 255 255)); box-shadow: inset 0 0 0 1.5px rgb(var(--d-gray-300, 196 210 221)); font-size: 13px; font-weight: 600; color: transparent; }
  .cul-stmt.is-on { background: rgb(var(--d-blue-50, 239 246 255)); }
  .cul-stmt.is-on .cul-box { background: rgb(var(--d-blue-500, 59 130 246)); box-shadow: none; color: #fff; }
  .cul-stmt.is-true { background: rgb(var(--d-green-50, 240 253 244)); }
  .cul-stmt.is-true .cul-box { background: rgb(var(--d-green-500, 34 197 94)); box-shadow: none; color: #fff; }
  .cul-stmt.is-miss { background: rgb(var(--d-amber-50, 255 251 235)); }
  .cul-stmt.is-miss .cul-box { box-shadow: inset 0 0 0 1.5px rgb(var(--d-amber-400, 251 191 36)); }
  .cul-stmt.is-false-picked { background: rgb(var(--d-red-50, 254 242 242)); }
  .cul-stmt.is-false-picked .cul-box { background: rgb(var(--d-red-400, 248 113 113)); box-shadow: none; color: #fff; }
  .cul-stmt-note { display: block; margin-top: 2px; font-size: 12px; font-weight: 600; }
  .cul-stmt.is-true .cul-stmt-note { color: rgb(var(--d-green-700, 21 128 61)); }
  .cul-stmt.is-miss .cul-stmt-note { color: rgb(var(--d-amber-800, 146 64 14)); }
  .cul-stmt.is-false-picked .cul-stmt-note, .cul-stmt.is-false .cul-stmt-note { color: rgb(var(--d-gray-500, 101 123 139)); font-weight: 500; }
  .cul-stmt.is-false { color: rgb(var(--d-gray-500, 101 123 139)); }

  .cul-label { margin-top: 14px; padding: 10px 14px; border-radius: 14px; background: rgb(var(--d-green-50, 240 253 244)); font-size: 15px; font-weight: 600; color: rgb(var(--d-green-800, 22 101 52)); }

  /* «Проявка»: сетка 4×4 поверх картинки, плитки исчезают по одной. */
  .cul-develop { position: absolute; inset: 0; display: grid; grid-template-columns: repeat(4, 1fr); grid-template-rows: repeat(4, 1fr); }
  .cul-develop span { background: rgb(var(--d-slate-300, 203 213 225)); border: 1px solid rgb(var(--d-slate-200, 226 232 240)); transition: opacity .5s; }
  .cul-develop span.is-open { opacity: 0; }
  .cul-tag { display: inline-flex; align-items: center; gap: 6px; padding: 3px 11px; border-radius: 99px; background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); font-size: 12px; font-weight: 600; letter-spacing: .02em; }

  /* Соответствие — как у личностей (.prs-match), свои имена. */
  .cul-task { margin-top: 10px; font-size: 15px; line-height: 1.5; color: rgb(var(--d-gray-900, 15 30 41)); }
  .cul-match { margin-top: 14px; display: grid; gap: 14px; }
  @media (min-width: 640px) { .cul-match { grid-template-columns: minmax(0, 1fr) minmax(0, 1.3fr); } }
  .cul-col-title { font-size: 12px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-400, 148 169 184)); margin-bottom: 6px; }
  .cul-left { display: grid; gap: 8px; }
  .cul-lrow { padding: 10px 12px; border-radius: 12px; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 15px; line-height: 1.4; color: rgb(var(--d-gray-900, 15 30 41)); transition: background-color .3s; }
  .cul-lrow b { margin-right: 6px; }
  .cul-lrow.r-ok { background: rgb(var(--d-green-50, 240 253 244)); }
  .cul-lrow.r-bad { background: rgb(var(--d-red-50, 254 242 242)); }
  .cul-lrow-fix { margin-top: 4px; font-size: 13px; font-weight: 600; color: rgb(var(--d-green-700, 21 128 61)); }
  .cul-right { list-style: none; margin: 0; padding: 0; display: grid; gap: 7px; }
  .cul-right li { display: flex; gap: 8px; font-size: 15px; line-height: 1.4; color: rgb(var(--d-gray-900, 15 30 41)); }
  .cul-right li span:first-child { flex: none; font-weight: 600; color: rgb(var(--d-gray-600, 72 92 106)); min-width: 1.4em; }
  .cul-right li.is-extra { color: rgb(var(--d-gray-400, 148 169 184)); }
  .cul-answer { margin-top: 18px; display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px 16px; }
  .cul-answer .pin-field { flex: none; width: calc(4 * 42px + 3 * 12px); }
  .cul-answer .pin-boxes { grid-template-columns: repeat(4, minmax(0, 1fr)); }
  .cul-cell { display: flex; flex-direction: column; align-items: center; gap: 4px; }
  .cul-cell .pin-box { width: 100%; transition: border-color .25s, background-color .25s, color .25s; }
  .cul-cell-l { font-size: 12px; font-weight: 600; color: rgb(var(--d-gray-400, 148 169 184)); line-height: 1; }
  .cul-pin-input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; border: 0; padding: 0; font-size: 16px; color: transparent; caret-color: transparent; background: transparent; cursor: text; }
  .cul-answer .pin-box.is-ok { border-color: rgb(var(--d-green-600, 22 163 74)); background: rgb(var(--d-green-50, 240 253 244)); color: rgb(var(--d-green-700, 21 128 61)); }
  .cul-answer .pin-box.is-bad { border-color: rgb(var(--d-red-600, 220 38 38)); background: rgb(var(--d-red-50, 254 242 242)); color: rgb(var(--d-red-700, 185 28 28)); }
  .cul-check-btn { min-height: 44px; padding: 0 28px; }
  @media (max-width: 640px) { .cul-check-btn { width: 100%; } }

  /* Главная: залы и музей. */
  .cul-wallet { flex: none; display: inline-flex; align-items: center; gap: 6px; height: 28px; box-sizing: border-box; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 228 228 231)); border-radius: 999px; padding: 3px 12px 3px 6px; font-size: 14px; color: rgb(var(--d-gray-900, 24 24 27)); white-space: nowrap; }
  .cul-wallet img { width: 18px; height: 18px; }
  .cul-wallet b { font-weight: 600; }
  .cul-halls { display: grid; gap: 8px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  @media (min-width: 768px) { .cul-halls { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
  @media (min-width: 1024px) { .cul-halls { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
  .cul-hall { position: relative; display: block; width: 100%; height: 100%; padding: 10px 12px; border: 0; border-radius: 14px; background: rgb(var(--d-slate-100, 241 244 247)); text-align: left; cursor: pointer; transition: background-color .2s; color: rgb(var(--d-gray-900, 15 30 41)); }
  @media (hover: hover) { button.cul-hall:hover, a.cul-hall:hover { background: rgb(var(--d-slate-200, 226 232 240)); } }
  .cul-hall:disabled { cursor: default; opacity: .55; }
  .cul-hall-t { display: block; font-size: 14px; line-height: 1.25; font-weight: 600; }
  .cul-hall-n { display: block; margin-top: 3px; font-size: 12px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-hall-bar { display: block; height: 4px; margin-top: 7px; border-radius: 2px; background: rgb(var(--d-gray-200, 221 229 236)); overflow: hidden; }
  .cul-hall-bar i { display: block; height: 100%; border-radius: 2px; background: rgb(var(--d-blue-500, 59 130 246)); }
  /* Залы экскурсии — галочки (мультивыбор), запуск — кнопкой под залами. */
  label.cul-hall.is-pickable { cursor: pointer; user-select: none; }
  @media (hover: hover) { label.cul-hall.is-pickable:hover { background: rgb(var(--d-slate-200, 226 232 240)); } }
  label.cul-hall.is-off { cursor: default; opacity: .55; }
  .cul-hall-check { position: absolute; opacity: 0; pointer-events: none; }
  .cul-hall-box { position: absolute; top: 9px; right: 9px; width: 18px; height: 18px; border-radius: 6px; border: 1.5px solid rgb(var(--d-gray-300, 196 207 216)); background: rgb(var(--d-surface, 255 255 255)); }
  .cul-hall:has(.cul-hall-check:checked) { background: rgb(var(--d-blue-50, 239 246 255)); box-shadow: inset 0 0 0 1.5px rgb(var(--d-blue-500, 59 130 246)); }
  .cul-hall-check:checked + .cul-hall-box { border-color: rgb(var(--d-blue-500, 59 130 246)); background: rgb(var(--d-blue-500, 59 130 246)) url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16' fill='none' stroke='white' stroke-width='2.2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M3.5 8.5l3 3 6-7'/%3E%3C/svg%3E") center / 13px no-repeat; }
  .cul-hall-check:focus-visible + .cul-hall-box { outline: 2px solid rgb(var(--d-blue-500, 59 130 246)); outline-offset: 2px; }
  .cul-hall-t { padding-right: 22px; }
  .cul-halls-go { margin-top: 12px; }
  @media (min-width: 768px) { .cul-halls-go { max-width: 320px; } }
  .cul-halls-go .game-btn { width: 100%; }
  .cul-hall.is-active { background: rgb(var(--d-blue-100, 219 234 254)); }

  /* Мой музей: стена с рамками. */
  .cul-wall { display: grid; gap: 18px 14px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
  @media (min-width: 640px) { .cul-wall { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (min-width: 1024px) { .cul-wall { grid-template-columns: repeat(6, minmax(0, 1fr)); } }
  .cul-frame { display: flex; flex-direction: column; gap: 8px; text-align: center; color: rgb(var(--d-gray-900, 15 30 41)); }
  .cul-frame-pic { display: grid; place-items: center; aspect-ratio: 1 / 1; padding: 8px; border-radius: 6px; background: linear-gradient(145deg, #C9A86A, #8C6A32); box-shadow: 0 2px 4px rgba(15, 30, 41, .15), 0 8px 22px rgba(15, 30, 41, .12); transition: transform .2s; }
  .cul-frame-pic > * { width: 100%; height: 100%; border-radius: 2px; }
  /* Квадрат задаёт сама картинка: иначе высокая обложка (музыка, портрет) растягивает рамку вниз. */
  .cul-frame-pic img { height: auto; aspect-ratio: 1 / 1; object-fit: cover; object-position: 50% 25%; /* у портретов голова вверху */ display: block; min-height: 0; }
  .cul-frame-plaque { display: grid; place-items: center; align-content: center; gap: 4px; padding: 6px; background: rgb(var(--d-apple-orange-100, 247 241 227)); color: rgb(var(--d-gray-800, 91 74 43)); font-size: 12px; line-height: 1.25; font-weight: 500; overflow: hidden; }
  .cul-frame-plaque b { font-size: 30px; font-weight: 400; }
  .cul-frame.is-empty .cul-frame-pic { padding: 6px; background: rgb(var(--d-gray-100, 236 241 245)); box-shadow: none; }
  .cul-frame.is-empty .cul-frame-pic > div { display: grid; place-items: center; background: rgb(var(--d-slate-50, 248 250 252)); color: rgb(var(--d-gray-300, 196 210 221)); font-size: 26px; font-weight: 600; }
  @media (hover: hover) { a.cul-frame:hover .cul-frame-pic { transform: translateY(-2px); } }
  .cul-frame-cap { font-size: 13px; line-height: 1.3; font-weight: 500; }
  .cul-frame-sub { display: block; margin-top: 1px; font-size: 12px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }

  /* ── Мини-плеер музыки (Plyr, MIT — public/vendor/plyr, без сборки) ── */
  .cul-player { --plyr-color-main: #fff; --plyr-audio-controls-background: transparent; --plyr-audio-control-color: #fff; --plyr-audio-control-color-hover: #fff; --plyr-audio-control-background-hover: rgba(255, 255, 255, .18); --plyr-range-fill-background: #fff; --plyr-audio-progress-buffered-background: rgba(255, 255, 255, .35); --plyr-range-thumb-background: #fff; --plyr-font-family: inherit; --plyr-font-weight-regular: 500; --plyr-font-weight-bold: 600;
    display: grid; grid-template-columns: minmax(0, 1fr); gap: 10px; min-width: 0; padding: 10px; border-radius: 18px; background: rgb(var(--d-slate-100, 238 243 247)); }
  .cul-player > * { min-width: 0; }
  /* Обложка — квадрат; снизу затемнение, на нём название и управление (белым в обеих темах). */
  .cul-player-cover { position: relative; width: 100%; max-width: 360px; justify-self: center; aspect-ratio: 1; border-radius: 14px; overflow: hidden; background: rgb(var(--d-slate-700, 52 72 86)); display: grid; place-items: center; }
  .cul-player-cover img { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; transition: opacity .2s; }
  .cul-player-cover-ico { font-size: 56px; margin-bottom: 30%; }
  .cul-player-over { position: absolute; left: 0; right: 0; bottom: 0; display: grid; gap: 6px; padding: 48px 12px 8px; background: linear-gradient(to top, rgba(0, 0, 0, .86), rgba(0, 0, 0, .55) 60%, transparent); color: #fff; }
  .cul-player-now { display: grid; gap: 2px; }
  .cul-player-kicker { font-size: 11.5px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: rgba(255, 255, 255, .78); }
  .cul-player-title { font-size: 15px; line-height: 1.3; font-weight: 600; color: #fff; text-shadow: 0 1px 2px rgba(0, 0, 0, .4); }
  .cul-player-row { display: flex; align-items: center; gap: 2px; }
  .cul-player-plyr { flex: 1; min-width: 0; }
  .cul-player .plyr { min-width: 0; } /* у Plyr по умолчанию 200px — на узкой обложке вылезает «вперёд» */
  .cul-player-over > * { min-width: 0; }
  .cul-player-title { overflow-wrap: anywhere; }
  .cul-player .plyr--audio .plyr__controls { padding: 0; color: #fff; }
  .cul-player .plyr__control[data-plyr="play"] { padding: 9px; background: #fff; color: #0f1e29; border-radius: 999px; }
  .cul-player .plyr__control[data-plyr="play"]:hover { background: #fff; color: #0f1e29; transform: scale(1.06); }
  .cul-player-skip { flex: none; display: grid; place-items: center; width: 32px; height: 32px; border-radius: 999px; color: #fff; }
  .cul-player-skip:hover { background: rgba(255, 255, 255, .18); }
  .cul-player-list { display: grid; gap: 2px; margin: 0; padding: 0; list-style: none; }
  .cul-player-list button { width: 100%; padding: 6px 10px; border-radius: 10px; text-align: left; font-size: 13.5px; line-height: 1.35; color: rgb(var(--d-gray-700, 52 72 86)); }
  .cul-player-list button:hover { background: rgb(var(--d-slate-200, 226 232 240)); }
  .cul-player-list button.is-on { background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-800, 30 64 175)); font-weight: 600; }
  .cul-player-credit { font-size: 11.5px; line-height: 1.35; color: rgb(var(--d-gray-500, 101 123 139)); }
  .cul-listen { margin-top: 14px; }
  .cul-listen .cul-player-cover { max-width: 300px; justify-self: start; }
  @media (min-width: 768px) {
    .cul-card--player { grid-template-columns: 280px minmax(0, 1fr); gap: 26px; align-items: start; }
    .cul-card--player .cul-player-cover { max-width: none; }
  }
  /* ── Фильм: табличка с кнопкой и окно с видеоплеером ── */
  .cul-plaque--video { position: relative; overflow: hidden; }
  .cul-plaque-poster { position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: .55; }
  .cul-plaque--video > :not(.cul-plaque-poster) { position: relative; }
  .cul-video-play { display: grid; place-items: center; width: 64px; height: 64px; padding-left: 4px; border-radius: 999px; background: rgb(var(--d-blue-600, 37 99 235)); color: #fff; box-shadow: 0 6px 20px rgba(0, 0, 0, .3); transition: transform .15s; }
  .cul-video-play:hover { transform: scale(1.07); }
  .cul-video-modal { position: fixed; inset: 0; z-index: 60; display: grid; place-items: center; padding: 16px; background: rgba(0, 0, 0, .78); animation: cul-fade .18s ease-out; }
  .cul-video-modal[hidden] { display: none; }
  .cul-video-box { position: relative; width: min(960px, 100%); }
  .cul-video-box .plyr { border-radius: 14px; }
  .cul-video-cap { margin-top: 10px; color: #fff; font-size: 14px; line-height: 1.4; }
  .cul-video-cap small { display: block; opacity: .7; font-size: 12px; }
  .cul-video-tabs { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 10px; }
  .cul-video-tabs button { padding: 6px 12px; border-radius: 999px; background: rgba(255, 255, 255, .14); color: #fff; font-size: 13px; }
  .cul-video-tabs button.is-on { background: #fff; color: #0f1e29; font-weight: 600; }
  .cul-video-close { position: absolute; top: -44px; right: 0; width: 36px; height: 36px; border-radius: 999px; background: rgba(255, 255, 255, .16); color: #fff; font-size: 22px; line-height: 1; }
  @keyframes cul-fade { from { opacity: 0; } }
</style>
<link rel="stylesheet" href="{{ asset('vendor/plyr/plyr.css') }}">
<script src="{{ asset('vendor/plyr/plyr.min.js') }}"></script>
<script>
  // Точки деталей. Компьютер (≥768px) — окно поверх картины: увеличенный фрагмент
  // и подпись, окно не выходит за края картины. Телефон — фрагмент и подпись под
  // картиной. Один делегированный обработчик на документ: карточки подменяет htmx.
  if (!window.__culSpots) {
    window.__culSpots = true;
    var ZOOM = 2.5;
    var wide = function () { return window.matchMedia('(min-width: 768px)').matches; };

    // Фон-фрагмент: картинка в ZOOM раз, точка — в центре окошка (у краёв — упор).
    var paintZoom = function (el, img, xp, yp) {
      var W = img.clientWidth, H = img.clientHeight, w = el.clientWidth, h = el.clientHeight;
      var x = xp / 100 * W * ZOOM, y = yp / 100 * H * ZOOM;
      var px = Math.min(0, Math.max(w - W * ZOOM, w / 2 - x));
      var py = Math.min(0, Math.max(h - H * ZOOM, h / 2 - y));
      el.style.backgroundImage = 'url("' + img.currentSrc + '")';
      el.style.backgroundSize = (W * ZOOM) + 'px ' + (H * ZOOM) + 'px';
      el.style.backgroundPosition = px + 'px ' + py + 'px';
    };

    var closeAll = function (root) {
      (root || document).querySelectorAll('.cul-spot.is-on').forEach(function (s) { s.classList.remove('is-on'); });
      (root || document).querySelectorAll('[data-spot-pop]').forEach(function (p) {
        if (p.hidden || p.classList.contains('is-leaving')) return;
        p.classList.add('is-leaving');
        p._leave = setTimeout(function () { p.hidden = true; p.classList.remove('is-leaving'); }, 140);
      });
      (root || document).querySelectorAll('[data-spot-cap]').forEach(function (cap) {
        cap.querySelectorAll('[data-spot-text], [data-spot-zoom]').forEach(function (t) { t.hidden = true; });
        cap.querySelector('.cul-spot-hint').hidden = false;
      });
    };

    var SEEN = 'cul-spots-seen';
    try { if (localStorage.getItem(SEEN)) document.documentElement.classList.add(SEEN); } catch (e) {}
    var OFF = 'cul-spots-off';
    try { if (localStorage.getItem(OFF)) document.documentElement.classList.add(OFF); } catch (e) {}
    var markSeen = function () {
      document.documentElement.classList.add(SEEN);
      try { localStorage.setItem(SEEN, '1'); } catch (e) {}
    };

    var open = function (spot) {
      var frame = spot.closest('.cul-pic-frame');
      var media = frame.closest('.cul-card-media') || frame.parentNode.parentNode;
      var img = frame.querySelector('img');
      var cap = media.querySelector('[data-spot-cap]');
      var n = spot.getAttribute('data-spot');
      var xp = parseFloat(spot.getAttribute('data-x')), yp = parseFloat(spot.getAttribute('data-y'));
      // Фрагмент — по центру детали (лицо), а не по кружку: кружок стоит ниже, чтобы не закрывать лицо.
      var fx = parseFloat(spot.getAttribute('data-fx')), fy = parseFloat(spot.getAttribute('data-fy'));
      var text = cap.querySelector('[data-spot-text="' + n + '"]');
      closeAll(media);
      markSeen();
      spot.classList.add('is-on');

      if (!wide()) {
        var cz = cap.querySelector('[data-spot-zoom]');
        cap.querySelector('.cul-spot-hint').hidden = true;
        cz.hidden = false; text.hidden = false;
        paintZoom(cz, img, fx, fy);
        return;
      }

      var pop = frame.querySelector('[data-spot-pop]');
      var W = img.clientWidth, H = img.clientHeight, pad = 8;
      pop.querySelector('[data-spot-body]').innerHTML = text.innerHTML;
      pop.style.width = Math.min(300, W - 2 * pad) + 'px';
      pop.style.maxHeight = (H - 2 * pad) + 'px';
      var zoom = pop.querySelector('[data-spot-zoom]');
      zoom.style.height = Math.max(70, Math.min(140, H * 0.35)) + 'px';
      // Окно могло как раз уходить (или было открыто у другой точки) — проиграть появление заново.
      clearTimeout(pop._leave);
      pop.classList.remove('is-leaving');
      pop.hidden = false;
      pop.style.animation = 'none'; void pop.offsetWidth; pop.style.animation = '';
      paintZoom(zoom, img, fx, fy);
      // Сбоку от точки, где хватает места; на узкой картине — над точкой или под
      // ней (чтобы окно не закрыло саму точку); потом — упор в края картины.
      // Кружок (24px) стоит под деталью или, у нижнего края, над ней — окно над/под
      // точкой отступает на всю его высоту.
      var up = spot.classList.contains('cul-spot--up');
      var pw = pop.offsetWidth, ph = pop.offsetHeight, x = xp / 100 * W, y = yp / 100 * H, gap = 22;
      var gapDown = up ? gap : gap + 28, gapUp = up ? gap + 28 : gap;
      var left, top;
      if (x + gap + pw <= W - pad || x - gap - pw >= pad) {
        left = x + gap + pw <= W - pad ? x + gap : x - gap - pw;
        top = y - ph / 2;
      } else {
        left = x - pw / 2;
        top = y + gapDown + ph <= H - pad || y - gapUp - ph < pad && H - y > y ? y + gapDown : y - gapUp - ph;
      }
      left = Math.max(pad, Math.min(W - pw - pad, left));
      top = Math.max(pad, Math.min(H - ph - pad, top));
      pop.style.left = left + 'px';
      pop.style.top = top + 'px';
    };

    document.addEventListener('click', function (e) {
      var toggle = e.target.closest('[data-spots-toggle]');
      if (toggle) {
        closeAll();
        var off = document.documentElement.classList.toggle(OFF);
        try { off ? localStorage.setItem(OFF, '1') : localStorage.removeItem(OFF); } catch (e) {}
        return;
      }
      var spot = e.target.closest('.cul-spot');
      if (spot) {
        // Компьютер с мышью: окно уже открыто наведением — нажатие его не закрывает.
        if (hoverable() && wide()) { if (!spot.classList.contains('is-on')) open(spot); return; }
        if (spot.classList.contains('is-on')) closeAll(); else open(spot);
        return;
      }
      if (e.target.closest('[data-spot-close]') || !e.target.closest('[data-spot-pop], [data-spot-cap]')) {
        if (document.querySelector('.cul-spot.is-on')) closeAll();
      }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeAll(); });

    // Компьютер с мышью: деталь открывается наведением на цифру. Уходя с цифры,
    // можно перейти мышью в само окно — оно не закроется, пока курсор в нём.
    var hoverable = function () { return window.matchMedia('(hover: hover) and (pointer: fine)').matches; };
    var hideTimer = null;
    document.addEventListener('mouseover', function (e) {
      if (!hoverable() || !wide()) return;
      var spot = e.target.closest('.cul-spot');
      if (spot || e.target.closest('[data-spot-pop]')) { clearTimeout(hideTimer); }
      if (spot && !spot.classList.contains('is-on')) open(spot);
    });
    document.addEventListener('mouseout', function (e) {
      if (!hoverable() || !wide()) return;
      var from = e.target.closest('.cul-spot, [data-spot-pop]');
      if (!from || (e.relatedTarget && from.contains(e.relatedTarget))) return;
      clearTimeout(hideTimer);
      hideTimer = setTimeout(function () { closeAll(); }, 250);
    });
    // Только при смене ширины: на телефоне resize бывает и при прокрутке (прячется адресная строка).
    var lastW = window.innerWidth;
    window.addEventListener('resize', function () {
      if (window.innerWidth !== lastW) { lastW = window.innerWidth; closeAll(); }
    });
  }

  // ── Мини-плеер музыки и окно видео (Plyr). Карточки приходят и через HTMX —
  // поэтому инициализация по htmx:load, а при уходе со страницы шага всё ставится на паузу.
  (function () {
    if (window.__culPlayers) return; window.__culPlayers = true;
    var PLYR = { iconUrl: '{{ asset('vendor/plyr/plyr.svg') }}', blankVideo: '', i18n: { play: 'Слушать', pause: 'Пауза', mute: 'Без звука', unmute: 'Со звуком', volume: 'Громкость', currentTime: 'Сейчас', duration: 'Длительность', seek: 'Перемотка', settings: 'Настройки', speed: 'Скорость', normal: 'Обычная', enterFullscreen: 'Во весь экран', exitFullscreen: 'Свернуть' } };
    var players = [];
    var setupAudio = function (el) {
      if (el.__plyr || !window.Plyr) return;
      var tracks = JSON.parse(el.getAttribute('data-tracks') || '[]'), cur = 0;
      var p = new Plyr(el.querySelector('audio'), Object.assign({ controls: ['play', 'progress', 'current-time'] }, PLYR));
      el.__plyr = p; players.push(p);
      var cover = el.querySelector('[data-player-cover]');
      var show = function (n, autoplay) {
        cur = (n + tracks.length) % tracks.length; var t = tracks[cur];
        p.source = { type: 'audio', sources: [{ src: t.url, type: 'audio/mpeg' }] };
        el.querySelector('[data-player-title]').textContent = t.label;
        el.querySelector('[data-player-credit]').textContent = [t.credit, t.cover_credit].filter(Boolean).join(' · ');
        var pos = el.querySelector('[data-player-pos]'); if (pos) pos.textContent = cur + 1;
        if (cover && t.cover) cover.src = t.cover;
        el.querySelectorAll('[data-player-track]').forEach(function (b) { b.classList.toggle('is-on', +b.getAttribute('data-player-track') === cur); });
        if (autoplay) setTimeout(function () { p.play(); }, 50);
      };
      el.addEventListener('click', function (e) {
        var b = e.target.closest('[data-player-prev], [data-player-next], [data-player-track]'); if (!b) return;
        if (b.hasAttribute('data-player-prev')) show(cur - 1, true);
        else if (b.hasAttribute('data-player-next')) show(cur + 1, true);
        else show(+b.getAttribute('data-player-track'), true);
      });
      // Один звук за раз: запустили этот — остальные на паузу.
      p.on('play', function () { players.forEach(function (o) { if (o !== p) o.pause(); }); });
    };

    var modal = null, vplayer = null;
    var openVideo = function (videos) {
      if (!modal) {
        modal = document.createElement('div'); modal.className = 'cul-video-modal'; modal.hidden = true;
        modal.innerHTML = '<div class="cul-video-box"><button type="button" class="cul-video-close" aria-label="Закрыть">×</button><video playsinline controls></video><div class="cul-video-cap"></div><div class="cul-video-tabs"></div></div>';
        document.body.appendChild(modal);
        vplayer = new Plyr(modal.querySelector('video'), Object.assign({ controls: ['play-large', 'play', 'progress', 'current-time', 'mute', 'volume', 'fullscreen'] }, PLYR));
        modal.addEventListener('click', function (e) {
          if (e.target === modal || e.target.closest('.cul-video-close')) closeVideo();
          var tab = e.target.closest('[data-video-n]'); if (tab) play(+tab.getAttribute('data-video-n'));
        });
      }
      var list = videos;
      var play = function (n) {
        var v = list[n];
        vplayer.source = { type: 'video', sources: [{ src: v.url, type: 'video/mp4' }], poster: v.poster || '' };
        modal.querySelector('.cul-video-cap').innerHTML = '';
        var cap = modal.querySelector('.cul-video-cap'); cap.textContent = v.label;
        if (v.credit) { var sm = document.createElement('small'); sm.textContent = v.credit; cap.appendChild(sm); }
        modal.querySelectorAll('[data-video-n]').forEach(function (b) { b.classList.toggle('is-on', +b.getAttribute('data-video-n') === n); });
        setTimeout(function () { vplayer.play(); }, 50);
      };
      var tabs = modal.querySelector('.cul-video-tabs'); tabs.innerHTML = '';
      if (list.length > 1) list.forEach(function (v, n) { var b = document.createElement('button'); b.type = 'button'; b.setAttribute('data-video-n', n); b.textContent = (n + 1) + '. ' + v.label; tabs.appendChild(b); });
      players.forEach(function (o) { o.pause(); });
      modal.hidden = false; play(0);
    };
    var closeVideo = function () { if (!modal) return; vplayer.pause(); modal.hidden = true; };

    document.addEventListener('click', function (e) {
      var b = e.target.closest('[data-cul-video]');
      if (b) openVideo(JSON.parse(b.getAttribute('data-cul-video')));
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape') closeVideo(); });
    var init = function (root) { (root || document).querySelectorAll('[data-cul-player]').forEach(setupAudio); };
    document.addEventListener('DOMContentLoaded', function () { init(); });
    document.addEventListener('htmx:load', function (e) { init(e.detail && e.detail.elt); });
    document.addEventListener('htmx:beforeSwap', function () {
      players = players.filter(function (p) { if (document.body.contains(p.elements.container)) { p.pause(); return true; } p.destroy(); return false; });
    });
    init();
  })();
</script>
