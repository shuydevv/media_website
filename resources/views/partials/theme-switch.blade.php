{{--
    Переключатель темы: Авто / Светлая / Тёмная (профиль ученика, админка).
    Кнопки type="button" — стоит внутри формы профиля, но ничего не
    отправляет: тема меняется сразу, выбор сохраняет window.ptTheme.set()
    (partials/theme-head). Без доступа к теме (config theme.rollout) не
    показывается вовсе.
--}}
@if(\App\Support\Theme::available(auth()->user()))
    @php($themeChoice = \App\Support\Theme::for(auth()->user()))
    <div class="block">
        <span class="block text-sm text-zinc-700">Тема</span>
        <div class="theme-switch mt-1" role="radiogroup" aria-label="Тема оформления">
            @foreach(['auto' => 'Авто', 'light' => 'Светлая', 'dark' => 'Тёмная'] as $value => $label)
                <button type="button" role="radio" data-theme-choice="{{ $value }}"
                        aria-checked="{{ $themeChoice === $value ? 'true' : 'false' }}">{{ $label }}</button>
            @endforeach
        </div>
        <span class="mt-1 block text-xs text-zinc-500">
            Авто — тёмная с {{ config('theme.dark_from') }}:00 до {{ config('theme.dark_to') }}:00.
        </span>
    </div>
    <style>
        .theme-switch {
            display: inline-flex;
            gap: 2px;
            padding: 3px;
            border-radius: 12px;
            background: rgb(var(--c-gray-100, 243 244 246));
        }
        .theme-switch button {
            padding: 6px 14px;
            border-radius: 9px;
            font-size: 14px;
            color: rgb(var(--c-gray-600, 75 85 99));
            transition: background-color .15s ease, color .15s ease;
        }
        .theme-switch button:hover {
            color: rgb(var(--c-gray-900, 17 24 39));
        }
        .theme-switch button[aria-checked="true"] {
            background: rgb(var(--c-surface, 255 255 255));
            color: rgb(var(--c-gray-900, 17 24 39));
            font-weight: 500;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .12);
        }
    </style>
    <script>
        document.querySelectorAll('.theme-switch').forEach(function (group) {
            group.addEventListener('click', function (e) {
                var btn = e.target.closest('[data-theme-choice]');
                if (!btn || !window.ptTheme) return;
                group.querySelectorAll('[data-theme-choice]').forEach(function (b) {
                    b.setAttribute('aria-checked', b === btn ? 'true' : 'false');
                });
                window.ptTheme.set(btn.dataset.themeChoice);
            });
        });
    </script>
@endif
