{{-- Общие стили библиотеки (.lb-*) и скрипт карточек. Свои, не Tailwind:
     не зависят от пересборки CSS. Кнопки — partials/game-buttons. --}}
<style>
  .lb { max-width: 72rem; margin: 0 auto; padding: 24px 16px 40px; box-sizing: border-box; color: rgb(var(--d-gray-900, 15 30 41)); }
  .lb-narrow { max-width: 680px; }
  .lb-mid { max-width: 1040px; }
  .lb [hidden] { display: none !important; }
  .lb-h1 { margin: 0; font-size: 26px; font-weight: 600; line-height: 1.2; }
  .lb-muted { color: rgb(var(--d-gray-600, 72 92 106)); font-size: 14px; }

  .lb-card { background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 220 234 243)); border-radius: 20px; padding: 22px 20px; box-shadow: 0 1px 2px rgba(11, 102, 162, .05), 0 4px 16px rgba(11, 102, 162, .06); overflow-wrap: break-word; }
  .lb-label { margin-bottom: 8px; font-size: 14px; font-weight: 600; color: rgb(var(--d-blue-700, 29 78 216)); }
  .lb-title { margin: 0; font-size: 24px; font-weight: 600; line-height: 1.25; }
  .lb-year { margin-bottom: -10px; font-size: 18px; font-weight: 600; color: rgb(var(--d-blue-700, 29 78 216)); }
  .lb-sub { margin: 0 0 8px; font-size: 16px; font-weight: 600; }
  .lb-text, .lb-list, .lb-chain, .lb-dates { font-size: 17px; line-height: 1.55; }
  .lb-text p, .lb-inline p { margin: 0; }
  .lb-text p + p { margin-top: 10px; }
  .lb-card b { font-weight: 600; }

  /* Карточка: картинка сверху во всю ширину, на ПК — слева на всю высоту. */
  .lb-page { padding: 0; overflow: hidden; }
  .lb-body { display: grid; gap: 16px; align-content: start; padding: 22px 20px 26px; }
  .lb-media { margin: 0; background: rgb(var(--d-gray-100, 235 242 247)); }
  .lb-frame { position: relative; }
  .lb-frame > img { display: block; width: 100%; max-height: 300px; object-fit: cover; object-position: 50% 25%; }
  .lb-media.is-map .lb-frame > img, .lb-frame-quiz > img { max-height: none; object-fit: contain; }
  .lb-media figcaption, .lb-spot-info { padding: 10px 20px; font-size: 14px; line-height: 1.4; color: rgb(var(--d-gray-600, 72 92 106)); }
  .lb-spot-info { min-height: 64px; box-sizing: border-box; font-size: 16px; color: rgb(var(--d-gray-900, 15 30 41)); }
  .lb-zoom-btn { position: absolute; right: 10px; bottom: 10px; width: 40px; height: 40px; border: 0; border-radius: 12px; background: rgba(15, 30, 41, .6); color: #fff; font-size: 20px; line-height: 1; cursor: pointer; }
  .lb-media.is-map .lb-zoom-btn { top: 10px; bottom: auto; }  /* внизу у карт легенда */
  .lb-dot { position: absolute; width: 36px; height: 36px; margin: -18px 0 0 -18px; padding: 0; border: 0; background: none; cursor: pointer; }
  .lb-dot::after { content: ''; position: absolute; inset: 9px; border-radius: 50%; border: 3px solid #fff; background: #2563EB; box-shadow: 0 1px 5px rgba(0, 0, 0, .5); transition: transform .15s; }
  .lb-dot:hover::after, .lb-dot.is-on::after { transform: scale(1.35); }
  .lb-dot.is-on::after { background: #B45309; }
  .lb-dot.is-ok::after { background: #16A34A; transform: scale(1.5); }
  .lb-dot.is-bad::after { background: #DC2626; transform: scale(1.35); }
  .lb-frame-quiz { max-width: 440px; margin: 0 auto; border-radius: 14px; overflow: hidden; }
  /* ПК: картинка своей формы и умеренного размера, не на всю колонку. */
  @media (min-width: 900px) {
    .lb-page.has-media { display: grid; grid-template-columns: fit-content(400px) minmax(0, 1fr); align-items: start; gap: 32px; padding: 28px; }
    .lb-page.has-media:has(.is-map) { grid-template-columns: fit-content(440px) minmax(0, 1fr); }
    .lb-page .lb-media { background: none; }
    .lb-page .lb-frame { border-radius: 16px; overflow: hidden; }
    .lb-page .lb-frame > img { width: auto; max-width: 100%; max-height: none; }
    .lb-page :is(figcaption, .lb-spot-info) { contain: inline-size; padding: 10px 2px 0; }
    .lb-body { padding: 32px 34px; }
    .has-media .lb-body { padding: 0; }
    .lb-title { font-size: 28px; }
  }

  .lb-zoom { width: 100vw; height: 100dvh; max-width: none; max-height: none; padding: 0; border: 0; background: rgba(10, 16, 22, .94); }
  .lb-zoom-scroll { width: 100%; height: 100%; overflow: auto; display: grid; place-items: center; }
  .lb-zoom img { max-width: 100vw; max-height: 100dvh; cursor: zoom-in; }
  .lb-zoom.is-big img { max-width: none; max-height: none; width: max(220vw, 100%); cursor: zoom-out; }
  @media (min-width: 900px) { .lb-zoom.is-big img { width: 140vw; } }
  .lb-zoom.is-big .lb-zoom-scroll { place-items: start; }
  .lb-zoom-close { position: fixed; top: 14px; right: 14px; width: 46px; height: 46px; border: 0; border-radius: 14px; background: rgba(255, 255, 255, .9); color: #0F1E29; font-size: 18px; cursor: pointer; }

  .lb-list { margin: 0; padding: 0; list-style: none; display: grid; gap: 8px; }
  .lb-list li { position: relative; padding-left: 20px; }
  .lb-list li::before { content: ''; position: absolute; left: 4px; top: .62em; width: 7px; height: 7px; border-radius: 50%; background: rgb(var(--d-blue-500, 59 130 246)); }

  .lb-trap { padding: 13px 16px; border-radius: 14px; font-size: 16px; line-height: 1.5; background: rgb(var(--d-amber-50, 255 251 235)); border: 1px solid rgb(var(--d-amber-300, 252 211 77)); }
  .lb-trap > b { display: block; color: rgb(var(--d-amber-700, 180 83 9)); }
  .lb-quote { margin: 0; padding: 12px 18px; border-radius: 14px; font-size: 17px; line-height: 1.5; font-style: italic; background: rgb(var(--d-gray-100, 241 246 249)); }
  .lb-quote cite { display: block; margin-top: 4px; font-size: 14px; font-style: normal; color: rgb(var(--d-gray-600, 72 92 106)); }

  .lb-chain { margin: 0; padding: 0; list-style: none; display: grid; gap: 22px; font-size: 16px; }
  .lb-chain li { position: relative; padding: 10px 14px; border-radius: 12px; background: rgb(var(--d-gray-100, 241 246 249)); }
  .lb-chain li + li::before { content: '↓'; position: absolute; left: 18px; top: -22px; line-height: 22px; color: rgb(var(--d-gray-500, 101 123 139)); }

  .lb-dates { margin: 0; padding: 0; list-style: none; }
  .lb-dates li { position: relative; display: grid; grid-template-columns: var(--y, 48px) 1fr; gap: 22px; padding-bottom: 14px; }
  .lb-dates li:last-child { padding-bottom: 0; }
  .lb-dates.is-wide { --y: 92px; }
  .lb-dates li > b { text-align: right; color: rgb(var(--d-blue-700, 29 78 216)); }
  .lb-dates li::before { content: ''; position: absolute; left: calc(var(--y, 48px) + 7px); top: .55em; width: 9px; height: 9px; border-radius: 50%; background: rgb(var(--d-blue-500, 59 130 246)); }
  .lb-dates li:not(:last-child)::after { content: ''; position: absolute; left: calc(var(--y, 48px) + 11px); top: calc(.55em + 13px); bottom: -2px; width: 1px; background: rgb(var(--d-gray-300, 203 216 225)); }

  /* Сравнения — без цветных плашек: заголовок, тонкая линия, текст. */
  .lb-compare { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 200px), 1fr)); gap: 18px 24px; }
  .lb-compare .lb-sub { margin: 0 0 8px; padding-bottom: 6px; border-bottom: 1.5px solid rgb(var(--d-gray-300, 203 216 225)); }
  .lb-compare .is-red .lb-sub { border-color: rgb(var(--d-red-600, 220 38 38)); }
  .lb-compare .is-green .lb-sub { border-color: rgb(var(--d-green-600, 22 163 74)); }
  .lb-compare .lb-list { gap: 6px; font-size: 16px; line-height: 1.45; }
  .lb-table { width: 100%; border-collapse: collapse; font-size: 16px; line-height: 1.4; }
  .lb-table th, .lb-table td { padding: 9px 12px 9px 0; text-align: left; vertical-align: top; font-weight: 400; border-top: 1px solid rgb(var(--d-gray-200, 220 234 243)); }
  .lb-table tr > :last-child { padding-right: 0; }
  .lb-table thead > tr > * { border-top: 0; padding-top: 0; font-weight: 600; }
  .lb-table tbody th { width: 24%; font-size: 14px; line-height: 1.6; color: rgb(var(--d-gray-600, 72 92 106)); }
  @media (max-width: 560px) { .lb-table { font-size: 15px; } .lb-table tbody th { font-size: 13px; } }

  .lb-people { display: grid; gap: 14px; }
  .lb-person { display: grid; grid-template-columns: 64px 1fr; gap: 14px; align-items: start; font-size: 16px; line-height: 1.45; }
  .lb-person img, .lb-person-no { width: 64px; height: 64px; border-radius: 18px; object-fit: cover; object-position: 50% 15%; }
  .lb-person-no { display: grid; place-items: center; font-size: 26px; font-weight: 600; background: rgb(var(--d-blue-50, 234 243 253)); color: rgb(var(--d-blue-700, 29 78 216)); }
  .lb-person b, .lb-person .lb-muted { display: block; }

  .lb-kind-check { max-width: 680px; margin: 0 auto; box-sizing: border-box; }
  #lb-next[hidden], [hidden].game-btn { display: none !important; }
  .lb-kind-check .lb-title { font-size: 21px; margin-bottom: 14px; }
  .lb-hint { margin: -6px 0 12px; font-size: 14px; color: rgb(var(--d-gray-600, 72 92 106)); }
  .lb-answers { display: grid; gap: 10px; }
  .lb-option { min-height: 48px; padding: 10px 14px; font: inherit; font-size: 16px; line-height: 1.35; text-align: left; color: inherit; border-radius: 14px; border: 1.5px solid rgb(var(--d-gray-300, 203 216 225)); background: rgb(var(--d-surface, 255 255 255)); cursor: pointer; transition: background-color .15s, border-color .15s; }
  .lb-option:disabled { cursor: default; }
  @media (hover: hover) { .lb-option:not(:disabled):hover { background: rgb(var(--d-blue-50, 239 246 255)); border-color: rgb(var(--d-blue-300, 147 197 253)); } }
  .lb-option.is-picked { background: rgb(var(--d-blue-50, 239 246 255)); border-color: rgb(var(--d-blue-500, 59 130 246)); }
  .lb-option.is-ok { background: rgb(var(--d-green-50, 240 253 244)); border-color: rgb(var(--d-green-600, 22 163 74)); color: rgb(var(--d-green-700, 21 128 61)); }
  .lb-option.is-bad { background: rgb(var(--d-red-50, 254 242 242)); border-color: rgb(var(--d-red-600, 220 38 38)); color: rgb(var(--d-red-700, 185 28 28)); }
  .lb-check { width: 100%; min-height: 48px; }
  .lb-q-img { display: block; width: 100%; max-height: 300px; object-fit: cover; object-position: 50% 30%; border-radius: 14px; margin-bottom: 14px; }
  .lb-kind-check .lb-quote { margin-bottom: 14px; }

  .lb-order { display: grid; gap: 8px; }
  .lb-order-row { position: relative; display: flex; align-items: center; min-height: 52px; border-radius: 14px; border: 1.5px solid rgb(var(--d-gray-300, 203 216 225)); background: rgb(var(--d-surface, 255 255 255)); user-select: none; -webkit-user-select: none; cursor: grab; }
  .lb-order-row.is-drag { z-index: 2; cursor: grabbing; border-color: rgb(var(--d-blue-500, 59 130 246)); box-shadow: 0 8px 22px rgba(15, 30, 41, .22); }
  .lb-grip { flex: none; align-self: stretch; display: grid; place-items: center; width: 42px; font-size: 20px; color: rgb(var(--d-gray-500, 101 123 139)); touch-action: none; }
  .lb-order-text { flex: 1; padding: 10px 4px 10px 0; font-size: 16px; line-height: 1.35; }
  .lb-move { flex: none; width: 38px; height: 48px; border: 0; background: none; color: rgb(var(--d-blue-700, 29 78 216)); font-size: 20px; cursor: pointer; border-radius: 12px; }
  .lb-move:disabled { opacity: .25; cursor: default; }
  .lb-order.is-over .lb-order-row { cursor: default; padding-left: 14px; }
  .lb-order.is-over :is(.lb-grip, .lb-move) { display: none; }
  .lb-order-row.is-ok { background: rgb(var(--d-green-50, 240 253 244)); border-color: rgb(var(--d-green-600, 22 163 74)); }
  .lb-order-row.is-bad { background: rgb(var(--d-red-50, 254 242 242)); border-color: rgb(var(--d-red-600, 220 38 38)); }

  .lb-statements { width: 100%; }
  .lb-score { display: block; margin-top: 14px; text-align: center; font-size: 15px; color: rgb(var(--d-gray-600, 72 92 106)); }
  .lb-score .lb-reread { margin: 2px auto 0; }

  .lb-after { display: none; }
  .lb-after.is-on { display: block; margin-top: 14px; padding: 14px 16px; border-radius: 14px; background: rgb(var(--d-blue-50, 239 246 255)); }
  .lb-after.is-ok { background: rgb(var(--d-green-50, 240 253 244)); }
  .lb-after.is-bad { background: rgb(var(--d-red-50, 254 242 242)); }
  .lb-after-head { display: block; margin-bottom: 4px; font-size: 17px; }
  .lb-after .lb-text { font-size: 16px; }

  :is(.lb-option, .lb a, .lb button):focus-visible { outline: 3px solid rgb(var(--d-blue-300, 147 197 253)); outline-offset: 2px; }

  /* Обложка — цвет раздела в --c1/--c2; у сданной книги золотой корешок. */
  .lb-cover { position: relative; display: flex; flex-direction: column; justify-content: space-between; aspect-ratio: 3 / 4; padding: 12px 10px 12px 18px; box-sizing: border-box; border-radius: 5px 12px 12px 5px; background: linear-gradient(150deg, var(--c1), var(--c2)); color: #fff; text-decoration: none; overflow: hidden; box-shadow: 0 6px 14px rgba(15, 30, 41, .22), inset -2px 0 0 rgba(255, 255, 255, .14); }
  .lb-cover::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 9px; background: rgba(0, 0, 0, .22); }
  .lb-cover.is-gold::before { background: linear-gradient(180deg, #FFE08A, #D99A1C 55%, #F6CB5B); }
  .lb-cover-title { font-size: 15px; font-weight: 600; line-height: 1.25; overflow-wrap: break-word; hyphens: auto; }
  .lb-cover-emoji { font-size: 38px; line-height: 1; align-self: flex-end; }
</style>
@include('student.statements.partials.card-styles')
<script>window.PTStatementCast = @json(\App\Service\Statements\StatementCast::forBrowser());</script>
<script src="{{ asset('js/library.js') }}?v={{ @filemtime(public_path('js/library.js')) }}"></script>
