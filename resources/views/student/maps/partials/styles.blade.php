{{-- Стили тренажёра карт (.mp-*). Свои, не Tailwind (новые классы требовали
     бы пересборки CSS). Цвета — через переменные тёмной темы
     (rgb(var(--d-…, дневной))). Внутри карточек — заливки без обводок. --}}
<style>
  .mp-wrap { max-width: 1100px; margin: 0 auto; padding: 24px 16px 48px; }
  .mp-head { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
  .mp-h1 { font-size: 28px; font-weight: 500; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-wallet { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border-radius: 999px; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 14px; color: rgb(var(--d-gray-700, 55 65 81)); }
  .mp-wallet img { width: 20px; height: 20px; }
  .mp-wallet b { font-weight: 600; }
  .mp-panel { padding: 18px; border-radius: 20px; background: rgb(var(--d-surface, 255 255 255) / .78); box-shadow: 0 1px 3px rgba(15, 30, 41, .08); -webkit-backdrop-filter: blur(2px); backdrop-filter: blur(2px); }
  .mp-muted { color: rgb(var(--d-gray-500, 101 123 139)); font-size: 14px; }
  .mp-title { font-size: 18px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-emoji { font-size: 34px; line-height: 1; }

  /* Эпохи. */
  .mp-epochs { display: flex; gap: 8px; overflow-x: auto; padding: 2px 2px 8px; margin: 18px 0 6px; scrollbar-width: thin; }
  .mp-epoch { flex: none; display: flex; flex-direction: column; align-items: flex-start; gap: 2px; padding: 10px 14px; border-radius: 16px; background: rgb(var(--d-slate-100, 241 244 247)); color: rgb(var(--d-gray-800, 31 41 55)); font-size: 14px; font-weight: 500; transition: background .15s; }
  .mp-epoch:hover { background: rgb(var(--d-slate-200, 226 232 240)); }
  .mp-epoch small { font-size: 12px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-epoch.is-on { background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); }

  /* Уровни и плитки карт. */
  .mp-level { margin-top: 22px; }
  .mp-level-head { display: flex; flex-wrap: wrap; align-items: baseline; gap: 4px 12px; margin-bottom: 10px; }
  .mp-level-head h2 { font-size: 18px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 12px; }
  .mp-tile { position: relative; display: flex; flex-direction: column; gap: 8px; padding: 10px; border-radius: 18px; background: rgb(var(--d-surface, 255 255 255) / .85); box-shadow: 0 1px 3px rgba(15, 30, 41, .08); transition: transform .15s, box-shadow .15s; color: inherit; }
  .mp-tile:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(15, 30, 41, .12); }
  .mp-tile.is-locked { opacity: .55; }
  .mp-thumb { height: 140px; border-radius: 12px; background: rgb(var(--d-slate-100, 241 244 247)); display: grid; place-items: center; overflow: hidden; }
  .mp-thumb img { max-width: 100%; max-height: 140px; object-fit: contain; }
  .mp-tile.is-locked .mp-thumb img { filter: grayscale(1) blur(1px); }
  .mp-tile-title { font-size: 15px; font-weight: 600; line-height: 1.3; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-tile-date { font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-status { display: flex; align-items: center; justify-content: space-between; gap: 8px; font-size: 13px; color: rgb(var(--d-gray-600, 75 85 99)); }
  .mp-chip { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 999px; font-size: 12.5px; font-weight: 500; background: rgb(var(--d-slate-100, 241 244 247)); color: rgb(var(--d-gray-600, 75 85 99)); }
  .mp-chip--go { background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); }
  .mp-chip--done { background: rgb(var(--d-emerald-50, 236 253 245)); color: rgb(var(--d-emerald-700, 4 120 87)); }
  .mp-dots { display: inline-flex; gap: 3px; }
  .mp-dots i { width: 8px; height: 8px; border-radius: 999px; background: rgb(var(--d-slate-200, 226 232 240)); }
  .mp-dots i.on { background: rgb(var(--d-blue-500, 59 130 246)); }
  .mp-badge-src { position: absolute; top: 14px; right: 14px; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; background: rgba(0, 0, 0, .55); color: #fff; }

  .mp-btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 20px; border-radius: 14px; font-size: 15px; font-weight: 600; background: rgb(var(--d-blue-600, 37 99 235)); color: #fff; transition: background .15s, transform .1s; }
  .mp-btn:hover { background: rgb(var(--d-blue-700, 29 78 216)); }
  .mp-btn:active { transform: scale(.98); }
  .mp-btn--ghost { background: rgb(var(--d-slate-100, 241 244 247)); color: rgb(var(--d-gray-800, 31 41 55)); }
  .mp-btn--ghost:hover { background: rgb(var(--d-slate-200, 226 232 240)); }
  .mp-btn[disabled] { opacity: .5; pointer-events: none; }

  /* Сегодня. */
  .mp-today { display: grid; gap: 14px; grid-template-columns: auto 1fr; align-items: center; }
  .mp-due { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; }
  .mp-due a { display: inline-flex; align-items: center; gap: 8px; padding: 8px 12px; border-radius: 14px; background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-800, 30 64 175)); font-size: 14px; font-weight: 500; }
  .mp-due a:hover { background: rgb(var(--d-blue-100, 219 234 254)); }

  /* Карта с точками. */
  .mp-map { position: relative; display: block; width: fit-content; max-width: 100%; margin: 0 auto; line-height: 0; border-radius: 14px; overflow: hidden; background: #fff; }
  .mp-map img { display: block; max-width: 100%; max-height: var(--mh, 72vh); width: auto; height: auto; user-select: none; -webkit-user-drag: none; }
  .mp-spot { position: absolute; transform: translate(-50%, -50%); width: var(--sd, 6%); min-width: 22px; aspect-ratio: 1; height: auto; border-radius: 999px; border: 3px solid transparent; background: transparent; cursor: pointer; transition: border-color .15s, box-shadow .15s; }
  .mp-map.is-tap .mp-spot:hover { border-color: rgb(var(--d-blue-500, 59 130 246) / .6); }
  .mp-spot.is-on { border-color: rgb(var(--d-amber-500, 245 158 11)); box-shadow: 0 0 0 4px rgb(245 158 11 / .35); animation: mp-pulse 1.6s ease-in-out infinite; }
  .mp-spot.is-ok { border-color: rgb(var(--d-emerald-500, 16 185 129)); box-shadow: 0 0 0 4px rgb(16 185 129 / .3); }
  .mp-spot.is-bad { border-color: rgb(var(--d-red-500, 239 68 68)); box-shadow: 0 0 0 4px rgb(239 68 68 / .3); }
  .mp-spot-tag { position: absolute; left: 50%; top: 100%; transform: translate(-50%, 4px); white-space: nowrap; padding: 3px 8px; border-radius: 8px; background: rgba(15, 23, 42, .82); color: #fff; font-size: 12.5px; line-height: 1.3; pointer-events: none; }
  @keyframes mp-pulse { 0%, 100% { box-shadow: 0 0 0 3px rgb(245 158 11 / .45); } 50% { box-shadow: 0 0 0 9px rgb(245 158 11 / 0); } }
  @media (prefers-reduced-motion: reduce) { .mp-spot.is-on { animation: none; } }
  /* Объект из «Запомнить», который не под цифрой, — рамка вокруг подписи на карте. */
  .mp-mark { position: absolute; border-radius: 8px; border: 3px solid rgb(var(--d-amber-500, 245 158 11)); box-shadow: 0 0 0 3px rgb(245 158 11 / .3); pointer-events: none; animation: mp-pulse 1.6s ease-in-out infinite; }
  @media (prefers-reduced-motion: reduce) { .mp-mark { animation: none; } }
  /* Пояснение к цифре: на телефоне — в подсказке под картой, на ПК — в легенде справа под подписью. */
  .mp-li-note { display: none; margin-top: 4px; font-size: 13.5px; line-height: 1.4; color: rgb(var(--d-gray-600, 75 85 99)); }
  .mp-list li.is-on .mp-li-note { display: block; }
  .mp-list li > span:last-child { min-width: 0; }
  .mp-rem-note { display: block; margin-top: 3px; font-size: 13.5px; line-height: 1.4; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-split { display: grid; gap: 14px; }
  @media (min-width: 901px) {
    .mp-split { grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); align-items: start; }
    .mp-split .mp-tour-cap { display: none; }
  }
  @media (max-width: 900px) { .mp-li-note { display: none !important; } }
  @media (min-width: 901px) { #mp-atlas-cap { display: none !important; } }
  /* Автопереход — полоска, как в тренажёре терминов. */
  .mp-next { margin-top: 14px; }
  .mp-next-row { display: flex; align-items: center; justify-content: space-between; gap: 12px; font-size: 12.5px; color: rgb(var(--d-gray-400, 156 163 175)); }
  .mp-next-row button { font-size: 14px; color: rgb(var(--d-blue-600, 37 99 235)); }
  .mp-next-row button:hover { text-decoration: underline; }
  .mp-next-track { margin-top: 6px; height: 4px; border-radius: 999px; background: rgb(var(--d-slate-100, 241 244 247)); overflow: hidden; }
  .mp-next-track i { display: block; height: 100%; width: 0; border-radius: 999px; background: rgb(52 211 153); }

  /* Карточка карты. */
  .mp-card { display: grid; gap: 18px; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr); align-items: start; }
  @media (max-width: 900px) { .mp-card { grid-template-columns: 1fr; } }
  @media (min-width: 901px) { .mp-card > .mp-panel:first-child { position: sticky; top: 12px; } }
  .mp-list { display: grid; gap: 6px; margin: 0; padding: 0; list-style: none; }
  .mp-list li { display: flex; gap: 10px; align-items: baseline; padding: 8px 12px; border-radius: 12px; background: rgb(var(--d-slate-50, 248 250 252)); font-size: 15px; line-height: 1.4; color: rgb(var(--d-gray-800, 31 41 55)); cursor: default; }
  .mp-list li[data-key] { cursor: pointer; }
  .mp-list li[data-key]:hover, .mp-list li.is-on { background: rgb(var(--d-amber-50, 255 251 235)); }
  .mp-key { flex: none; min-width: 26px; height: 26px; padding: 0 6px; border-radius: 999px; display: inline-grid; place-items: center; font-size: 13px; font-weight: 600; background: rgb(var(--d-slate-200, 226 232 240)); color: rgb(var(--d-gray-700, 55 65 81)); }
  .mp-sub { margin: 16px 0 8px; font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-path { display: grid; grid-template-columns: repeat(5, 1fr); gap: 6px; }
  .mp-step { padding: 8px 6px; border-radius: 12px; background: rgb(var(--d-slate-100, 241 244 247)); text-align: center; font-size: 12px; line-height: 1.25; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-step b { display: block; font-size: 16px; font-weight: 600; }
  .mp-step.is-done { background: rgb(var(--d-emerald-50, 236 253 245)); color: rgb(var(--d-emerald-700, 4 120 87)); }
  .mp-step.is-next { background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-700, 29 78 216)); }
  .mp-variants { display: flex; gap: 8px; flex-wrap: wrap; }
  .mp-variants a { display: block; width: 96px; height: 96px; border-radius: 10px; background: #fff center / contain no-repeat; box-shadow: 0 1px 3px rgba(15, 30, 41, .12); }

  /* Экран этапа. */
  .mp-run { max-width: 1100px; margin: 0 auto; padding: 16px 16px 40px; }
  .mp-run-top { display: flex; align-items: center; gap: 12px; margin-bottom: 12px; }
  .mp-bar { flex: 1; height: 8px; border-radius: 999px; background: rgb(var(--d-slate-200, 226 232 240)); overflow: hidden; }
  .mp-bar i { display: block; height: 100%; width: 0; border-radius: 999px; background: rgb(var(--d-blue-500, 59 130 246)); transition: width .3s; }
  .mp-q--big { font-size: 24px; }
  .mp-q { font-size: 19px; font-weight: 600; line-height: 1.35; margin: 4px 0 12px; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-q-sub { margin: -6px 0 12px; font-size: 14px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-opts { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 8px; margin-top: 18px; }
  .mp-opts-cap { margin-top: 18px; font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .mp-opts-cap + .mp-opts { margin-top: 8px; }
  .mp-opt { padding: 12px 14px; border-radius: 14px; background: rgb(var(--d-slate-100, 241 244 247)); text-align: left; font-size: 15px; line-height: 1.35; color: rgb(var(--d-gray-900, 15 30 41)); transition: background .15s; }
  .mp-opt:hover { background: rgb(var(--d-slate-200, 226 232 240)); }
  .mp-opt.is-ok { background: rgb(var(--d-emerald-100, 209 250 229)); }
  .mp-opt.is-bad { background: rgb(var(--d-red-100, 254 226 226)); }
  .mp-opts.is-done .mp-opt { pointer-events: none; }
  .mp-input { width: 100%; padding: 12px 14px; border-radius: 14px; border: 0; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 16px; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-input:focus { outline: 2px solid rgb(var(--d-blue-400, 96 165 250)); }
  .mp-fb { margin-top: 12px; padding: 12px 14px; border-radius: 14px; font-size: 15px; line-height: 1.45; }
  .mp-fb--ok { background: rgb(var(--d-emerald-50, 236 253 245)); color: rgb(var(--d-emerald-800, 6 95 70)); }
  .mp-fb--bad { background: rgb(var(--d-red-50, 254 242 242)); color: rgb(var(--d-red-800, 153 27 27)); }
  .mp-fb small { display: block; margin-top: 6px; color: rgb(var(--d-gray-600, 75 85 99)); white-space: pre-line; }
  .mp-actions { display: flex; flex-wrap: wrap; gap: 8px; justify-content: flex-end; margin-top: 16px; }
  .mp-chips { display: flex; flex-wrap: wrap; gap: 8px; margin: 10px 0; }
  .mp-chips button { padding: 8px 12px; border-radius: 12px; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 14px; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-chips button.is-on { background: rgb(var(--d-amber-100, 254 243 199)); }
  .mp-chips button.is-done { background: rgb(var(--d-emerald-100, 209 250 229)); pointer-events: none; }
  .mp-chips button.is-done.is-miss { background: rgb(var(--d-amber-50, 255 251 235)); }
  .mp-tour-cap { margin-top: 12px; padding: 12px 14px; border-radius: 14px; background: rgb(var(--d-amber-50, 255 251 235)); font-size: 16px; line-height: 1.45; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-tour-cap b { font-weight: 600; }
  .mp-tour-cap .mp-key { margin-right: 6px; background: rgb(var(--d-amber-200, 253 230 138)); }
  .mp-note { display: block; margin-top: 6px; font-size: 14px; color: rgb(var(--d-gray-600, 75 85 99)); }
  .mp-legend { margin-top: 10px; }
  .mp-legend li { padding: 6px 10px; font-size: 14px; }
  .mp-fact { margin-bottom: 12px; padding: 14px 16px; border-radius: 14px; background: rgb(var(--d-amber-50, 255 251 235)); font-size: 17px; line-height: 1.45; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-fact b { font-weight: 600; }
  .mp-fact p { margin-top: 6px; font-size: 15px; color: rgb(var(--d-gray-700, 55 65 81)); }
  .mp-pics { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 10px; }
  .mp-pics button { padding: 6px; border-radius: 14px; background: rgb(var(--d-slate-100, 241 244 247)); }
  .mp-pics button img { width: 100%; height: 220px; object-fit: contain; background: #fff; border-radius: 10px; }
  .mp-pics button.is-ok { background: rgb(var(--d-emerald-200, 167 243 208)); }
  .mp-pics button.is-bad { background: rgb(var(--d-red-200, 254 202 202)); }
  .mp-task-text { white-space: pre-line; font-size: 16px; line-height: 1.5; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-task-imgs { display: grid; gap: 10px; margin: 10px 0; }
  .mp-task-imgs img { max-width: 100%; max-height: 70vh; margin: 0 auto; border-radius: 12px; background: #fff; }
  .mp-result { text-align: center; padding: 18px 0; }
  .mp-ring { --p: 0; width: 140px; height: 140px; margin: 0 auto 12px; border-radius: 999px; display: grid; place-items: center; background: conic-gradient(rgb(var(--d-blue-500, 59 130 246)) calc(var(--p) * 1%), rgb(var(--d-slate-200, 226 232 240)) 0); }
  .mp-ring span { width: 112px; height: 112px; border-radius: 999px; display: grid; place-items: center; background: rgb(var(--d-surface, 255 255 255)); font-size: 28px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .mp-fade { animation: mp-in .25s ease-out; }
  @keyframes mp-in { from { opacity: 0; transform: translateY(8px); } to { opacity: 1; transform: none; } }
  @media (prefers-reduced-motion: reduce) { .mp-fade { animation: none; } }
</style>
