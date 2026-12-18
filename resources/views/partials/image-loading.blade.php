{{--
    Плавное появление картинок с классом img-load (стили — app.css, «Загрузка
    картинок»): пока файл едет — подложка с переливом, потом картинка
    проявляется. Подключается в <head>: слушатель обязан встать раньше первой
    <img>, иначе load картинки из кэша пройдёт мимо и она останется скрытой.
    load не всплывает — ловим на погружении; так же срабатывает и для картинок,
    которые htmx вставил позже. Без JS класса js-img нет — картинки обычные.

    Не вешать img-load на картинки с hx-preserve и на те, что htmx
    перерисовывает на каждом шаге (фото и маскоты тренажёров), — будут мигать.
--}}
<script>
    (function () {
        document.documentElement.classList.add('js-img');
        function done(e) {
            var img = e.target;
            if (!img || img.tagName !== 'IMG' || !img.classList.contains('img-load')) return;
            // Из кэша — показываем сразу: проявление на каждом заходе выглядит как тормоза.
            var t = performance.getEntriesByName ? performance.getEntriesByName(img.currentSrc).pop() : null;
            if (e.type === 'load' && !(t && t.duration < 60)) img.classList.add('is-fading');
            img.classList.add('is-loaded');
        }
        document.addEventListener('load', done, true);
        document.addEventListener('error', done, true);   // битая — показать alt, а не вечный перелив
    })();
</script>
