{{-- Скрипты заданий культуры, которых нет в общем скрипте сессий:
     • отметка нескольких ответов ([data-multi]: суждения, современники) —
       кнопки [data-pick] включаются и выключаются, «Проверить» отправляет
       picked[]; пока ничего не отмечено, кнопка неактивна;
     • «Проявка» ([data-develop]) — плитки 4×4 открываются по одной в
       случайном порядке каждые 1,5 с; отвечать можно в любой момент.
     Живёт вне #terms-app и подхватывает задание после каждой подмены шага. --}}
<script>
(function () {
  var developTimer = null;

  function initMulti() {
    var form = document.querySelector('#term-card form[data-multi]');
    if (!form || form.dataset.ready) return;
    form.dataset.ready = '1';
    var submit = form.querySelector('[data-multi-submit]');
    var buttons = form.querySelectorAll('[data-pick]');
    function sync() {
      form.querySelectorAll('input[name="picked[]"]').forEach(function (el) { el.remove(); });
      var any = false;
      buttons.forEach(function (b) {
        if (!b.classList.contains('is-on')) return;
        any = true;
        var input = document.createElement('input');
        input.type = 'hidden'; input.name = 'picked[]'; input.value = b.dataset.pick;
        form.appendChild(input);
      });
      if (submit) submit.disabled = !any;
    }
    buttons.forEach(function (b) {
      b.addEventListener('click', function () {
        var on = !b.classList.contains('is-on');
        b.classList.toggle('is-on', on);
        b.setAttribute('aria-pressed', on ? 'true' : 'false');
        if (window.gsap && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
          window.gsap.fromTo(b, { scale: 0.97 }, { scale: 1, duration: 0.25, ease: 'back.out(3)', clearProps: 'transform' });
        }
        sync();
      });
    });
    sync();
  }

  function initDevelop() {
    if (developTimer) { clearInterval(developTimer); developTimer = null; }
    var grid = document.querySelector('#term-card [data-develop]');
    if (!grid) return;
    var tiles = Array.prototype.slice.call(grid.children);
    for (var i = tiles.length - 1; i > 0; i--) {
      var j = Math.floor(Math.random() * (i + 1));
      var t = tiles[i]; tiles[i] = tiles[j]; tiles[j] = t;
    }
    var k = 0;
    developTimer = setInterval(function () {
      if (!document.body.contains(grid) || k >= tiles.length) { clearInterval(developTimer); developTimer = null; return; }
      tiles[k++].classList.add('is-open');
    }, 1500);
  }

  function run() { initMulti(); initDevelop(); }
  document.addEventListener('DOMContentLoaded', run);
  document.body.addEventListener('htmx:afterSwap', run);
})();
</script>
