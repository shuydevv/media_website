{{-- Плеер Kinescope рядом с нашим чатом (.lc-layout) на ПК: свой полный экран
     ему не разрешаем — он развернул бы только фрейм, без чата, и Kinescope тогда
     прячет свою кнопку. Вместо неё кнопка в углу видео (public/js/live-chat.js,
     «Видео с чатом на весь экран»). API плеера сам дописывает fullscreen в allow
     фрейма — свойства allow/allowFullscreen подменены, чтобы он не смог.
     Вызывать до того, как фрейму проставлен src / до factory.create(). --}}
<script>
window.lcNoNativeFullscreen = window.lcNoNativeFullscreen || function (frame) {
  if (!frame || !frame.closest('.lc-layout') || window.matchMedia('(hover: none)').matches) return;
  const strip = (v) => String(v || '').split(';').map((x) => x.trim()).filter((x) => x && x !== 'fullscreen').join('; ');
  frame.setAttribute('allow', strip(frame.getAttribute('allow')));
  frame.removeAttribute('allowfullscreen');
  try {
    Object.defineProperty(frame, 'allow', { configurable: true, get() { return frame.getAttribute('allow'); }, set(v) { frame.setAttribute('allow', strip(v)); } });
    Object.defineProperty(frame, 'allowFullscreen', { configurable: true, get() { return false; }, set() {} });
  } catch (e) { /* старый браузер — останется полный экран Kinescope */ }
};
</script>
