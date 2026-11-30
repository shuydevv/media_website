{{-- Плеер Kinescope рядом с нашим чатом (.lc-layout) на ПК. Свой полный экран
     плеер разворачивает только фрейм — чат пропадал, а поверх чужого
     полноэкранного фрейма браузер ничего нажимать не даёт. Поэтому настоящий
     полный экран фрейму не разрешаем, а плеер создаём с
     behavior.fullscreenFallback: 'pseudo' — тогда его кнопка «Во весь экран»
     остаётся, плеер сообщает о нажатии (FullscreenChange, type pseudo), и
     public/js/live-chat.js разворачивает на весь экран видео вместе с чатом.
     API плеера сам дописывает fullscreen в allow фрейма — свойства
     allow/allowFullscreen подменены, чтобы он не смог.
     Вызывать до factory.create(); в create передать behavior: lcPlayerBehavior(frame). --}}
<script>
window.lcNoNativeFullscreen = window.lcNoNativeFullscreen || function (frame) {
  if (!frame || !frame.closest('.lc-layout') || window.matchMedia('(hover: none)').matches) return false;
  const strip = (v) => String(v || '').split(';').map((x) => x.trim()).filter((x) => x && x !== 'fullscreen').join('; ');
  try {
    Object.defineProperty(frame, 'allow', { configurable: true, get() { return frame.getAttribute('allow'); }, set(v) { frame.setAttribute('allow', strip(v)); } });
    Object.defineProperty(frame, 'allowFullscreen', { configurable: true, get() { return false; }, set() {} });
  } catch (e) { return false; } // старый браузер — остаётся обычный полный экран Kinescope
  frame.setAttribute('allow', strip(frame.getAttribute('allow')));
  frame.removeAttribute('allowfullscreen');
  frame.dataset.lcFs = '1';
  return true;
};
window.lcPlayerBehavior = window.lcPlayerBehavior || function (frame) {
  return frame && frame.dataset.lcFs ? { fullscreenFallback: 'pseudo' } : undefined;
};
</script>
