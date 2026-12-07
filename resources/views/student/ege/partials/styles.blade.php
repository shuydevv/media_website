{{-- Общие стили станции «Задания» (.eg*). Свои, не Tailwind: не зависят
     от пересборки CSS. Визуальный язык — как у «Верных суждений». --}}
<style>
  .eg-page { max-width: 760px; margin: 0 auto; padding: 24px 16px 40px; }
  .eg-h1 { font-size: 26px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); margin: 0 0 14px; }
  .eg-card { padding: 18px; border-radius: 20px; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 220 234 243)); box-shadow: 0 1px 2px rgba(11, 102, 162, .05), 0 4px 16px rgba(11, 102, 162, .06); }
  .eg-card + .eg-card { margin-top: 14px; }
  .eg-card-title { font-size: 19px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .eg-muted { color: rgb(var(--d-gray-500, 101 123 139)); font-size: 14px; }
  .eg-notice { margin-bottom: 14px; padding: 12px 14px; border-radius: 14px; border: 1px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-slate-50, 248 250 252)); font-size: 14px; color: rgb(var(--d-gray-700, 52 72 86)); }
  .eg-error { margin-top: 8px; font-size: 14px; color: rgb(var(--d-rose-600, 225 29 72)); }

  /* Вид кнопок — «игровой», общий для тренажёров: partials/game-buttons. */
  .eg-btn-big { width: 100%; min-height: 54px; font-size: 17px; }
  @media (hover: hover) {
  }
  .eg-row { display: flex; flex-wrap: wrap; gap: 8px; }
  @media (min-width: 640px) { .eg-row-desk { flex-wrap: nowrap; } .eg-row-desk > * { flex: 1; } }

  /* Корм сегодня — как .stc в «Верных суждениях» */
  .egc { position: relative; display: flex; align-items: center; gap: 12px; margin-bottom: 14px; padding: 12px 14px; border-radius: 18px; border: 1px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-surface, 255 255 255)); box-shadow: 0 1px 2px rgba(11, 102, 162, .05), 0 4px 16px rgba(11, 102, 162, .06); }
  .egc-text { flex: 1; min-width: 0; line-height: 1.3; }
  .egc-text b { display: block; font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .egc-text span { font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .egc-wallet { flex: none; display: inline-flex; align-items: center; gap: 6px; height: 28px; box-sizing: border-box; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 220 234 243)); border-radius: 999px; padding: 3px 12px 3px 6px; font-size: 14px; color: rgb(var(--d-gray-900, 15 30 41)); white-space: nowrap; }
  .egc-wallet img { width: 18px; height: 18px; }
  /* Слоты, как в «Верных суждениях»: с кормом — раунд (отправка) ещё есть, ✓ — использован. */
  /* Слоты чуть внахлёст — белое кольцо отделяет соседей. */
  .egc-slots { display: flex; flex: none; }
  .egc-slot { width: 40px; height: 40px; border-radius: 13px; display: grid; place-items: center; box-shadow: 0 0 0 2px #fff; }
  .egc-slot + .egc-slot { margin-left: -9px; }
  .egc-slot.is-free { background: rgb(var(--d-blue-50, 239 246 255)); box-shadow: 0 0 0 2px #fff, inset 0 0 0 1.5px rgb(var(--d-blue-200, 191 219 254)); }
  .egc-slot.is-free img { width: 26px; height: 26px; }
  .egc-slot.is-used { background: rgb(var(--d-gray-100, 241 246 249)); color: rgb(var(--d-gray-400, 148 169 184)); font-size: 18px; font-weight: 600; }
  .egc-earned { display: inline-flex; align-items: center; gap: 3px; }
  .egc-earned b { display: inline !important; color: rgb(var(--d-green-700, 21 128 61)); font-size: 13px !important; }
  .egc-earned img { width: 16px; height: 16px; }
  /* Телефон: сверху текст и «?», снизу слоты и баланс — в одну строку. */
  @media (max-width: 560px) {
    .egc { display: grid; grid-template-columns: 1fr auto auto; grid-template-areas: "text text text" "slots help wallet"; column-gap: 8px; row-gap: 10px; }
    .egc-text { grid-area: text; }
    .egc-help { grid-area: help; align-self: center; width: 26px; height: 26px; }
    .egc-slots { grid-area: slots; align-self: center; }
    .egc-slot + .egc-slot { margin-left: -7px; }
    .egc-wallet { grid-area: wallet; align-self: center; }
    .egc-slot { width: 28px; height: 28px; border-radius: 9px; font-size: 15px; }
    .egc-slot.is-free img { width: 19px; height: 19px; }
  }
  .egc-help { flex: none; width: 28px; height: 28px; border-radius: 99px; border: 1px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-surface, 255 255 255)); color: rgb(var(--d-gray-500, 101 123 139)); font-size: 13px; font-weight: 600; cursor: pointer; }
  .egc-tiers { position: absolute; z-index: 20; top: calc(100% + 6px); right: 0; width: 250px; padding: 12px 14px; border-radius: 14px; border: 1px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-surface, 255 255 255)); box-shadow: 0 10px 30px rgba(15, 23, 42, .12); font-size: 14px; color: rgb(var(--d-gray-700, 52 72 86)); }
  .egc-tiers div { display: flex; justify-content: space-between; padding: 3px 0; }
  .egc-tiers p { margin: 6px 0 0; padding-top: 8px; border-top: 1px solid rgb(var(--d-slate-200, 226 238 246)); font-size: 12px; color: rgb(var(--d-gray-500, 101 123 139)); }

  /* Продолжить / Повторить */
  .eg-action { display: flex; align-items: center; gap: 12px; margin-bottom: 14px; padding: 12px 12px 12px 16px; border-radius: 18px; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-blue-200, 191 219 254)); box-shadow: 0 4px 16px rgba(37, 99, 235, .08); }
  .eg-action-text { flex: 1; min-width: 0; line-height: 1.3; }
  .eg-action-text b { display: block; font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); }
  .eg-action-text span { display: block; font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }

  /* Части */
  .eg-tabs { display: flex; gap: 4px; padding: 4px; margin-bottom: 14px; border-radius: 14px; background: rgb(var(--d-gray-100, 241 246 249)); }
  .eg-tab { flex: 1; text-align: center; padding: 9px 0; border-radius: 10px; font-size: 15px; font-weight: 600; color: rgb(var(--d-gray-600, 72 92 106)); text-decoration: none; }
  .eg-tab.is-on { background: rgb(var(--d-surface, 255 255 255)); color: rgb(var(--d-gray-900, 15 30 41)); box-shadow: 0 1px 3px rgba(0, 0, 0, .08); }
  /* «Часть 1» и диапазон номеров — разные вещи: диапазон отдельной плашкой. */
  .eg-tab small { display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 99px; background: rgb(var(--d-gray-200, 225 233 239)); color: rgb(var(--d-gray-600, 72 92 106)); font-size: 12px; font-weight: 600; vertical-align: 1px; }
  .eg-tab.is-on small { background: rgb(var(--d-indigo-50, 234 243 253)); color: rgb(var(--d-blue-700, 29 78 216)); }

  /* Плитки номеров */
  /* Плитки номеров: телефон — 2 в ряд, шире — 3, ПК — 5. */
  .eg-nums { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; margin-top: 14px; }
  @media (min-width: 480px) { .eg-nums { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
  @media (min-width: 640px) { .eg-nums { grid-template-columns: repeat(5, minmax(0, 1fr)); } }
  .eg-num { position: relative; display: flex; flex-direction: column; align-items: flex-start; min-height: 78px; padding: 10px 10px 10px 12px; border-radius: 14px; border: 1.5px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-surface, 255 255 255)); cursor: pointer; user-select: none; text-align: left; }
  .eg-num input { position: absolute; opacity: 0; pointer-events: none; }
  .eg-num-n { display: inline-flex; align-items: center; gap: 4px; font-size: 24px; font-weight: 500; line-height: 1; color: rgb(var(--d-gray-900, 15 30 41)); }
  /* Эмодзи не перекрасить — делаем ярче фильтром. */
  .eg-num-b { display: block; width: 100%; margin-top: 3px; font-size: 12px; line-height: 1.25; color: rgb(var(--d-gray-500, 101 123 139)); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .eg-num-star { font-size: 16px; filter: saturate(1.8) brightness(1.08); }
  /* Плитка: номер → название (главное) → блок одной строкой → «Решено» (бледнее всего). */
  .eg-num-t { margin-top: 6px; font-size: 14px; font-weight: 600; color: rgb(var(--d-gray-900, 15 30 41)); line-height: 1.2; }
  .eg-num-s { margin-top: auto; padding-top: 8px; font-size: 11px; color: rgb(var(--d-gray-400, 148 169 184)); }
  .eg-num-s .due { color: rgb(var(--d-orange-700, 194 65 12)); }
  .eg-num.is-off { opacity: .4; cursor: default; }
  .eg-num-all { background: rgb(var(--d-blue-50, 239 246 255)); border-color: rgb(var(--d-blue-200, 191 219 254)); }
  .eg-num-all .eg-num-n { font-size: 20px; color: rgb(var(--d-blue-700, 29 78 216)); }
  .eg-num:has(input:checked), .eg-num-all[aria-pressed="true"] { border-color: rgb(var(--d-blue-600, 37 99 235)); box-shadow: 0 0 0 3px rgba(37, 99, 235, .1); }
  .eg-num:has(input:focus-visible) { outline: 2px solid rgb(var(--d-blue-600, 37 99 235)); outline-offset: 2px; }
  @media (hover: hover) { .eg-num:not(.is-off):not(:has(input:checked)):not([aria-pressed="true"]):hover { border-color: rgb(var(--d-blue-300, 147 197 253)); } }

  /* Блоки — чипы */
  .eg-sub { margin-top: 16px; font-size: 13px; font-weight: 600; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-400, 148 169 184)); }
  .eg-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 8px; }
  .eg-chip { position: relative; display: inline-flex; align-items: center; gap: 6px; padding: 7px 12px; border-radius: 999px; border: 1.5px solid rgb(var(--d-gray-200, 220 234 243)); background: rgb(var(--d-surface, 255 255 255)); font-size: 14px; color: rgb(var(--d-gray-700, 52 72 86)); cursor: pointer; user-select: none; }
  .eg-chip input { position: absolute; opacity: 0; pointer-events: none; }
  .eg-chip:has(input:checked) { border-color: rgb(var(--d-blue-600, 37 99 235)); color: rgb(var(--d-blue-700, 29 78 216)); background: rgb(var(--d-slate-50, 248 251 255)); }
  .eg-chip-note { font-size: 12px; color: rgb(var(--d-gray-400, 148 169 184)); margin-top: 6px; }
  /* Часть 1: выбран блок — номера берутся все сами, плитки приглушены. */
  .eg-nums.is-auto .eg-num { opacity: .5; }
  .eg-or { display: flex; align-items: center; gap: 10px; margin-top: 16px; font-size: 13px; font-weight: 600; color: rgb(var(--d-gray-400, 148 169 184)); text-transform: uppercase; letter-spacing: .04em; }
  .eg-or::before, .eg-or::after { content: ''; flex: 1; height: 1px; background: rgb(var(--d-slate-200, 226 238 246)); }

  /* На проверке */
  .eg-rev { display: flex; align-items: center; gap: 10px; padding: 10px 0; border-top: 1px solid rgb(var(--d-slate-200, 226 238 246)); text-decoration: none; color: inherit; }
  .eg-rev:first-of-type { border-top: 0; }
  .eg-rev-n { flex: none; width: 36px; height: 36px; border-radius: 10px; background: rgb(var(--d-gray-100, 241 246 249)); display: grid; place-items: center; font-weight: 600; color: rgb(var(--d-gray-700, 52 72 86)); }
  .eg-rev-text { flex: 1; min-width: 0; font-size: 14px; color: rgb(var(--d-gray-700, 52 72 86)); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .eg-rev-status { flex: none; font-size: 13px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .eg-rev-status.is-checked { color: rgb(var(--d-green-700, 21 128 61)); font-weight: 600; }
  .eg-rev-new { width: 8px; height: 8px; border-radius: 99px; background: rgb(var(--d-blue-600, 37 99 235)); flex: none; }

  /* Текст задания */
  .eg-q { white-space: pre-line; font-size: 16px; line-height: 1.55; color: rgb(var(--d-gray-900, 15 30 41)); }
  .eg-img { display: block; max-width: 100%; height: auto; margin: 12px auto 0; border-radius: 12px; border: 1px solid rgb(var(--d-slate-200, 226 238 246)); }
  .eg-badge { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; background: rgb(var(--d-gray-100, 241 246 249)); font-size: 13px; font-weight: 600; color: rgb(var(--d-gray-700, 52 72 86)); }
</style>
