{{--
    «Приглушить видео» — только в тёмной теме (днём скрыт). Приглушение —
    фильтр яркости на плеере Kinescope (app.css, класс video-dim на <html>);
    состояние — window.ptTheme (partials/theme-head), хранится в браузере.
--}}
<label class="video-dim-toggle">
    <input type="checkbox" class="video-dim-input">
    <span class="video-dim-track"><span class="video-dim-knob"></span></span>
    <span>Приглушить видео</span>
</label>
<style>
    .video-dim-toggle { display: none; }
    html.theme-dark .video-dim-toggle {
        display: inline-flex; align-items: center; gap: 10px;
        margin-bottom: 12px; font-size: 14px; color: rgb(var(--c-gray-600));
        cursor: pointer; user-select: none;
    }
    .video-dim-input { position: absolute; opacity: 0; width: 1px; height: 1px; }
    .video-dim-track {
        position: relative; width: 36px; height: 20px; border-radius: 999px;
        background: rgb(var(--c-gray-300)); transition: background-color .15s ease;
    }
    .video-dim-knob {
        position: absolute; top: 2px; left: 2px; width: 16px; height: 16px; border-radius: 50%;
        background: #fff; transition: transform .15s ease;
    }
    .video-dim-input:checked + .video-dim-track { background: rgb(var(--c-blue-500)); }
    .video-dim-input:checked + .video-dim-track .video-dim-knob { transform: translateX(16px); }
    .video-dim-input:focus-visible + .video-dim-track { outline: 2px solid rgb(var(--c-blue-400)); outline-offset: 2px; }
</style>
<script>
    document.querySelectorAll('.video-dim-input').forEach(function (input) {
        if (!window.ptTheme) return;
        input.checked = window.ptTheme.videoDim();
        input.addEventListener('change', function () {
            window.ptTheme.setVideoDim(input.checked);
        });
    });
</script>
