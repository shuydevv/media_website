{{--
    Тема оформления (config/theme.php, App\Support\Theme). Подключается в <head>
    ДО стилей и выполняется синхронно — класс theme-dark появляется на <html>
    раньше первой отрисовки, страница не вспыхивает белым.

    «Авто» — по часам устройства: тёмная с dark_from до dark_to. Пересчёт —
    при возвращении на вкладку (visibilitychange), а не по таймеру посреди
    решения задания: тема не должна смениться у ученика под рукой.

    window.ptTheme.set('auto'|'light'|'dark') — для переключателей (профиль,
    админка): меняет тему сразу и сохраняет выбор на сервере (POST /theme).
--}}
@php
    $themeChoice = \App\Support\Theme::for(auth()->user());
@endphp
<meta name="theme-color" content="#F6FCFF">
<script>
    (function () {
        var cfg = {
            choice: @json($themeChoice),
            from: {{ (int) config('theme.dark_from', 20) }},
            to: {{ (int) config('theme.dark_to', 7) }},
            url: @json(auth()->check() ? route('theme.update') : null)
        };
        var root = document.documentElement;

        function isDark() {
            if (cfg.choice === 'dark') return true;
            if (cfg.choice === 'light') return false;
            var h = new Date().getHours();
            return cfg.from > cfg.to ? (h >= cfg.from || h < cfg.to) : (h >= cfg.from && h < cfg.to);
        }

        // Приглушение видео ночью (страница урока, partials/video-dim-toggle):
        // по умолчанию включено, выбор — в браузере. Класс ставится и днём,
        // но действует только вместе с theme-dark (app.css).
        function videoDim() {
            try { return localStorage.getItem('pt-video-dim') !== '0'; } catch (e) { return true; }
        }

        function apply() {
            var dark = isDark();
            root.classList.toggle('theme-dark', dark);
            root.classList.toggle('video-dim', videoDim());
            var meta = document.querySelector('meta[name="theme-color"]');
            if (meta) meta.setAttribute('content', dark ? '#0F1114' : '#F6FCFF');
            document.dispatchEvent(new CustomEvent('pt:theme', { detail: { dark: dark, choice: cfg.choice } }));
        }

        window.ptTheme = {
            choice: function () { return cfg.choice; },
            isDark: isDark,
            videoDim: videoDim,
            setVideoDim: function (on) {
                try { localStorage.setItem('pt-video-dim', on ? '1' : '0'); } catch (e) {}
                root.classList.toggle('video-dim', on);
            },
            set: function (choice) {
                cfg.choice = choice;
                apply();
                if (!cfg.url) return;
                var token = document.querySelector('meta[name="csrf-token"]');
                fetch(cfg.url, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': token ? token.content : '',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ theme: choice })
                });
            }
        };

        apply();
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'visible' && cfg.choice === 'auto') apply();
        });
    })();
</script>
