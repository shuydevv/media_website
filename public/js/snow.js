/*
 * Снег на главной ученика, когда за рыбой новогодний фон
 * (config('fish.snow_backgrounds'), подключается в student/dashboard).
 * Два слоя: на странице — ПОД карточками (z-index:-1, как узор фона), текст
 * и кнопки снег не перекрывает; в сцене с рыбой — за самой рыбой.
 * Нажатия снег не ловит. Кто просил систему меньше анимаций — без снега.
 */
(function () {
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    var TAU = Math.PI * 2;
    var SPRITE = 96; // px, с запасом: на экране снежинка не больше 34px

    // Веточки луча: [место на луче, длина] в долях радиуса.
    var KINDS = [
        { twigs: [[0.42, 0.24], [0.66, 0.2], [0.85, 0.1]], core: 0.16 },
        { twigs: [[0.34, 0.18], [0.6, 0.34]], core: 0.2 },
        { twigs: [[0.5, 0.3], [0.78, 0.16]], core: 0 },
    ];

    function crystal(kind, color) {
        var c = document.createElement('canvas');
        c.width = c.height = SPRITE;
        var g = c.getContext('2d'), r = SPRITE / 2 - 6;
        g.translate(SPRITE / 2, SPRITE / 2);
        g.strokeStyle = color;
        g.lineCap = g.lineJoin = 'round';
        g.lineWidth = 5;
        for (var i = 0; i < 6; i++) {
            g.beginPath();
            g.moveTo(0, 0);
            g.lineTo(0, -r);
            kind.twigs.forEach(function (t) {
                var y = -r * t[0], dx = r * t[1] * 0.87, dy = r * t[1] * 0.5;
                g.moveTo(-dx, y - dy);
                g.lineTo(0, y);
                g.lineTo(dx, y - dy);
            });
            g.stroke();
            g.rotate(TAU / 6);
        }
        if (kind.core) {
            g.beginPath();
            for (var k = 0; k < 6; k++) {
                g.lineTo(Math.sin(k * TAU / 6) * r * kind.core * 1.4, -Math.cos(k * TAU / 6) * r * kind.core * 1.4);
            }
            g.closePath();
            g.stroke();
        }
        return c;
    }

    // Дальняя снежинка — мягкая точка, лучей на таком размере всё равно не видно.
    function fluff(rgb) {
        var c = document.createElement('canvas');
        c.width = c.height = SPRITE;
        var g = c.getContext('2d'), h = SPRITE / 2;
        var grad = g.createRadialGradient(h, h, 0, h, h, h);
        grad.addColorStop(0, 'rgba(' + rgb + ',1)');
        grad.addColorStop(0.35, 'rgba(' + rgb + ',.85)');
        grad.addColorStop(1, 'rgba(' + rgb + ',0)');
        g.fillStyle = grad;
        g.fillRect(0, 0, SPRITE, SPRITE);
        return c;
    }

    function sprites(rgb) {
        return { dot: fluff(rgb), stars: KINDS.map(function (k) { return crystal(k, 'rgb(' + rgb + ')'); }) };
    }

    function rand(a, b) { return a + Math.random() * (b - a); }

    /* o: rgb() — цвет «r,g,b», count(w, h), size — самая крупная снежинка, alpha — [дальние, ближние] */
    function Snow(canvas, o) {
        var ctx = canvas.getContext('2d'), w = 0, h = 0, flakes = [], rgb = null, art = null;

        function flake(anywhere) {
            var z = Math.pow(Math.random(), 1.6); // 0 — далеко, 1 — близко; близких мало
            var star = z > 0.3;
            return {
                z: z,
                size: star ? o.size * (0.45 + 0.55 * z) : 3 + 8 * z,
                kind: star ? Math.floor(Math.random() * KINDS.length) : -1,
                x: Math.random() * w,
                y: anywhere ? rand(-20, h) : -o.size,
                fall: 12 + 26 * z + rand(0, 6), // px в секунду
                sway: rand(6, 22), swayT: rand(0, TAU), swayV: rand(0.25, 0.7),
                turn: rand(0, TAU), turnV: rand(-0.45, 0.45),
                alpha: o.alpha[0] + (o.alpha[1] - o.alpha[0]) * z,
            };
        }

        function resize() {
            var nw = canvas.clientWidth, nh = canvas.clientHeight;
            if (!nw || !nh) return;
            var dpr = Math.min(window.devicePixelRatio || 1, 2);
            canvas.width = Math.round(nw * dpr);
            canvas.height = Math.round(nh * dpr);
            ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
            // Панель браузера на телефоне меняет высоту при прокрутке — снег не пересоздаём.
            flakes.forEach(function (f) { f.x *= nw / (w || nw); });
            w = nw; h = nh;
            var n = o.count(w, h);
            while (flakes.length < n) flakes.push(flake(true));
            flakes.length = n;
        }

        this.visible = true;
        this.resize = resize;
        this.draw = function (dt) {
            if (!w) return;
            var now = o.rgb(); // тема могла смениться на лету
            if (now !== rgb) { rgb = now; art = sprites(rgb); }
            ctx.clearRect(0, 0, w, h);
            for (var i = 0; i < flakes.length; i++) {
                var f = flakes[i];
                f.y += f.fall * dt;
                f.swayT += f.swayV * dt;
                f.turn += f.turnV * dt;
                if (f.y > h + o.size) f = flakes[i] = flake(false);
                ctx.save();
                ctx.globalAlpha = f.alpha;
                ctx.translate(f.x + Math.sin(f.swayT) * f.sway, f.y);
                ctx.rotate(f.turn);
                ctx.drawImage(f.kind < 0 ? art.dot : art.stars[f.kind], -f.size / 2, -f.size / 2, f.size, f.size);
                ctx.restore();
            }
        };
        resize();
    }

    function layer(parent, css) {
        var c = document.createElement('canvas');
        c.setAttribute('aria-hidden', 'true');
        c.className = 'snow-layer';
        c.style.cssText = 'top:0;left:0;width:100%;height:100%;pointer-events:none;' + css;
        parent.prepend(c);
        return c;
    }

    var layers = [];
    layers.push(new Snow(layer(document.body, 'position:fixed;z-index:-1;'), {
        // Днём фон почти белый: белый снег не виден, поэтому голубой.
        rgb: function () { return document.documentElement.classList.contains('theme-dark') ? '205,226,255' : '112,172,224'; },
        count: function (w, h) { return Math.max(26, Math.min(110, Math.round(w * h / 12500))); },
        size: 34, alpha: [0.4, 0.75],
    }));

    var stage = document.getElementById('greeting-mascot');
    if (stage) {
        var scene = new Snow(layer(stage, 'position:absolute;z-index:0;'), {
            rgb: function () { return '255,255,255'; },
            count: function (w) { return Math.round(Math.max(16, Math.min(30, w / 18))); },
            size: 24, alpha: [0.6, 0.9],
        });
        layers.push(scene);
        if ('IntersectionObserver' in window) {
            new IntersectionObserver(function (e) { scene.visible = e[e.length - 1].isIntersecting; }).observe(stage);
        }
    }

    window.addEventListener('resize', function () { layers.forEach(function (l) { l.resize(); }); });

    // В свёрнутой вкладке браузер сам не зовёт requestAnimationFrame.
    var last = 0;
    requestAnimationFrame(function tick(t) {
        var dt = Math.min((t - last) / 1000, 0.05); // после паузы снег не прыгает
        last = t;
        layers.forEach(function (l) { if (l.visible) l.draw(dt); });
        requestAnimationFrame(tick);
    });
})();
