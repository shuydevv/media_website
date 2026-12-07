{{-- resources/views/student/partials/fish-career-modal.blade.php
     Окно «Выпускной»: выбор профессии акулы после «Акулы-выпускника»
     (config('fish.career_level'), ветки — config('fish.careers'),
     сохранение — FishController::chooseCareer()). Каркас и анимация — как у
     окна званий Адмирала Клешни (student/persons/partials/rank-modal,
     rank-script), внутри — свой список профессий. Подключается на
     дашборде, пока профессия не выбрана, а после выбора — только ради
     баннера с профессией.

     Когда открывается:
      - сам, при заходе на дашборд, если ученик уже дорос ($autoOpen);
        «Решу позже» прячет его до завтра (localStorage);
      - после анимации перехода на 5 уровень (событие 'fish-level-up' с
        chooseCareer);
      - кнопкой «Выбрать профессию» в карточке кормления (data-career-open).
     Ожидает $autoOpen (bool). --}}
@php
    $fishService = app(\App\Service\FishFoodService::class);
    $careerUser = auth()->user();
@endphp

<style>
    .fish-career-cta {
        width: 100%;
        padding: 10px 12px;
        border-radius: 12px;
        background: rgb(var(--d-indigo-50, 238 242 255));
        color: rgb(var(--d-indigo-800, 55 48 163));
        font-size: 14px;
        font-weight: 500;
        transition: background-color .15s ease;
    }
    .fish-career-cta:hover { background: rgb(var(--d-indigo-100, 224 231 255)); }

    .fcr { position: fixed; inset: 0; z-index: 90; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 30, 41, .55); backdrop-filter: blur(2px); -webkit-backdrop-filter: blur(2px); }
    .fcr[hidden] { display: none; }
    .fcr-card { width: 100%; max-width: 440px; max-height: calc(100dvh - 32px); overflow-y: auto; overflow-x: hidden; border-radius: 24px; background: rgb(var(--d-surface, 255 255 255)); padding: 22px 22px 18px; text-align: center; box-shadow: 0 20px 60px rgba(15, 30, 41, .3); }
    .fcr-head { font-size: 12px; font-weight: 600; letter-spacing: .12em; text-transform: uppercase; color: #8A9BA8; }
    .fcr-mascot { display: block; width: 150px; height: 150px; margin: 8px auto 0; object-fit: contain; }
    .fcr-say { position: relative; margin-top: 10px; padding: 12px 14px; border-radius: 16px; background: rgb(var(--d-slate-100, 241 244 247)); font-size: 15px; line-height: 1.45; color: rgb(var(--d-gray-800, 35 52 63)); }
    .fcr-say::before { content: ''; position: absolute; top: -6px; left: 50%; width: 12px; height: 12px; margin-left: -6px; transform: rotate(45deg); background: rgb(var(--d-slate-100, 241 244 247)); }

    /* Профессии — строки: картинка первой ступени слева, название и путь
       справа. Вся строка — кнопка выбора (игровая, partials/game-buttons). */
    .fcr-list { display: flex; flex-direction: column; gap: 8px; margin-top: 16px; }
    .fcr-option { margin: 0; }
    .fcr-option .game-btn { width: 100%; justify-content: flex-start; gap: 12px; padding: 8px 14px 8px 8px; text-align: left; border-radius: 16px; }
    .fcr-pic { width: 64px; height: 64px; flex-shrink: 0; object-fit: contain; }
    .fcr-text { display: flex; flex-direction: column; gap: 1px; min-width: 0; flex: 1; }
    .fcr-label { font-size: 17px; font-weight: 600; color: rgb(var(--d-slate-800, 31 42 68)); }
    .fcr-desc { font-size: 13px; font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); line-height: 1.35; }
    .fcr-arrow { flex-shrink: 0; font-size: 20px; color: #8A9BA8; }

    .fcr-later { margin-top: 12px; padding: 8px 14px; font-size: 14px; color: rgb(var(--d-gray-500, 101 123 139)); border-radius: 10px; }
    .fcr-later:hover { background: rgb(var(--d-slate-100, 241 244 247)); }
    .fcr-note { margin-top: 2px; font-size: 12px; color: #8A9BA8; }

    @media (max-height: 700px) { .fcr-mascot { width: 110px; height: 110px; } .fcr-pic { width: 52px; height: 52px; } }
</style>

@if(!$careerUser->fish_career)
    <div id="fish-career-modal" class="fcr" role="dialog" aria-modal="true" aria-labelledby="fcr-say" hidden
         data-auto-open="{{ $autoOpen ? 1 : 0 }}">
        <div class="fcr-card">
            <div class="fcr-head">Выпускной 🎓</div>
            <img src="{{ $fishService->mascotImageUrl((int) config('fish.career_level', 5), 'correct') }}" alt="" class="fcr-mascot" loading="lazy">
            <div id="fcr-say" class="fcr-say">Я окончила школу! Кем мне стать?</div>

            <div class="fcr-list">
                @foreach($fishService->careers() as $slug => $career)
                    <form method="POST" action="{{ route('student.fish.career') }}" class="fcr-option">
                        @csrf
                        <input type="hidden" name="career" value="{{ $slug }}">
                        <button type="submit" class="game-btn">
                            <img src="{{ $fishService->careerPreviewUrl($slug) }}" alt="" class="fcr-pic" loading="lazy">
                            <span class="fcr-text">
                                <span class="fcr-label">{{ $career['emoji'] }} {{ $career['label'] }}</span>
                                <span class="fcr-desc">{{ $career['description'] }}</span>
                            </span>
                            <span class="fcr-arrow" aria-hidden="true">›</span>
                        </button>
                    </form>
                @endforeach
            </div>

            <button type="button" class="fcr-later" data-career-later>Решу позже</button>
            <div class="fcr-note">Сменить профессию можно в профиле за {{ config('fish.career_change_price') }} корма</div>
        </div>
    </div>
@endif

<script>
(function () {
    var DISMISS_KEY = 'fish-career-later';
    var modal = document.getElementById('fish-career-modal');
    var calm = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    function gs() { return !calm && typeof window.gsap !== 'undefined' ? window.gsap : null; }

    function today() {
        var d = new Date();
        return d.getFullYear() + '-' + (d.getMonth() + 1) + '-' + d.getDate();
    }

    // Конфетти — как у окна званий (persons/partials/rank-script).
    function sparks(card) {
        var g = gs();
        if (!g) return;
        var box = card.getBoundingClientRect();
        var colors = ['#E8B931', '#1F2A44', '#F5D76E', '#3B82F6'];
        for (var i = 0; i < 36; i++) {
            (function () {
                var el = document.createElement('div');
                var size = 5 + Math.random() * 5;
                el.style.cssText = 'position:fixed;pointer-events:none;z-index:91;border-radius:1px;width:' + size + 'px;height:' + (size * 0.45) + 'px;left:'
                    + (box.left + box.width / 2) + 'px;top:' + (box.top + 90) + 'px;background:' + colors[i % colors.length] + ';';
                document.body.appendChild(el);
                var dx = (Math.random() - 0.5) * Math.min(window.innerWidth, 700);
                g.timeline({ onComplete: function () { el.remove(); } })
                    .to(el, { x: dx * 0.4, y: -60 - Math.random() * 90, rotation: Math.random() * 360, duration: 0.4, ease: 'power2.out' })
                    .to(el, { x: dx, y: window.innerHeight * 0.6, rotation: Math.random() * 720, opacity: 0, duration: 1.2 + Math.random() * 0.5, ease: 'power1.in' });
            })();
        }
    }

    function onKey(evt) { if (evt.key === 'Escape') close(); }

    function open() {
        if (!modal || !modal.hidden) return;
        var g = gs();
        var card = modal.querySelector('.fcr-card');
        modal.hidden = false;
        document.documentElement.style.overflow = 'hidden';
        document.addEventListener('keydown', onKey);

        if (g) {
            g.from(modal, { opacity: 0, duration: 0.3 });
            g.from(card, { scale: 0.6, y: 30, opacity: 0, duration: 0.7, ease: 'elastic.out(1, .6)', clearProps: 'transform,opacity' });
            // Выпускница «подпрыгивает» — и в этот момент конфетти.
            g.from(modal.querySelector('.fcr-mascot'), { y: 24, scale: 0.7, opacity: 0, duration: 0.5, delay: 0.25, ease: 'back.out(2.2)', clearProps: 'transform,opacity',
                onComplete: function () { if (navigator.vibrate) navigator.vibrate(15); sparks(card); } });
            g.from(modal.querySelector('.fcr-say'), { y: 10, opacity: 0, duration: 0.35, delay: 0.55, ease: 'power2.out', clearProps: 'transform,opacity' });
            g.from(modal.querySelectorAll('.fcr-option, .fcr-later, .fcr-note'),
                { y: 14, opacity: 0, duration: 0.35, delay: 0.7, stagger: 0.08, ease: 'power2.out', clearProps: 'transform,opacity' });
        }
    }

    function close() {
        if (!modal || modal.hidden) return;
        try { localStorage.setItem(DISMISS_KEY, today()); } catch (e) {}
        document.removeEventListener('keydown', onKey);
        var g = gs();
        var done = function () { modal.hidden = true; modal.style.opacity = ''; document.documentElement.style.overflow = ''; };
        g ? g.to(modal, { opacity: 0, duration: 0.25, onComplete: done }) : done();
    }

    if (modal) {
        // Поверх всего, вне подменяемых htmx областей.
        document.body.appendChild(modal);
        modal.querySelector('[data-career-later]').addEventListener('click', close);
        modal.addEventListener('click', function (evt) { if (evt.target === modal) close(); });

        // Кнопка в карточке кормления — карточка пересоздаётся htmx-свапом,
        // поэтому делегированием.
        document.addEventListener('click', function (evt) {
            if (evt.target.closest('[data-career-open]')) open();
        });

        // Стала выпускницей прямо сейчас — окно после анимации левел-апа
        // (баннер «Новый уровень!» живёт ~3 с).
        document.body.addEventListener('fish-level-up', function (evt) {
            if (evt.detail && evt.detail.chooseCareer) setTimeout(open, 3200);
        });

        var dismissed = null;
        try { dismissed = localStorage.getItem(DISMISS_KEY); } catch (e) {}
        if (modal.dataset.autoOpen === '1' && dismissed !== today()) {
            document.addEventListener('DOMContentLoaded', function () { setTimeout(open, 600); });
        }
    }

    // Только что выбрали — баннер с профессией в рамке маскота (стили
    // .fish-levelup-banner — в dashboard.blade.php).
    @if(session('fish_career_chosen'))
        document.addEventListener('DOMContentLoaded', function () {
            var mascot = document.getElementById('greeting-mascot');
            if (!mascot) return;
            var banner = document.createElement('div');
            banner.className = 'fish-levelup-banner';
            var title = document.createElement('span');
            title.className = 'fish-levelup-banner-title';
            title.textContent = @json('Профессия: '.session('fish_career_chosen'));
            banner.appendChild(title);
            mascot.appendChild(banner);
            var g = gs();
            if (!g) {
                setTimeout(function () { banner.remove(); }, 3000);
                return;
            }
            g.fromTo(banner, { y: 10, autoAlpha: 0, scale: .85 }, { y: 0, autoAlpha: 1, scale: 1, duration: .4, delay: .3, ease: 'back.out(2)' });
            g.to(banner, { autoAlpha: 0, y: -6, duration: .35, delay: 3.2, onComplete: function () { banner.remove(); } });
        });
    @endif
})();
</script>
