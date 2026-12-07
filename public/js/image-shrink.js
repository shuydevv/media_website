/*
 * Ужимает фото в браузере ДО отправки: фото с телефона весит 2–8 МБ, на
 * мобильном интернете грузится долго, а запрос больше лимита nginx
 * отбивается 413 (так 07.12.2026 сломалась смена аватарки). Сервер всё
 * равно пережимает файл сам (ImageCompressor), здесь — только чтобы
 * отправлять меньше.
 *
 * Разметка: <input type="file" data-shrink="1600" data-shrink-quality="0.8"
 *                  data-shrink-webp="1" [data-shrink-submit]>
 *   data-shrink         — максимум по длинной стороне, px
 *   data-shrink-webp    — сервер умеет читать WebP (ImageCompressor::webpSupported());
 *                         иначе и если браузер не кодирует WebP (старый Safari) — JPEG
 *   data-shrink-submit  — отправить форму, как только файл готов (аватарка)
 * Если что-то не вышло (HEIC, который браузер не открывает, нет DataTransfer),
 * уходит исходный файл — как было раньше.
 */
(function () {
    'use strict';

    var SKIP_TYPES = ['image/gif', 'image/svg+xml'];

    function loadImage(file) {
        return new Promise(function (resolve, reject) {
            var url = URL.createObjectURL(file);
            var img = new Image();
            img.onload = function () { resolve({ img: img, url: url }); };
            img.onerror = function () { URL.revokeObjectURL(url); reject(new Error('decode')); };
            img.src = url;
        });
    }

    function toBlob(canvas, type, quality) {
        return new Promise(function (resolve) { canvas.toBlob(resolve, type, quality); });
    }

    async function shrink(file, maxDim, quality, webp) {
        if (!/^image\//.test(file.type) || SKIP_TYPES.indexOf(file.type) !== -1) return file;

        var loaded = await loadImage(file);
        var img = loaded.img;
        var w = img.naturalWidth, h = img.naturalHeight;
        var ratio = Math.min(1, maxDim / Math.max(w, h));
        var cw = Math.max(1, Math.round(w * ratio));
        var ch = Math.max(1, Math.round(h * ratio));

        var canvas = document.createElement('canvas');
        canvas.width = cw;
        canvas.height = ch;
        var ctx = canvas.getContext('2d');
        // Белый фон: в JPEG прозрачность всё равно станет чёрной, а сервер и так кладёт на белый.
        ctx.fillStyle = '#fff';
        ctx.fillRect(0, 0, cw, ch);
        // Поворот по EXIF современные браузеры применяют к <img> сами.
        ctx.drawImage(img, 0, 0, cw, ch);
        URL.revokeObjectURL(loaded.url);

        var blob = null, ext = 'jpg';
        if (webp) {
            blob = await toBlob(canvas, 'image/webp', quality);
            // Safari без поддержки молча отдаёт PNG — проверяем тип.
            if (blob && blob.type === 'image/webp') ext = 'webp'; else blob = null;
        }
        if (!blob) blob = await toBlob(canvas, 'image/jpeg', quality);
        if (!blob) return file;

        // Уменьшать было нечего и стало не легче — оставляем как есть.
        if (ratio === 1 && blob.size >= file.size) return file;

        var name = (file.name || 'photo').replace(/\.[^.]+$/, '') + '.' + ext;
        return new File([blob], name, { type: blob.type, lastModified: Date.now() });
    }

    function replaceFile(input, file) {
        var dt = new DataTransfer();
        dt.items.add(file);
        input.files = dt.files;
    }

    var pending = new WeakMap(); // input -> Promise

    document.addEventListener('change', function (e) {
        var input = e.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file' || !input.hasAttribute('data-shrink')) return;
        var file = input.files && input.files[0];
        if (!file) return;

        var maxDim = parseInt(input.dataset.shrink, 10) || 1600;
        var quality = parseFloat(input.dataset.shrinkQuality) || 0.8;
        var webp = input.dataset.shrinkWebp === '1';
        var form = input.form;
        if (form) form.classList.add('is-shrinking');

        var job = shrink(file, maxDim, quality, webp)
            .then(function (small) {
                if (small !== file) {
                    try { replaceFile(input, small); } catch (err) { /* нет DataTransfer — шлём исходный */ }
                }
            })
            .catch(function () { /* браузер не открыл формат — шлём исходный */ })
            .then(function () {
                pending.delete(input);
                if (form) form.classList.remove('is-shrinking');
                if (form && input.hasAttribute('data-shrink-submit')) form.submit();
            });
        pending.set(input, job);
    });

    // Нажали «Сохранить», пока фото ещё ужимается, — дождаться и отправить.
    document.addEventListener('submit', function (e) {
        var form = e.target;
        var jobs = [];
        Array.prototype.forEach.call(form.querySelectorAll('input[type=file][data-shrink]'), function (input) {
            var job = pending.get(input);
            if (job) jobs.push(job);
        });
        if (!jobs.length) return;
        e.preventDefault();
        Promise.all(jobs).then(function () { form.submit(); });
    }, true);
})();
