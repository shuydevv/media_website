{{-- resources/views/partials/game-buttons.blade.php
     «Игровые» кнопки тренажёров — те же, что под рыбой на главной
     (.fish-btn в student/dashboard.blade.php): бледная заливка, обводка
     снаружи и объём внутри — блик сверху, полоса потемнее снизу; при
     нажатии объём уходит. Подключается в layouts/main после app.css.

     Классы: .game-btn — основа (серо-голубая, как кнопки тренажёров на
     главной); --main — голубая, как «Покормить» (главное действие);
     --ghost — снова серо-голубая (перебивает --main); --yes / --no —
     зелёная / красная (ответ «Верно» / «Неверно»).

     Старые классы тренажёров перечислены здесь же, чтобы не переписывать
     разметку: «Задания» (.eg-btn, .eg-btn-ghost), «Верные суждения»
     (.st-btn*, .st-action-btn, .st-go). В «Терминах» и «Датах» —
     x-ui.button с variant="game" / "game-main". Размеры кнопок (ширина,
     высота) — по-прежнему в стилях самих экранов. --}}
<style>
  .game-btn, .eg-btn, .st-btn, .st-action-btn, .st-go {
    --fill: rgb(var(--d-slate-50, 246 248 250)); --hover: rgb(var(--d-gray-100, 238 242 245)); --line: rgb(var(--d-slate-300, 201 211 219)); --low: rgb(var(--d-gray-300, 213 222 229));
    position: relative; display: inline-flex; align-items: center; justify-content: center; gap: .4rem;
    min-height: 2.75rem; padding: 0 1rem;
    border: 1.5px solid var(--line); border-radius: .875rem; background: var(--fill);
    font-weight: 600; font-size: 1rem; line-height: 1.1; color: rgb(var(--d-gray-800, 29 46 58)); text-align: center;
    text-decoration: none; cursor: pointer;
    box-shadow: inset 0 2px 0 var(--d-shine, rgba(255, 255, 255, .9)), inset 0 -4px 0 var(--low);
    transition: transform .08s ease, box-shadow .08s ease, background-color .15s ease;
  }
  .game-btn--main, .eg-btn, .st-btn-main, .st-action-btn, .st-go { --fill: rgb(var(--d-blue-50, 234 243 253)); --hover: rgb(var(--d-blue-100, 221 235 251)); --line: rgb(var(--d-blue-300, 141 184 232)); --low: rgb(var(--d-blue-200, 195 218 243)); }
  .game-btn--ghost, .eg-btn-ghost, .st-btn-ghost { --fill: rgb(var(--d-slate-50, 246 248 250)); --hover: rgb(var(--d-gray-100, 238 242 245)); --line: rgb(var(--d-slate-300, 201 211 219)); --low: rgb(var(--d-gray-300, 213 222 229)); }
  .game-btn--yes, .st-btn-yes { --fill: rgb(var(--d-green-50, 240 253 244)); --hover: rgb(var(--d-green-100, 220 252 231)); --line: rgb(var(--d-green-300, 134 239 172)); --low: rgb(var(--d-green-200, 179 227 195)); color: rgb(var(--d-green-700, 21 128 61)); }
  .game-btn--no, .st-btn-no { --fill: rgb(var(--d-red-50, 254 242 242)); --hover: rgb(var(--d-red-100, 254 226 226)); --line: rgb(var(--d-red-300, 252 165 165)); --low: rgb(var(--d-red-200, 254 202 202)); color: rgb(var(--d-red-700, 185 28 28)); }

  :is(.game-btn, .eg-btn, .st-btn, .st-action-btn, .st-go):not(:disabled):hover { background: var(--hover); color: rgb(var(--d-gray-800, 29 46 58)); }
  :is(.game-btn--yes, .st-btn-yes):not(:disabled):hover { color: rgb(var(--d-green-700, 21 128 61)); }
  :is(.game-btn--no, .st-btn-no):not(:disabled):hover { color: rgb(var(--d-red-700, 185 28 28)); }
  :is(.game-btn, .eg-btn, .st-btn, .st-action-btn, .st-go):not(:disabled):active { transform: translateY(1px); box-shadow: inset 0 1px 0 var(--low); }
  :is(.game-btn, .eg-btn, .st-btn, .st-action-btn, .st-go):focus-visible { outline: 3px solid rgb(var(--d-blue-300, 147 197 253)); outline-offset: 2px; }
  :is(.game-btn, .eg-btn, .st-btn, .st-action-btn, .st-go):disabled {
    --fill: rgb(var(--d-gray-100, 244 246 248)); --hover: rgb(var(--d-gray-100, 244 246 248)); --line: rgb(var(--d-gray-200, 220 227 232)); --low: rgb(var(--d-slate-200, 233 238 242));
    color: rgb(var(--d-slate-400, 148 163 184)); cursor: not-allowed; transform: none;
  }
</style>
