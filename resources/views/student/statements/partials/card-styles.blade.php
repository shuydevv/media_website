{{-- Вид карточки «верно — неверно»: персонаж, карточка, кнопки, разбор. Общий для
     тренажёра суждений и вопросов библиотеки; рисует public/js/statement-card.js. --}}
<style>
  .st-speaker { display: flex; align-items: flex-end; gap: 10px; margin-bottom: 10px; }
  .st-avatar { width: 64px; height: 64px; flex: none; object-fit: contain; }
  .st-avatar-emoji { width: 64px; height: 64px; flex: none; font-size: 44px; line-height: 64px; text-align: center; }
  .st-bubble { position: relative; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 228 228 231)); border-radius: 16px 16px 16px 4px; padding: 8px 12px; font-size: 14px; color: rgb(var(--d-gray-700, 63 63 70)); box-shadow: 0 1px 2px rgba(15, 23, 42, .04); }
  .st-bubble b { display: block; font-size: 12px; font-weight: 600; margin-bottom: 2px; }

  .st-card { position: relative; background: rgb(var(--d-surface, 255 255 255)); border: 1px solid rgb(var(--d-gray-200, 228 228 231)); border-radius: 20px; padding: 20px; box-shadow: 0 6px 24px rgba(37, 99, 235, .08); touch-action: pan-y; user-select: none; overflow: hidden; transition: border-color .3s, background-color .3s; }
  /* transform и высоту карточки двигает GSAP — CSS-переходов на них нет, иначе дёргается. */
  .st-card.dragging { transition: none; cursor: grabbing; }
  .st-card.is-right { border-color: rgb(var(--d-green-300, 134 239 172)); background: rgb(var(--d-green-50, 240 253 244)); }
  .st-card.is-wrong { border-color: rgb(var(--d-amber-300, 252 211 77)); background: rgb(var(--d-amber-50, 255 251 235)); }
  .st-about { font-size: 12px; text-transform: uppercase; letter-spacing: .04em; color: rgb(var(--d-gray-400, 161 161 170)); margin-bottom: 8px; }
  .st-text { font-size: 19px; line-height: 1.45; }
  .st-hint { position: absolute; top: 14px; padding: 2px 10px; border-radius: 99px; font-size: 13px; font-weight: 600; opacity: 0; }
  .st-hint.yes { right: 14px; background: rgb(var(--d-green-100, 220 252 231)); color: rgb(var(--d-green-700, 21 128 61)); }
  .st-hint.no { left: 14px; background: rgb(var(--d-red-100, 254 226 226)); color: rgb(var(--d-red-700, 185 28 28)); }

  .st-answers { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; margin-top: 16px; }
  /* Вид кнопок — «игровой», общий для тренажёров: partials/game-buttons. Здесь — только размер. */
  .st-btn { min-height: 52px; padding: 10px 16px; }
  .st-btn-main { width: 100%; }
  .st-btn-ghost { width: 100%; }
  .st-skip { display: block; margin: 10px auto 0; background: none; border: 0; color: rgb(var(--d-gray-500, 113 113 122)); font-size: 15px; padding: 8px 12px; cursor: pointer; }
  .st-skip:hover { color: rgb(var(--d-gray-900, 24 24 27)); }
  /* Выбранный ответ — заливка цветом кнопки (вместо наклона карточки). */
  .st-btn-yes.is-chosen { background: rgb(var(--d-green-600, 22 163 74)); border-color: rgb(var(--d-green-600, 22 163 74)); color: #fff; }
  .st-btn-no.is-chosen { background: rgb(var(--d-red-600, 220 38 38)); border-color: rgb(var(--d-red-600, 220 38 38)); color: #fff; }
  .st-skip.is-chosen { color: rgb(var(--d-gray-900, 24 24 27)); font-weight: 600; }
  .st-btn.is-chosen:disabled, .st-skip.is-chosen:disabled { opacity: 1; }
  .st-keys { margin-top: 10px; text-align: center; font-size: 12px; color: rgb(var(--d-gray-400, 161 161 170)); }
  .st-keys kbd { display: inline-block; min-width: 22px; padding: 1px 6px; border: 1px solid rgb(var(--d-gray-300, 212 212 216)); border-bottom-width: 2px; border-radius: 6px; background: rgb(var(--d-surface, 255 255 255)); font-family: inherit; color: rgb(var(--d-gray-600, 82 82 91)); }
  @media (hover: none) { .st-keys { display: none; } }

  .st-verdict { display: flex; align-items: center; gap: 8px; margin-top: 14px; font-weight: 600; }
  .st-verdict-icon { display: inline-block; }
  .st-verdict.ok { color: rgb(var(--d-green-700, 21 128 61)); }
  .st-verdict.bad { color: rgb(var(--d-amber-700, 180 83 9)); }
  .st-explain { margin-top: 10px; font-size: 15px; line-height: 1.5; color: rgb(var(--d-gray-700, 63 63 70)); white-space: pre-wrap; }
  .st-correction { margin-top: 10px; padding: 10px 12px; border-radius: 12px; background: rgb(var(--d-blue-50, 239 246 255)); color: rgb(var(--d-blue-900, 30 58 138)); font-size: 15px; }
  .st-correction b { display: block; font-size: 12px; margin-bottom: 2px; }
  /* Картинка памятника (суждения о культуре). Высота задана заранее: карточка
     растёт анимацией до своей высоты, а картинка грузится уже после. */
  .st-pic { display: block; width: 100%; height: 200px; margin-top: 10px; object-fit: contain; border-radius: 12px; background: rgb(var(--d-gray-50, 250 250 250)); }
  .st-mistake .st-pic { height: 120px; margin-top: 6px; }
  .st-shark { display: flex; align-items: flex-end; gap: 10px; margin-top: 14px; }
  .st-shark img { width: 56px; height: 56px; object-fit: contain; flex: none; }
  /* Серия верных ответов — оранжево-красная плашка с бликом. */
  .st-combo { position: relative; overflow: hidden; display: table; margin-top: 6px; padding: 3px 11px; border-radius: 99px; background: linear-gradient(90deg, rgb(var(--d-orange-500, 249 115 22)), rgb(var(--d-red-500, 239 68 68))); color: #fff; font-size: 13px; font-weight: 600; }
  .st-combo span { position: relative; }
  .st-combo-shine { position: absolute; top: 0; left: 0; width: 40%; height: 100%; background: linear-gradient(90deg, transparent, rgba(255, 255, 255, .55), transparent); transform: translateX(-120%) skewX(-20deg); pointer-events: none; } /* theme:keep — блик */
  /* Маскот с репликой слева, «Дальше» — справа в той же строке. */
  .st-after { display: flex; align-items: flex-end; gap: 12px; margin-top: 14px; }
  .st-after .st-shark { flex: 1; min-width: 0; margin-top: 0; }
  .st-next { flex: none; width: auto; min-width: 150px; padding: 0 28px; }
  @media (prefers-reduced-motion: reduce) { .st-card { transition: none; } }
</style>
<script src="{{ asset('js/statement-card.js') }}?v={{ @filemtime(public_path('js/statement-card.js')) }}"></script>
