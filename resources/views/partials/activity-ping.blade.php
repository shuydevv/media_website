{{-- Время на платформе: раз в минуту — отметка, но только если вкладка на
     экране и ученик недавно что-то делал (мышь, клавиатура, касание).
     Забытая вкладка не считается. Видео считают отметки плеера
     (watch-tracker), клики внутри iframe отсюда не видны. Событие scroll не
     слушаем: чат прокручивает себя сам. Запись — TrackStudentActivity. --}}
<script>
(function () {
    if (window.__activityPing) return;
    window.__activityPing = true;
    const IDLE_MS = 3 * 60 * 1000; // столько можно молча читать задание
    let lastInput = Date.now();
    ['pointerdown', 'pointermove', 'keydown', 'wheel', 'touchstart', 'touchmove'].forEach(function (type) {
        window.addEventListener(type, function () { lastInput = Date.now(); }, { passive: true, capture: true });
    });
    setInterval(function () {
        if (document.visibilityState !== 'visible' || Date.now() - lastInput > IDLE_MS) return;
        fetch(@json(route('session.active')), { headers: { 'Accept': 'application/json' } }).catch(function () {});
    }, 60 * 1000);
})();
</script>
