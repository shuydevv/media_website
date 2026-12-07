{{-- Стрелка "назад" в шапке — рендерится только если конкретная страница
     задала @section('back_url', ...) (см. layouts/main.blade.php). Каждая
     страница сама решает, куда вести (дашборд, страница курса и т.п.) — не
     history.back(), поэтому это обычная ссылка: работает без JS, открывается
     в новой вкладке, доступна с клавиатуры.

     Тот же приём с обычным <style> вместо Tailwind-классов и position:
     absolute + top: 50% / translateY, что и у колокольчика
     (partials/student-notification-bell.blade.php) — тот же браузер, та же
     ненадёжность части Tailwind-классов в этом хедере. Левая сторона
     #site-header-row, колокольчик — правая, друг другу не мешают. --}}
<style>
    #student-back-button {
        position: absolute;
        left: 16px;
        top: 50%;
        transform: translateY(-50%);
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        background: rgb(var(--d-surface, 255 255 255));
        border: 1px solid rgb(var(--c-gray-200, 229 231 235));
        box-shadow: 0 1px 2px rgba(0, 0, 0, .05);
        color: rgb(var(--c-zinc-700, 63 63 70));
        text-decoration: none;
        transition: color .15s ease, background-color .15s ease;
        z-index: 20;
    }
    #student-back-button:hover {
        color: rgb(var(--c-zinc-900, 24 24 27));
        background: rgb(var(--c-gray-50, 249 250 251));
    }
</style>
<a id="student-back-button" href="@yield('back_url')" aria-label="Назад">
    <x-icon name="chevron-left" width="18" height="18" />
</a>
