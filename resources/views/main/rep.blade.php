{{-- Лендинг poltavskiy_site_2027, перенесённый на /rep. Картинки, видео и шрифты — public/{img,video,fonts}/rep. --}}
<!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Репетитор ЕГЭ по обществознанию Александр Полтавский</title>
<meta name="description" content="Готовлю к ЕГЭ по обществознанию и истории на 85+ баллов, даже с нуля. Живые онлайн-занятия, PDF-конспекты и проверка каждой домашки. Первое занятие — бесплатно.">
<link rel="canonical" href="{{ route('main.rep') }}">

<!-- Превью ссылки в Telegram, ВК, WhatsApp -->
<meta property="og:type" content="website">
<meta property="og:locale" content="ru_RU">
<meta property="og:site_name" content="Александр Полтавский — репетитор ЕГЭ">
<meta property="og:url" content="{{ route('main.rep') }}">
<meta property="og:title" content="Репетитор ЕГЭ по обществознанию Александр Полтавский">
<meta property="og:description" content="Готовлю к ЕГЭ на 85+ баллов, даже с нуля. Живые онлайн-занятия. Первое занятие — бесплатно.">
<meta property="og:image" content="{{ asset('img/rep/og-image.jpg') }}">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">

<!-- Иконка сайта -->
<link rel="icon" href="/favicon.ico?v=2" sizes="any">
<link rel="icon" type="image/png" sizes="32x32" href="/img/rep/favicon-32.png">
<link rel="apple-touch-icon" href="/img/rep/apple-touch-icon.png">
<meta name="theme-color" content="#0D47D9">
<script src="https://cdn.tailwindcss.com"></script>
<!-- Yandex.Metrika counter -->
<script type="text/javascript">
    (function(m,e,t,r,i,k,a){
        m[i]=m[i]||function(){(m[i].a=m[i].a||[]).push(arguments)};
        m[i].l=1*new Date();
        for (var j = 0; j < document.scripts.length; j++) {if (document.scripts[j].src === r) { return; }}
        k=e.createElement(t),a=e.getElementsByTagName(t)[0],k.async=1,k.src=r,a.parentNode.insertBefore(k,a)
    })(window, document,'script','https://mc.yandex.ru/metrika/tag.js?id=104147441', 'ym');

    ym(104147441, 'init', {ssr:true, webvisor:true, clickmap:true, ecommerce:"dataLayer", referrer: document.referrer, url: location.href, accurateTrackBounce:true, trackLinks:true});
</script>
<noscript><div><img src="https://mc.yandex.ru/watch/104147441" style="position:absolute; left:-9999px;" alt="" /></div></noscript>
<!-- /Yandex.Metrika counter -->
<style>
  @font-face {
    font-family: 'Golos Text';
    src: url('/fonts/rep/golos-text_regular.woff2') format('woff2'),
         url('/fonts/rep/golos-text_regular.woff') format('woff');
    font-weight: 400;
    font-style: normal;
  }
  @font-face {
    font-family: 'Golos Text';
    src: url('/fonts/rep/golos-text_medium.woff2') format('woff2'),
         url('/fonts/rep/golos-text_medium.woff') format('woff');
    font-weight: 500;
    font-style: normal;
  }
  @font-face {
    font-family: 'Golos Text';
    src: url('/fonts/rep/golos-text_demibold.woff2') format('woff2'),
         url('/fonts/rep/golos-text_demibold.woff') format('woff');
    font-weight: 700;
    font-style: normal;
  }
</style>
<script>
  tailwind.config = {
    theme: {
      extend: {
        fontFamily: { golos: ['Golos Text', 'sans-serif'] },
        colors: {
          blue: { DEFAULT: '#0D47D9', light: '#4C7AFF', pale: '#EBF0FF' },
          yellow: { DEFAULT: '#FFBE00', pale: '#FFF8DC' },
        },
        borderRadius: { '2xl': '16px', '3xl': '24px' },
      }
    }
  }
</script>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Caveat:wght@600&display=swap" rel="stylesheet">
<style>
/* ===== HERO — ПК: в той же стилистике, что мобилка ===== */
#hero .hero-accent, #trial-section .hero-accent { color: #0D47D9; }
/* бонус под кнопкой: превью конспектов + подпись */
.hero-bonus { display: flex; align-items: center; gap: 14px; }
.hero-bonus img { width: 112px; height: auto; flex-shrink: 0; filter: drop-shadow(0 6px 14px rgba(13,71,217,0.14)); }
.hero-bonus-text { font-size: 14px; line-height: 1.4; color: #4B5563; }
.hero-bonus-text b { color: #111827; font-weight: 600; }
@media (min-width: 769px) {
  #hero {
    min-height: min(calc(100vh - 53px), 820px) !important; /* минус высота шапки */
    padding-top: 40px !important; padding-bottom: 40px !important;
    gap: 40px !important;
    grid-template-columns: 1.05fr 1fr !important;
  }
  /* общее правило выше режет overflow — на ПК из-за этого обрезалась тень кнопки */
  #hero > div.flex:first-child { overflow: visible !important; padding-bottom: 12px; }
  #hero h1 {
    font-size: clamp(36px, 3.4vw, 50px) !important; line-height: 1.1 !important;
    letter-spacing: -1.5px !important; margin-bottom: 22px !important;
  }
  #hero .hero-sub { font-size: 19px; max-width: 540px; margin-bottom: 30px; }
  #hero .hero-benefits { gap: 16px; margin-bottom: 40px; }
  #hero .hero-benefits li > span:first-child { width: 46px; height: 46px; border-radius: 14px; }
  #hero .hero-benefits li > span:first-child svg { width: 22px; height: 22px; }
  #hero .hero-benefits li > span:last-child { font-size: 19px; }

  #hero .hero-cta {
    padding: 20px 34px 20px 20px; border-radius: 22px; font-size: 20px;
    background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
    box-shadow: 0 0 0 7px rgba(13,71,217,0.10), 0 16px 34px rgba(13,71,217,0.32);
  }
  #hero .hero-cta:hover { opacity: 1; transform: translateY(-2px); box-shadow: 0 0 0 9px rgba(13,71,217,0.14), 0 20px 40px rgba(13,71,217,0.38); }
  #hero .hero-cta-emoji {
    width: 48px; height: 48px; border-radius: 50%; flex-shrink: 0; background: rgba(255,255,255,0.18);
    display: flex; align-items: center; justify-content: center; font-size: 24px;
  }

  .hero-bonus { margin-top: 6px; max-width: 540px; gap: 18px; }
  .hero-bonus img { width: 150px; }
  .hero-bonus-text { font-size: 16px; }

  /* правая часть */
  /* прижат к верху колонки, а не по центру — левая колонка выше из-за блока со шпаргалками */
  .hero-d-visual { position: relative; height: min(640px, 78vh, 46vw); min-height: 420px; align-self: start; }
  .hero-d-blob {
    position: absolute; left: 50%; bottom: 6%; transform: translateX(-50%);
    /* размер от высоты контейнера — иначе на широких экранах круг выше блока и срезается сверху */
    height: 90%; width: auto; max-width: 100%; aspect-ratio: 1; border-radius: 50%;
    background: radial-gradient(circle at 35% 30%, #F3F6FF 0%, #E3EBFF 55%, #D3E0FF 100%);
  }
  .hero-d-photo {
    position: absolute; left: 50%; bottom: 0; transform: translateX(-50%);
    height: 100%; width: auto; max-width: none;
  }
  .hero-d-stage {
    position: absolute; inset: 0;
    -webkit-mask-image: linear-gradient(to bottom, #000 82%, transparent 100%);
            mask-image: linear-gradient(to bottom, #000 82%, transparent 100%);
  }
  .hero-d-sign {
    position: absolute; top: 4%; right: 0; z-index: 3;
    font-family: 'Caveat', cursive; font-size: 30px; line-height: 1; color: #0D47D9;
    text-align: center; transform: rotate(-6deg);
  }
  .hero-d-sign svg { display: block; width: 34px; height: 40px; margin: 4px 0 0 18px; }

  .hero-d-card {
    position: absolute; z-index: 3;
    display: flex; align-items: center; gap: 12px;
    background: rgba(255,255,255,0.92); backdrop-filter: blur(8px); -webkit-backdrop-filter: blur(8px);
    border: 1px solid #EEF2FB; border-radius: 18px; padding: 12px 18px 12px 12px;
    box-shadow: 0 12px 32px rgba(13,71,217,0.12);
    animation: heroFloat 6s ease-in-out infinite;
  }
  .hero-d-card-icon {
    width: 44px; height: 44px; border-radius: 12px; background: #EBF0FF;
    display: flex; align-items: center; justify-content: center; font-size: 22px; flex-shrink: 0;
  }
  .hero-d-card-icon--avito { background: #F5F7FB; }
  .hero-d-card-icon--avito svg { width: 26px; height: 26px; }
  .hero-d-card-num { font-size: 18px; font-weight: 700; color: #111827; line-height: 1.2; }
  .hero-d-card-label { font-size: 13px; color: #6B7280; line-height: 1.3; }

  .hero-d-card--avito { top: 44%; left: -9%; }
  .hero-d-card--since { top: 50%; right: -3%; animation-delay: -2s; }
  .hero-d-card--lesson {
    bottom: 9%; left: 4%; padding: 10px 18px 10px 10px; cursor: pointer; font: inherit;
    animation: none; /* не качается — по кнопке должно быть легко попасть */
    transition: transform .2s, box-shadow .2s;
  }
  .hero-d-card--lesson:hover { transform: translateY(-2px); box-shadow: 0 16px 36px rgba(13,71,217,0.18); }
  .hero-d-lesson-play {
    width: 40px; height: 40px; border-radius: 50%; flex-shrink: 0;
    display: flex; align-items: center; justify-content: center;
    background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
  }
  .hero-d-lesson-play svg { margin-left: 2px; }
  .hero-d-lesson-text { font-size: 15px; font-weight: 600; color: #111827; }

  @keyframes heroFloat { 0%,100% { transform: translateY(0); } 50% { transform: translateY(-8px); } }
  @media (prefers-reduced-motion: reduce) { .hero-d-card { animation: none; } }
}

/* ===== ПОШАГОВАЯ ЗАПИСЬ НА ПРОБНОЕ (формы #signup-form и #lead-form) ===== */
/* прогресс: кнопка «назад» + три сегмента + «Шаг N из 3» */
.ts-progress { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; }
.ts-back {
  width: 32px; height: 32px; flex-shrink: 0; border-radius: 10px; border: 0; cursor: pointer;
  display: flex; align-items: center; justify-content: center;
  background: #F3F4F6; color: #374151; transition: background .15s, color .15s, opacity .15s;
}
.ts-back:hover { background: #EBF0FF; color: #0D47D9; }
.ts-back svg { width: 16px; height: 16px; }
.ts-back[disabled] { display: none; }
.ts-segs { flex: 1; display: flex; gap: 6px; }
.ts-segs i { flex: 1; height: 5px; border-radius: 999px; background: #E9EEF9; transition: background .3s; }
.ts-segs i.on { background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%); }
.ts-progress-text { font-size: 12px; font-weight: 600; color: #9CA3AF; white-space: nowrap; }

.ts-step[hidden] { display: none; }
.ts-step { animation: tsIn .28s ease both; }
.ts-step.ts-step--back { animation-name: tsInBack; }
@keyframes tsIn { from { opacity: 0; transform: translateX(14px); } to { opacity: 1; transform: none; } }
@keyframes tsInBack { from { opacity: 0; transform: translateX(-14px); } to { opacity: 1; transform: none; } }
@media (prefers-reduced-motion: reduce) { .ts-step { animation: none; } }

.ts-q { display: block; margin-bottom: 14px; font-size: 18px; font-weight: 700; line-height: 1.3; color: #111827; }


/* варианты ответа — карточки-строки с иконкой слева и стрелкой справа */
.ts-options { display: flex; flex-direction: column; gap: 8px; }
.ts-opt {
  display: flex; align-items: center; gap: 12px; width: 100%; text-align: left;
  padding: 12px 14px; border-radius: 16px; border: 1.5px solid #E8ECF4; background: #fff;
  font-size: 15px; font-weight: 600; color: #111827; cursor: pointer;
  transition: border-color .15s, background .15s, transform .15s, box-shadow .15s;
}
.ts-opt:hover { border-color: #0D47D9; background: #F7F9FF; box-shadow: 0 6px 16px rgba(13,71,217,0.08); }
.ts-opt:active { transform: scale(0.99); }
.ts-opt:focus-visible { outline: 3px solid rgba(13,71,217,0.25); outline-offset: 2px; }
.ts-opt.is-picked { border-color: #0D47D9; background: #F3F6FF; }
.ts-opt--text { padding: 14px 16px; }
.ts-opt-icon {
  width: 38px; height: 38px; flex-shrink: 0; border-radius: 12px; background: #F3F6FF;
  display: flex; align-items: center; justify-content: center; font-size: 19px;
}
.ts-opt-icon img { width: 30px; height: 30px; }
.ts-opt-text { flex: 1; min-width: 0; }
.ts-opt-arrow { width: 18px; height: 18px; flex-shrink: 0; color: #C3CBDA; transition: color .15s, transform .15s; }
.ts-opt:hover .ts-opt-arrow { color: #0D47D9; transform: translateX(2px); }

/* шаг 3: выбранное раньше — чипсы, по клику можно поменять */
.ts-chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 14px; }
.ts-chip {
  display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px 5px 8px; border: 0; border-radius: 999px;
  background: #F3F6FF; color: #0D47D9; font-size: 12px; font-weight: 600; cursor: pointer; transition: background .15s;
}
.ts-chip:hover { background: #E3EBFF; }
.ts-chip img { width: 16px; height: 16px; }
.ts-chip svg { width: 11px; height: 11px; opacity: .6; }

.ts-field { position: relative; }
.ts-field img { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); width: 24px; height: 24px; pointer-events: none; }
.ts-input {
  width: 100%; box-sizing: border-box; padding: 15px 14px 15px 48px; border-radius: 14px;
  font-size: 16px; border: 1.5px solid #E5E7EB; background: #F9FAFB; color: #111827;
  transition: border-color .15s, background .15s, box-shadow .15s;
}
.ts-input::placeholder { color: #A8AFBD; }
.ts-input:focus { outline: none; border-color: #0D47D9; background: #fff; box-shadow: 0 0 0 4px rgba(13,71,217,0.10); }
.ts-input.is-invalid { border-color: #EF4444; box-shadow: 0 0 0 4px rgba(239,68,68,0.10); }
.ts-error { margin-top: 6px; font-size: 13px; color: #DC2626; }
.ts-error[hidden] { display: none; }

.ts-warn {
  display: flex; gap: 10px; margin-top: 12px; padding: 11px 13px; border-radius: 14px;
  background: #FFF8EB; border: 1px solid #FDE7BF; color: #8A4B0B; font-size: 13px; line-height: 1.45;
}
.ts-warn svg { width: 18px; height: 18px; flex-shrink: 0; margin-top: 1px; color: #F59E0B; }

.ts-submit {
  display: flex; align-items: center; justify-content: center; gap: 8px;
  width: 100%; margin-top: 16px; padding: 16px; border: 0; border-radius: 14px; cursor: pointer;
  font-size: 16px; font-weight: 700; color: #fff; background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
  box-shadow: 0 10px 24px rgba(13,71,217,0.28); transition: transform .15s, box-shadow .15s, opacity .15s;
}
.ts-submit:hover { transform: translateY(-1px); box-shadow: 0 14px 28px rgba(13,71,217,0.34); }
.ts-submit svg { width: 18px; height: 18px; }
.ts-submit[disabled] { opacity: .7; cursor: default; transform: none; }
.ts-spinner { width: 18px; height: 18px; border-radius: 50%; border: 2.5px solid rgba(255,255,255,0.4); border-top-color: #fff; animation: tsSpin .7s linear infinite; }
@keyframes tsSpin { to { transform: rotate(360deg); } }
.ts-consent { margin-top: 10px; font-size: 12px; line-height: 1.4; color: #9CA3AF; text-align: center; }
.ts-consent a { color: inherit; text-decoration: underline; }


/* Форма внизу страницы: колонка с формой в потоке, а не поверх фона, чтобы самый высокий
   (3-й) шаг не обрезался. Высота блока зафиксирована под 3-й шаг — фото слева не меняет
   размер при переходе между шагами, короткие шаги просто центрируются. */
@media (min-width: 769px) {
  /* align-items: stretch — белая карточка всегда на всю высоту колонки (фиксированная),
     содержимое прижато к верху, чтобы заголовок не прыгал между шагами */
  #cta .absolute.top-0.right-0.bottom-0 { position: relative !important; margin-left: 45%; height: 620px; align-items: stretch !important; }
}

/* ===== ОКНО ЗАПИСИ (#signupModal) ===== */
#signupModal { background: rgba(15,23,42,0.55); backdrop-filter: blur(4px); -webkit-backdrop-filter: blur(4px); padding: 16px; }
#signupModal.open .signup-sheet { animation: signupIn .25s ease both; }
@keyframes signupIn { from { opacity: 0; transform: translateY(12px) scale(.98); } to { opacity: 1; transform: none; } }
@keyframes signupUp { from { opacity: 0; transform: translateY(40px); } to { opacity: 1; transform: none; } }
.signup-sheet { width: 420px !important; max-width: 100%; max-height: calc(100vh - 32px); overflow-y: auto !important; border-radius: 28px !important; box-shadow: 0 30px 80px rgba(15,23,42,0.30); }
.signup-body { padding: 24px 26px 26px; }
.signup-close {
  position: absolute; top: 16px; right: 16px; z-index: 2; width: 34px; height: 34px; border: 0; border-radius: 50%;
  display: flex; align-items: center; justify-content: center; cursor: pointer;
  background: #F3F4F6; color: #6B7280; transition: background .15s, color .15s;
}
.signup-close:hover { background: #E5E7EB; color: #111827; }
.signup-close svg { width: 16px; height: 16px; }
.signup-teacher { display: flex; align-items: center; gap: 12px; margin-bottom: 16px; padding-right: 40px; }
.signup-avatar { width: 46px; height: 46px; flex-shrink: 0; border-radius: 50%; overflow: hidden; background: radial-gradient(circle at 35% 30%, #F3F6FF 0%, #D3E0FF 100%); }
/* фото — вырез по пояс, поэтому увеличиваем и показываем лицо */
.signup-avatar img { width: 100%; height: 100%; object-fit: cover; object-position: center top; transform: scale(1.6); transform-origin: center 18%; }
.signup-teacher-name { font-size: 14px; font-weight: 700; color: #111827; }
.signup-teacher-note { display: flex; align-items: center; gap: 6px; font-size: 12px; color: #6B7280; }
.signup-teacher-note i { width: 7px; height: 7px; border-radius: 50%; background: #22C55E; box-shadow: 0 0 0 3px rgba(34,197,94,0.18); }
.signup-teacher-note--pill { display: inline-flex; margin-bottom: 22px; padding: 6px 12px; border-radius: 999px; background: #F0FDF4; color: #15803D; font-weight: 600; }
.signup-title { margin-bottom: 18px; font-size: 22px; font-weight: 700; line-height: 1.25; letter-spacing: -0.3px; color: #111827; }
.signup-tariff { margin: -8px 0 16px; padding: 8px 12px; border-radius: 10px; background: #EBF0FF; color: #0D47D9; font-size: 13px; font-weight: 700; }

@media (max-width: 768px) {
  /* на телефоне окно выезжает снизу, как системная шторка */
  #signupModal { align-items: flex-end; padding: 0; }
  #signupModal.open .signup-sheet { animation-name: signupUp; }
  .signup-sheet { width: 100% !important; max-height: 92vh; border-radius: 24px 24px 0 0 !important; }
  .signup-sheet::before { content: ''; display: block; width: 40px; height: 4px; margin: 10px auto 0; border-radius: 999px; background: #E5E7EB; }
  .signup-body { padding: 14px 18px calc(22px + env(safe-area-inset-bottom)); }
  .signup-close { top: 18px; right: 14px; }
  .signup-title { font-size: 20px; margin-bottom: 16px; }
  .ts-q { font-size: 17px; }
  .signup-teacher-note--pill { margin-bottom: 16px; }
}

/* ===== ПОДВАЛ: документы и реквизиты ===== */
.footer-legal {
  display: grid; grid-template-columns: 1.2fr 1fr 1fr; gap: 32px;
  margin-top: 32px; padding-top: 32px; border-top: 1px solid rgba(255,255,255,0.08);
  font-size: 13px; line-height: 1.5; color: rgba(255,255,255,0.45);
}
.footer-legal-title { font-size: 14px; font-weight: 600; color: #fff; margin-bottom: 14px; }
.footer-legal p { margin-bottom: 10px; }
.footer-legal a { display: block; margin-bottom: 8px; color: rgba(255,255,255,0.45); text-decoration: none; transition: color .2s; }
.footer-legal p a { display: inline; margin: 0; }
.footer-legal a:hover { color: #fff; }
@media (max-width: 768px) {
  .footer-legal { grid-template-columns: 1fr; gap: 24px; }
}

/* ===== ШАПКА (только ПК) ===== */
.site-header { display: none; }
@media (min-width: 769px) {
  html { scroll-padding-top: 72px; } /* якоря не уезжают под закреплённую шапку */
  .site-header {
    display: block; position: sticky; top: 0; z-index: 50;
    background: rgba(255,255,255,0.85); backdrop-filter: blur(12px); -webkit-backdrop-filter: blur(12px);
    border-bottom: 1px solid #EEF2FB;
  }
  .site-header-inner {
    max-width: 80rem; margin: 0 auto; padding: 8px 32px;
    display: flex; align-items: center; gap: 40px;
  }
  .site-header-logo { font-size: 17px; font-weight: 700; color: #111827; text-decoration: none; white-space: nowrap; }
  .site-header-logo span { color: #0D47D9; }
  .site-header-nav { display: flex; gap: 28px; margin-left: auto; }
  .site-header-nav a { font-size: 14px; font-weight: 500; color: #4B5563; text-decoration: none; transition: color .2s; white-space: nowrap; }
  .site-header-nav a:hover { color: #0D47D9; }
  .site-header-cta {
    padding: 8px 18px; border-radius: 12px; color: #fff; font-size: 14px; font-weight: 600;
    background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
    box-shadow: 0 6px 16px rgba(13,71,217,0.25); transition: transform .2s, box-shadow .2s;
  }
  .site-header-cta:hover { transform: translateY(-1px); box-shadow: 0 10px 22px rgba(13,71,217,0.32); }
}

/* ===== ПРЕВЬЮ УРОКА в «Разбираем тему онлайн»: плей + рукописная подпись со стрелкой ===== */
.lesson-preview { position: relative; cursor: pointer; }
/* затемняем само видео, а не накладываем слой поверх — так подпись и кнопка гарантированно над ним */
.lesson-preview video { filter: brightness(0.88); }
.lesson-play {
  position: absolute; top: 50%; left: 50%; z-index: 2; transform: translate(-50%,-50%);
  width: 84px; height: 84px; border-radius: 50%; color: #fff;
  display: flex; align-items: center; justify-content: center;
  background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
  box-shadow: 0 0 0 10px rgba(13,71,217,0.18), 0 14px 34px rgba(13,71,217,0.40);
  transition: transform .2s, box-shadow .2s;
}
.lesson-play svg { width: 34px; height: 34px; margin-left: 4px; }
.lesson-play::before { /* мягкая пульсация, как приглашение нажать */
  content: ''; position: absolute; inset: 0; border-radius: 50%;
  border: 2px solid rgba(13,71,217,0.45); animation: lessonPulse 2s ease-out infinite;
}
.lesson-preview:hover .lesson-play { transform: translate(-50%,-50%) scale(1.07); box-shadow: 0 0 0 14px rgba(13,71,217,0.22), 0 18px 40px rgba(13,71,217,0.45); }
@keyframes lessonPulse { 0% { transform: scale(1); opacity: 1; } 100% { transform: scale(1.7); opacity: 0; } }
.lesson-hint {
  position: absolute; z-index: 3; right: calc(50% + 40px); bottom: calc(50% + 30px);
  display: flex; flex-direction: column; align-items: flex-end; text-align: right;
  font-family: 'Caveat', cursive; font-size: 34px; line-height: 0.95; color: #0D47D9;
  transform: rotate(4deg); pointer-events: none;
  /* белая обводка: paint-order рисует её под заливкой, чтобы буквы не истончались */
  -webkit-text-stroke: 6px #fff; paint-order: stroke fill;
}
/* стрелка отзеркалена — смотрит вниз-вправо, на кнопку; белая обводка — нижний слой путей (.outline) */
.lesson-hint svg { width: 58px; height: 48px; margin: 2px -14px 0 0; transform: scaleX(-1); }
.lesson-hint svg .outline { stroke: #fff; stroke-width: 7; }
@media (max-width: 768px) {
  .lesson-play { width: 60px; height: 60px; box-shadow: 0 0 0 7px rgba(13,71,217,0.18), 0 10px 24px rgba(13,71,217,0.40); }
  .lesson-play svg { width: 26px; height: 26px; margin-left: 3px; }
  .lesson-hint { display: none; }
}
@media (prefers-reduced-motion: reduce) { .lesson-play::before { animation: none; } }

/* ===== ПРОБНОЕ ЗАНЯТИЕ ===== */
.trial-card {
  position: relative; overflow: hidden;
  background: linear-gradient(160deg, #F3F6FF 0%, #E8EEFF 100%);
  border: 1px solid #DCE5FF; border-radius: 32px; padding: 56px;
}
/* декоративный круг в углу — как на первом экране */
.trial-card::before {
  content: ''; position: absolute; top: -140px; right: -120px;
  width: 380px; height: 380px; border-radius: 50%;
  background: radial-gradient(circle at 35% 35%, #FFFFFF 0%, rgba(255,255,255,0) 70%);
  pointer-events: none;
}
.trial-head, .trial-list, .trial-foot { position: relative; }
.trial-list { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin: 40px 0; list-style: none; padding: 0; }
.trial-item {
  background: #fff; border-radius: 22px; padding: 28px;
  box-shadow: 0 12px 32px rgba(13,71,217,0.08);
  transition: transform .25s, box-shadow .25s;
}
.trial-item:hover { transform: translateY(-4px); box-shadow: 0 18px 40px rgba(13,71,217,0.14); }
.trial-num {
  width: 48px; height: 48px; border-radius: 14px; margin-bottom: 20px;
  display: flex; align-items: center; justify-content: center;
  background: #F5F8FF; color: #0D47D9; border: 2px solid #0D47D9;
  font-size: 20px; font-weight: 700;
}
.trial-item p { font-size: 18px; line-height: 1.45; color: #4B5563; }
.trial-item b { color: #111827; font-weight: 600; }
.trial-foot { display: flex; align-items: center; gap: 28px; flex-wrap: wrap; }
.trial-cta {
  padding: 18px 34px; border-radius: 18px; color: #fff; font-size: 18px; font-weight: 600;
  background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
  box-shadow: 0 0 0 6px rgba(13,71,217,0.10), 0 14px 30px rgba(13,71,217,0.30);
  transition: transform .2s, box-shadow .2s;
}
.trial-cta:hover { transform: translateY(-2px); box-shadow: 0 0 0 8px rgba(13,71,217,0.14), 0 18px 36px rgba(13,71,217,0.36); }
.trial-gift { display: flex; align-items: center; gap: 12px; font-size: 15px; color: #4B5563; }
.trial-gift img { width: 90px; height: auto; filter: drop-shadow(0 6px 14px rgba(13,71,217,0.14)); }
.trial-gift b { color: #0D47D9; font-weight: 600; }

@media (max-width: 768px) {
  #trial-section { padding-left: 16px !important; padding-right: 16px !important; }
  /* на мобилке без вложенности: ни внешней плашки, ни карточек — простой список с разделителями */
  .trial-card { padding: 0; border: 0; border-radius: 0; background: none; overflow: visible; }
  .trial-card::before { display: none; }
  .trial-list { grid-template-columns: 1fr; gap: 0; margin: 14px 0 24px; }
  .trial-item {
    display: flex; align-items: flex-start; gap: 14px; padding: 16px 0;
    background: none; border-radius: 0; box-shadow: none;
  }
  .trial-item + .trial-item { border-top: 1px solid #E5EAF5; }
  .trial-item:hover { transform: none; box-shadow: none; }
  .trial-num { width: 36px; height: 36px; border-radius: 11px; font-size: 16px; margin-bottom: 0; flex-shrink: 0; }
  .trial-item p { font-size: 15px; line-height: 1.4; padding-top: 6px; }
  .trial-foot { flex-direction: column; align-items: stretch; gap: 16px; }
  .trial-cta { width: 100%; font-size: 17px; padding: 17px 20px; }
  .trial-gift { font-size: 14px; }
  .trial-gift img { width: 80px; }
}

/* ===== HERO — мобильный первый экран: текст слева, фото-вырез справа ===== */
@media (max-width: 768px) {
  #hero > div:last-child { display: none !important; }
  #hero > div:first-child {
    position: relative;
    padding: 16px 16px 32px !important;
    background:
      radial-gradient(circle at 85% 30%, #EBF0FF 0, rgba(235,240,255,0) 60%),
      linear-gradient(180deg, #FFFFFF 0%, #F7F9FF 100%);
  }
  #hero > div:first-child > *:not(.hero-m-photo):not(.hero-m-sign) { position: relative; z-index: 2; }

  .hero-m-photo {
    position: absolute; z-index: 1;
    top: 14px; right: -90px;
    height: 360px; width: auto; max-width: none;
    pointer-events: none;
    /* растворение снизу + слева, чтобы текст лежал на чистом фоне */
    -webkit-mask-image: linear-gradient(to bottom, #000 78%, transparent 100%), linear-gradient(to right, transparent 0%, #000 42%);
    -webkit-mask-composite: source-in;
            mask-image: linear-gradient(to bottom, #000 78%, transparent 100%), linear-gradient(to right, transparent 0%, #000 42%);
            mask-composite: intersect;
  }
  .hero-m-sign {
    position: absolute; z-index: 2;
    top: 232px; right: 12px;
    font-family: 'Caveat', cursive; font-size: 20px; line-height: 1;
    color: #0D47D9; text-align: center;
    transform: rotate(-8deg);
  }

  .hero-m-stats { display: flex; gap: 8px; margin-bottom: 22px; align-items: flex-start; }
  .hero-m-stat {
    background: #fff; border-radius: 14px; padding: 7px 12px 8px; text-align: center;
    box-shadow: 0 6px 20px rgba(13,71,217,0.08); border: 1px solid #EEF2FB;
  }
  .hero-m-stat--accent { margin-top: 10px; }
  .hero-m-stat-num { font-size: 20px; font-weight: 700; letter-spacing: -0.5px; color: #111827; line-height: 1.1; }
  .hero-m-stat-label { font-size: 11px; color: #6B7280; margin-top: 1px; white-space: nowrap; }
  .hero-m-avito-head { display: flex; align-items: center; justify-content: center; gap: 5px; font-size: 12px; font-weight: 700; color: #111827; margin-bottom: 1px; }
  .hero-m-avito-logo { width: 16px; height: 16px; flex-shrink: 0; }

  #hero > div h1 {
    font-size: 1.75rem !important;
    margin-bottom: 14px !important;
    /* мягкий белый ореол — заголовок читается поверх фото */
    text-shadow: 0 0 2px #fff, 0 0 10px #fff, 0 0 18px rgba(255,255,255,0.95), 0 0 30px rgba(255,255,255,0.9);
  }
  #hero .hero-sub, #hero .hero-benefits li > span:last-child { text-shadow: 0 0 8px #fff, 0 0 16px rgba(255,255,255,0.9); }
  #hero .hero-sub { font-size: 15px; line-height: 1.45; max-width: 58%; margin-bottom: 20px; }

  #hero .hero-benefits { max-width: 68%; gap: 12px; margin-bottom: 26px; }
  #hero .hero-benefits li { align-items: flex-start; gap: 10px; }
  #hero .hero-benefits li > span:first-child { width: 30px; height: 30px; border-radius: 50%; }
  #hero .hero-benefits li > span:first-child svg { width: 16px; height: 16px; }
  #hero .hero-benefits li > span:last-child { font-size: 15px; padding-top: 4px; }

  #hero .hero-cta {
    justify-content: flex-start; text-align: left;
    font-size: 17px; line-height: 1.25; padding: 18px 20px; border-radius: 22px;
    background: linear-gradient(135deg, #0D47D9 0%, #4C7AFF 100%);
    box-shadow: 0 0 0 6px rgba(13,71,217,0.12), 0 12px 28px rgba(13,71,217,0.35);
    margin-bottom: 0;
  }
  #hero .hero-cta-emoji {
    width: 44px; height: 44px; border-radius: 50%; flex-shrink: 0;
    background: rgba(255,255,255,0.18);
    display: flex; align-items: center; justify-content: center; font-size: 22px;
  }
  .hero-bonus { margin-top: 22px; }
}
</style>
<style>
body { font-family: 'Golos Text', sans-serif; }
.fact-item { opacity: 0; transform: translateX(-16px); }
.stat-item { opacity: 0; transform: translateY(20px); }
.card-item { opacity: 0; transform: translateY(40px); }
.scrollbar-hide::-webkit-scrollbar { display: none; }
.scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }

#hero > div:first-child {
  width: 100% !important;
  max-width: 100% !important;
  overflow: hidden !important;
}

@media (max-width: 768px) {
  #hero {
    display: flex !important;
    flex-direction: column !important;
    padding: 0 !important;
    min-height: unset !important;
    gap: 0 !important;
    max-width: 100% !important;
  }

  /* Заголовок — первым визуально, фото — вторым, во всю ширину экрана (bleed), без скруглений */
  #hero > div:first-child { order: 1; padding: 24px 16px 32px; }
  #hero > div:last-child { order: 2; }
  #hero .max-w-md { max-width: 100% !important; }
  #hero .rounded-3xl.overflow-hidden { border-radius: 0 !important; overflow: visible !important; }
  #hero .aspect-square { aspect-ratio: 4/5 !important; border-radius: 0 !important; }

  /* Карточка с именем и мессенджерами наплывает на фото снизу — как "профиль" в приложении */
  #hero .bg-white.px-5.py-4 {
    position: relative;
    margin: -28px 16px 0;
    border-radius: 20px !important;
    box-shadow: 0 4px 16px rgba(0,0,0,0.08);
    border: none !important;
  }
}

.scrollbar-hide::-webkit-scrollbar { display: none; }
.scrollbar-hide { -ms-overflow-style: none; scrollbar-width: none; }

@keyframes prog {
  from { transform: scaleX(0); transform-origin: left; }
  to { transform: scaleX(1); transform-origin: left; }
}
</style>

<style>
 
  .reviews-track {
    display: flex;
    gap: 20px;
    width: max-content;
    animation: scroll-left 30s linear infinite;
  }
  .reviews-track:hover { animation-play-state: paused; }
 
  @keyframes scroll-left {
    0% { transform: translateX(0); }
    100% { transform: translateX(-50%); }
  }
 
  .review-card {
    width: 300px;
    flex-shrink: 0;
    background: white;
    border-radius: 20px;
    overflow: hidden;
    border: 1px solid #F0F0F0;
    cursor: pointer;
    transition: transform 0.2s, box-shadow 0.2s;
  }
  .review-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 32px rgba(0,0,0,0.08);
  }
 
  .video-thumb {
    width: 100%;
    aspect-ratio: 9/11;
    background: #F3F4F6;
    position: relative;
    overflow: hidden;
    display: flex;
    align-items: center;
    justify-content: center;
  }
  .play-btn {
    width: 52px;
    height: 52px;
    background: white;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    box-shadow: 0 4px 20px rgba(0,0,0,0.15);
    position: absolute;
    transition: transform 0.2s;
    z-index: 2;
  }
  .review-card:hover .play-btn { transform: scale(1.1); }
 
  .thumb-img {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    object-fit: cover;
    z-index: 1;
  }
  .thumb-emoji {
    font-size: 64px;
    opacity: 0.3;
  }

  .score-badge {
    position: absolute;
    top: 12px;
    left: 12px;
    background: #0D47D9;
    color: white;
    font-size: 12px;
    font-weight: 700;
    padding: 4px 10px;
    border-radius: 50px;
    z-index: 2;
  }
  /* Для нескольких бейджей на одной карточке: оборачиваем их в .score-badges,
     сами .score-badge внутри перестают позиционироваться абсолютно и складываются в столбик */
  .score-badges {
    position: absolute;
    top: 12px;
    left: 12px;
    z-index: 2;
    display: flex;
    flex-direction: column;
    gap: 6px;
  }
  .score-badges .score-badge {
    position: static;
  }
  .score-badge-yellow {
    background: #ff9830;
    color: white;
  }
 
  /* Video modal */
  .modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.85);
    z-index: 100;
    align-items: center;
    justify-content: center;
  }
  .modal-overlay.open { display: flex; }
  .modal-inner {
    background: white;
    border-radius: 24px;
    overflow: hidden;
    width: 380px;
    position: relative;
  }
  /* горизонтальное видео (фрагмент урока) — шире, чем вертикальные отзывы */
  .modal-inner.modal-inner--wide { width: min(960px, calc(100vw - 32px)); }
  .modal-close {
    position: absolute;
    top: 12px;
    right: 12px;
    width: 32px;
    height: 32px;
    background: rgba(0,0,0,0.4);
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    color: white;
    font-size: 18px;
    cursor: pointer;
    z-index: 10;
    line-height: 1;
  }
</style>
<style>
 
  .faq-item { border-bottom: 1px solid #F0F0F0; }
  .faq-answer {
    max-height: 0;
    overflow: hidden;
    transition: max-height 0.35s ease, padding 0.35s ease;
  }
  .faq-item.open .faq-answer { max-height: 300px; }
  .faq-item.open .faq-icon { transform: rotate(45deg); background: #0D47D9; color: white; }
  .faq-icon {
    width: 28px; height: 28px;
    border-radius: 50%;
    border: 1.5px solid #D1D5DB;
    display: flex; align-items: center; justify-content: center;
    font-size: 18px; line-height: 1;
    flex-shrink: 0;
    transition: transform 0.3s, background 0.3s, color 0.3s;
    color: #9CA3AF;
  }
</style>
<style>
  body { font-family: 'Golos Text', sans-serif; }
  .subject-card { transition: transform 0.25s ease, box-shadow 0.25s ease; }
  .subject-card:hover { transform: translateY(-6px);  }
  .arrow-btn { transition: background 0.2s; }
  .subject-card:hover .arrow-btn { background: white !important; }
</style>
<style>
@media (max-width: 768px) {

  /* NAV — было: заголовок + промо-бейдж в один ряд без переноса, из-за чего бейдж
     сжимался в узкую колонку и переносился на 5-6 строк, раздувая шапку до ~190px.
     Стало: колонка, бейдж на всю ширину компактной высоты. */
  nav { padding: 12px 16px !important; flex-direction: column !important; align-items: stretch !important; gap: 8px !important; }
  nav ul { display: none !important; }
  nav .bg-yellow-pale { display: none !important; }
  nav > div:last-child { display: none !important; }

  /* Единая типографическая шкала на мобиле — было: карточные h3 в разных секциях
     весили 14.5 / раскрытые 20 / 24px без всякой логики, из-за чего блоки выглядели
     то крупнее, то мельче без причины. Теперь одна шкала на всё:
     h1 30px → h2 24px → h3 (заголовки карточек) 17px → body 14px → meta/labels 12px.
     Насыщенность тоже разъезжалась: часть заголовков была font-black (900), часть —
     font-medium (500), без системы. Приводим все к одному весу (500); там, где жирность
     нужна намеренно для смыслового акцента на части текста — это отдельный inline-элемент
     (span с font-black/highlight-word/highlight-mark), его этот сброс не трогает, так как
     правило действует только на сами теги h1/h2/h3. */
  section h1, #hero h1 { font-size: 1.875rem !important; line-height: 1.15 !important; letter-spacing: -0.5px !important; font-weight: 500 !important; }
  section h2 { font-size: 1.5rem !important; line-height: 1.25 !important; letter-spacing: -0.3px !important; font-weight: 500 !important; }
  section h3 { font-size: 1.0625rem !important; line-height: 1.35 !important; font-weight: 500 !important; }
  /* Заголовок вопроса в FAQ и название тарифа — не h3 по разметке, но по смыслу та же ступень */
  .faq-item .text-xl { font-size: 1.0625rem !important; line-height: 1.35 !important; }
  .pricing-card .text-2xl.font-black { font-size: 1.0625rem !important; }

  /* .highlight-word держится на white-space:nowrap + абсолютном ::before под ширину текста.
     На узких экранах длинные фразы («Только то, что будет на ЕГЭ») не помещаются и обрезаются
     родительским overflow:hidden (.diff-line). На мобиле переключаем на безопасную заливку,
     которая корректно работает с переносом строк. */
  /* Протяжка слева направо, как на ПК: растёт ширина фоновой заливки (а не ::before),
     поэтому работает и когда фраза переносится на две строки.
     span. в селекторе — чтобы общее правило ниже (transition: color) не перебивало transition. */
  span.highlight-word {
    white-space: normal !important;
    background-color: transparent;
    background-image: linear-gradient(#DCE5FF, #DCE5FF);
    background-repeat: no-repeat;
    background-size: 0% 100%;
    box-decoration-break: clone;
    -webkit-box-decoration-break: clone;
    padding: 1px 4px;
    border-radius: 4px;
    transition: background-size 0.5s cubic-bezier(0.22, 1, 0.36, 1), color 0.3s ease;
  }
  .highlight-word::before { display: none !important; }
  span.highlight-word.lit { background-size: 100% 100%; color: #0D47D9; }

  /* HERO — стили теперь в отдельном #hero-блоке в начале файла (см. bleed-фото + сторис) */

  /* WHO — секция уже имеет px-8, просто меняем паддинг секции */
  section.max-w-7xl.px-8 { padding: 64px 16px !important; }
  section .grid.grid-cols-3 { grid-template-columns: 1fr !important; }

  /* РАЗДЕЛЕНИЕ БЛОКОВ — раньше все секции были на белом и отделялись только
     отступом, на сжатых мобильных паддингах это читалось как единая простыня.
     Решение разное под тип контента:
     — карточные секции (кому подходят / как проходят уроки / что ещё будет) —
       чередующаяся серая full-bleed полоса, тот же приём, что уже работает
       в «Поступи куда хочешь» и «Стоимость»;
     — списковые секции (только то, что на ЕГЭ / faq) — тонкие разделители
       между пунктами вместо смены фона. */
  #how-section, #extras-section {
    background: #F9FAFB !important;
  }
  /* Карточки внутри этих секций были того же серого (bg-gray-50) — на серой
     полосе секции они бы слились. Делаем карточки белыми, чтобы они читались
     как отдельные элементы поверх полосы. */
  #extras-cards > div {
    background: #FFFFFF !important;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
  }

  /* «Что ещё будет на курсе» — горизонтальный свайп со snap (id даёт приоритет
     над общим правилом section .grid.grid-cols-3 выше) */
  #extras-cards {
    display: flex !important;
    overflow-x: auto !important;
    scroll-snap-type: x mandatory;
    gap: 12px !important;
    padding: 4px 16px 14px !important;
    margin: 0 -16px !important;
    -webkit-overflow-scrolling: touch;
  }
  #extras-cards::-webkit-scrollbar { display: none; }
  #extras-cards > div {
    flex: 0 0 70vw !important;
    /* без этого флекс-элемент со слайдером внутри (карточка 3) раздувается
       до ширины некликабельного содержимого — картинки в слайдере не должны
       задавать минимальную ширину карточки */
    min-width: 0 !important;
    padding: 18px !important;
    scroll-snap-align: center;
  }
  /* Компактные превью-блоки внутри карточек (было 160px) */
  #extras-cards [class*="h-40"] { height: 100px !important; }
  #extras-cards .w-40 { width: 100px !important; }
  #extras-cards .mt-10 { margin-top: 14px !important; }
  /* «Готовые ответы на вторую часть» — первой карточкой на мобилке */
  #extras-cards > div:nth-child(2) { order: -1; }

  /* RESULT блок */
  section .grid.grid-cols-2.min-h-80 { grid-template-columns: 1fr !important; }
  section .grid.grid-cols-2.min-h-80 > div { padding: 24px !important; }

  /* Студенческие билеты на мобиле — см. отдельный md:hidden блок с бегущей строкой ниже по разметке.
     Верхний текстовый блок раньше держал десктопный pt-12/pb-6 (48/24px) — вгоняем в общую сетку 40px. */
  /* > а не просто .px-8 — иначе то же правило по ошибке ловит и кнопку
     "Попробовать бесплатный урок" ниже (у неё тоже класс px-8), раздувая ей
     верхний паддинг до 64px */
  #students-card > .px-8 { padding: 40px 16px 24px !important; }
  #students-card > .px-8 .mb-6 { margin-bottom: 16px !important; }
  #students-card > .px-8 .mb-10 { margin-bottom: 24px !important; }

  /* SUBJECTS */
  #subjects { padding: 64px 16px !important; }
  #subjects .grid { grid-template-columns: 1fr !important; }
  #subjects .subject-card { min-height: 280px !important; padding: 24px !important; }

  /* «Отличия» («Только то, что будет на ЕГЭ» и т.д.) — держала десктопный mt-32/mb-20 (128/80px)
     нетронутым, из-за чего перед блоком был непропорционально большой отступ, ломающий общий ритм 40px. */
  section.max-w-4xl.px-8 { padding: 64px 16px 0 !important; margin-top: 0 !important; }
  section.max-w-4xl.px-8 .mb-20 { margin-bottom: 28px !important; }
  section.max-w-4xl.px-8 .gap-12 { gap: 28px !important; }
  /* Шрифты блока были крупнее, чем везде на мобиле — подгоняем под общую систему:
     заголовок секции как у других h2 (24px), заголовок пункта как у карточек (18px),
     текст пункта как везде (14px, было 16px). */
  .diff-inner.text-2xl { font-size: 1.125rem !important; line-height: 1.3 !important; font-weight: 500 !important; }
  #diff-title { font-size: 1.5rem !important; font-weight: 500 !important; line-height: 1.2 !important; }
  section.max-w-4xl.px-8 .diff-inner.text-base { font-size: 0.875rem !important; line-height: 1.5 !important; }
  /* Внутри пункта отступ "01 → заголовок" (12px flex-gap) был меньше отступа
     "заголовок → текст" (12px gap + ещё 8px mt-2 сверху) — расстояния не совпадали.
     Выравниваем: убираем лишний mt-2, весь ритм задаёт один gap. */
  section.max-w-4xl.px-8 .diff-block { gap: 10px !important; }
  section.max-w-4xl.px-8 .diff-inner.mt-2 { margin-top: 0 !important; }

  /* HOW — секция px-16, просто меняем паддинг секции */
  section.max-w-6xl.px-16.py-24 { padding: 64px 16px !important; }
  #how-inner { flex-direction: column !important; align-items: stretch !important; gap: 0 !important; }

  /* HOW, мобилка — максимально простая версия без единой строчки JS.
     Заголовок обычный, едет со страницей как текст. Закреплены (position:sticky)
     только карточки — у всех одинаковый небольшой top, у всех одинаковый
     margin-bottom (это и есть "время на чтение": пока карточка залипла наверху,
     следующая должна долистать этот запас, прежде чем накрыть её собой). */
  #how-left {
    width: 100% !important;
    padding: 20px 0 16px;
    transform: none !important;
  }
  #how-cards-list {
    display: block !important;
    margin-top: 0;
  }
  #how-inner .card-item {
    position: sticky;
    top: 16px;
    margin-bottom: 140px;
    background: #fff;
    border-radius: 24px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.04);
    padding: 20px 16px !important;
    box-sizing: border-box;
    display: flex;
    flex-direction: column;
    justify-content: center;
    opacity: 1 !important;
    transform: none !important;
  }
  #how-cards-list > .card-item:nth-child(1) { z-index: 1; }
  #how-cards-list > .card-item:nth-child(2) { z-index: 2; }
  #how-cards-list > .card-item:nth-child(3) { z-index: 3; }
  #how-cards-list > .card-item:nth-child(4) { z-index: 4; }
  #how-cards-list > .card-item:nth-child(5) { z-index: 5; }
  /* Пустышка после последней карточки (см. HTML) — именно её высота и есть
     запас на залипание для последней карточки. У sticky-элемента, который
     реально последний ребёнок контейнера, собственный margin-bottom не
     работает как запас (проверено эмпирически, причём высота 0 у пустышки
     тоже не работает — нужна именно реальная высота, а не факт того, что
     карточка технически не последняя в DOM). Поэтому: у самой карточки
     margin-bottom обнуляем, а весь запас даёт эта пустышка. */
  #how-cards-list > .card-item:nth-last-child(2) { margin-bottom: 0; }
  .how-cards-tail-spacer { height: 140px; }

  /* ABOUT — секция px-8, только меняем паддинг секции, гриды не трогаем */
  section.max-w-7xl.px-8.py-24 { padding: 64px 16px !important; }
  section .grid.grid-cols-2.gap-16 { grid-template-columns: 1fr !important; gap: 24px !important; }
  section .grid.grid-cols-3.gap-6 { grid-template-columns: 1fr !important; }

  /* ABOUT — цифры (5+/50+/85+) поднимаем выше длинного абзаца текста, сразу после фото,
     чтобы главные доказательства были видны без скролла через весь текст */
  #about-section { display: flex !important; flex-direction: column !important; }
  #about-top { order: 2 !important; }
  /* Бейдж на фото — крупнее и заметнее на мобиле */
  #about-top .absolute.-bottom-4.-right-4 { padding: 12px 16px !important; }
  #about-top .absolute.-bottom-4.-right-4 .text-xl { font-size: 26px !important; }
  #about-top .absolute.-bottom-4.-right-4 .text-sm { font-size: 15px !important; }

  /* ОТЗЫВЫ — секция py-24 overflow-hidden, меняем паддинг заголовка */
  section.py-24 .max-w-6xl.px-16 { padding-left: 16px !important; padding-right: 16px !important; }
  /* ОТЗЫВЫ — заголовок + рейтинг на мобиле: заголовок сверху, под ним в одну
     строку два блока — "4.9 / средняя оценка" и "★★★★★ / 50+ отзывов" */
  #reviews-header { flex-direction: column !important; align-items: flex-start !important; gap: 10px !important; }
  #reviews-rating { flex-direction: row !important; align-items: flex-end !important; gap: 24px !important; width: 100%; }
  #reviews-rating-number { text-align: left !important; }
  #reviews-stars { align-items: flex-start !important; }
  /* у самой секции остался дефолтный tailwind py-24 (96px) — везде в остальных
     секциях мобильный паддинг переопределён до 40px, эта выпала из системы */
  section.py-24.overflow-hidden { padding-top: 64px !important; padding-bottom: 64px !important; }
  /* ОТЗЫВЫ — на мобиле вместо авто-прокрутки: свайп пальцем со snap по одной карточке */
  #reviews-viewport {
    overflow-x: auto !important;
    scroll-snap-type: x mandatory;
    padding: 12px 16px !important;
    -webkit-overflow-scrolling: touch;
  }
  #reviews-viewport::-webkit-scrollbar { display: none; }
  .reviews-track { animation: none !important; gap: 14px !important; }
  .review-card { width: 82vw !important; scroll-snap-align: center; }
  .reviews-fade-edge { display: none !important; }
  /* Тень при hover на тач-устройствах "залипает" после тапа — убираем на мобиле, оставляем на ПК */
  .review-card:hover { transform: none !important; box-shadow: none !important; }
  .review-card:hover .play-btn { transform: none !important; }

  /* Ровный ритм: после видео и после «Обо мне» были пустые полосы ~130px */
  #about-section { padding-bottom: 32px !important; }

  /* Заголовки секций — все по левому краю (раньше часть по центру, часть слева) */
  #extras-heading { text-align: left !important; }

  /* FAQ — секция px-16, только меняем паддинг секции */
  section.max-w-6xl.px-16.py-24:has(.faq-item) { padding: 64px 16px !important; }
  section .grid.grid-cols-2.gap-20 { grid-template-columns: 1fr !important; gap: 24px !important; }
  .sticky { position: static !important; }
  /* Пункты FAQ раньше отделялись только вертикальным паддингом — добавляем
     тонкие разделители, как в блоке «Только то, что будет на ЕГЭ» */
  .faq-item { border-bottom: 1px solid #EEEEEE !important; }
  .faq-item:last-child { border-bottom: none !important; }

  /* PRICING — секция px-16 bg-gray-50, только меняем паддинг секции */
  section.max-w-7xl.px-16 { padding: 64px 16px !important; }
  section .grid.grid-cols-2.gap-8 { grid-template-columns: 1fr !important; gap: 16px !important; }

  /* PRICING — тарифы друг под другом, во всю ширину, но с компактными отступами внутри */
  #pricing-cards {
    display: flex !important;
    flex-direction: column !important;
    gap: 14px !important;
    margin: 0 !important;
  }
  #pricing-cards .pricing-card { padding: 20px 18px !important; }
  #pricing-cards .pricing-card .mb-8,
  #pricing-cards .pricing-card .mb-10 { margin-bottom: 16px !important; }
  #pricing-cards .pricing-card .mb-6 { margin-bottom: 12px !important; }
  #pricing-cards .pricing-card ul { gap: 8px !important; }
  #pricing-cards .pricing-card button { padding: 12px !important; }
  #pricing-dots { display: none !important; }

  /* Видео-лидмагнит на мобиле — круглая play-кнопка без текста (только иконка),
     подпись снизу крупнее, лёгкая тень-градиент под текстом для читаемости,
     у секции увеличенные отступы сверху/снизу для акцента на блоке. */
  #video-cta-play {
    padding: 0 !important;
    width: 50px !important;
    height: 50px !important;
    border-radius: 50% !important;
    gap: 0 !important;
    justify-content: center !important;
  }
  #video-cta-play svg { width: 26px !important; height: 26px !important; margin-left: 2px; }
  #video-cta-play span.md\:hidden { display: none !important; }
  /* Тень-градиент снизу видео — только на мобиле, тут же читается подпись */
  #video-cta::after {
    content: '';
    position: absolute;
    inset: auto 0 0 0;
    height: 45%;
    background: linear-gradient(to top, rgba(0,0,0,0.65) 0%, rgba(0,0,0,0) 100%);
    pointer-events: none;
    z-index: 1;
  }
  #video-cta-caption {
    display: flex !important;
    flex-direction: column !important;
    align-items: center !important;
    justify-content: center !important;
    gap: 2px !important;
    bottom: 18px !important;
    left: 12px !important;
    right: 12px !important;
  }
  #video-cta-caption > div {
    font-size: 17px !important;
    font-weight: 800 !important;
    color: #fff !important;
    margin-top: 0 !important;
  }

  /* CTA — убираем px секции, делаем синий фон уже */
  section.max-w-6xl.py-24:has(.relative.rounded-3xl) { padding: 64px 16px !important; }
  .absolute.top-0.right-0.bottom-0 {
    position: static !important;
    width: 100% !important;
    padding: 20px !important;
  }
  .absolute.bottom-0.left-0,
  .absolute.bottom-2.left-6 { display: none !important; }

  /* Sticky кнопка — на мобиле полоса во всю ширину у нижнего края, а не «таблетка»
     посреди экрана: та закрывала середину текста, и его было не дочитать */
  #sticky-btn {
    left: 0 !important; right: 0 !important; bottom: 0 !important; transform: none !important;
    padding: 10px 16px calc(10px + env(safe-area-inset-bottom)) !important;
    background: rgba(255,255,255,0.92); backdrop-filter: blur(10px); -webkit-backdrop-filter: blur(10px);
    border-top: 1px solid #EEF2FB; box-shadow: 0 -6px 20px rgba(17,24,39,0.06);
  }
  #sticky-btn a {
    width: 100%; justify-content: center;
    font-size: 16px !important; padding: 14px 20px !important; border-radius: 14px !important; outline: none !important;
  }

  /* FOOTER — держал десктопный px-16 py-10, единственная секция без общей сетки отступов */
  footer .px-16 { padding: 56px 16px !important; }
}
</style>

<style>
  body { font-family: 'Golos Text', sans-serif; }
 
  .highlight-word {
    position: relative;
    display: inline;
    white-space: nowrap;
  }
  .highlight-word::before {
    content: '';
    position: absolute;
    left: -3px;
    right: -3px;
    top: 0;
    bottom: 0;
    background: #DCE5FF;
    border-radius: 4px;
    transform: scaleX(0);
    transform-origin: left;
    z-index: -1;
    transition: none;
  }
  .highlight-word { transition: color 0.3s ease; }
  .highlight-word.lit { color: #0D47D9; }
  .highlight-word.lit::before {
    animation: highlight 0.4s cubic-bezier(0.22, 1, 0.36, 1) forwards;
  }
  @keyframes highlight {
    from { transform: scaleX(0); opacity: 0.9; }
    to   { transform: scaleX(1); opacity: 1; }
  }

  /* Жёлтый маркер для текста, который может переноситься на несколько строк
     (в отличие от .highlight-word тут нет white-space:nowrap, поэтому безопасно
     для длинных фраз в заголовке — box-decoration-break клонирует подсветку на каждую строку) */
  .highlight-mark {
    background: #FFBE00;
    padding: 2px 6px;
    border-radius: 6px;
    line-height: 1.35;
  }

  .diff-line {
    overflow: hidden;
  }
  .diff-inner {
    opacity: 0;
    transform: translateY(100%);
  }

  .task-slider-track {
  width: max-content;
  animation: task-scroll 10s linear infinite;
}
.task-slider-track:hover { animation-play-state: paused; }

@keyframes task-scroll {
  from { transform: translateX(0); }
  to { transform: translateX(-50%); }
}

.students-marquee-track {
  animation: students-scroll 18s linear infinite;
}
@keyframes students-scroll {
  from { transform: translateX(0); }
  to { transform: translateX(-50%); }
}

.cta-pulse-bg {
  animation: cta-bg-pulse 2s ease-out infinite;
}
@media (hover: hover) {
  #video-cta:hover #video-cta-play { transform: translate(-50%,-50%) scale(1.08); }
}
@keyframes cta-bg-pulse {
  0% { transform: translate(-50%,-50%) scale(0.8); opacity: 0.9; }
  70%, 100% { transform: translate(-50%,-50%) scale(2.3); opacity: 0; }
}
</style>
</head>
<body class="bg-white text-gray-900">
{{-- Форма проверяется в браузере; сюда попадает то, что отклонил сервер. --}}
@if ($errors->any())
  <div style="position:sticky;top:0;z-index:200;background:#FEF2F2;color:#991B1B;padding:12px 16px;text-align:center;font-size:15px;">{{ $errors->first() }}</div>
@endif
 
<!-- TOPBAR -->

 
<!-- ШАПКА — только ПК (на мобилке скрыта целиком) -->
<header class="site-header">
  <div class="site-header-inner">
    <a href="#hero" class="site-header-logo">Александр <span>Полтавский</span></a>
    <nav class="site-header-nav">
      <a href="#trial-section">Пробное занятие</a>
      <a href="#how-section">Как проходят занятия</a>
      <a href="#about-section">Обо мне</a>
      <a href="#faq">Частые вопросы</a>
    </nav>
    <button onclick="openSignupModal(null, 'Шапка')" class="site-header-cta">Записаться</button>
  </div>
</header>

<!-- NAV -->
<!-- Старая шапка закомментирована
<nav class="flex items-center justify-between px-16 py-5 border-b border-gray-100">
  <div class="md:text-lg text-base font-bold text-gray-900">
    Сайт репетитора<br><span class="text-blue">Александра Полтавского</span>
  </div>
<div class="bg-yellow-pale text-center py-2 px-8 text-sm font-medium text-yellow-800 border border-yellow-800 rounded-2xl">
  Открыт набор на подготовку к ЕГЭ 2027. Вводный урок — бесплатно.
</div>
  <div class="flex">
    <button onclick="openSignupModal(null, 'Шапка')" class="md:block hidden bg-blue text-white text-sm font-semibold px-5 py-2.5 rounded-xl hover:opacity-90 transition-opacity">
        Попробовать бесплатно
    </button>
  </div>

</nav>
-->
 
<!-- HERO -->
<section id="hero" class="grid grid-cols-2 gap-20 max-w-7xl mx-auto px-8 py-16 items-center min-h-[calc(100vh-109px)]">
 
  <!-- LEFT -->
  <div class="flex flex-col">

    <!-- МОБИЛКА: фото-вырез справа, подпись от руки и плашки с цифрами (на ПК скрыто) -->
    <img src="/img/rep/teacher_main_m.webp" alt="Александр Полтавский" class="hero-m-photo md:hidden">
    <div class="hero-m-sign md:hidden">Александр<br>Полтавский</div>
    <div class="hero-m-stats md:hidden">
      <div class="hero-m-stat">
        <div class="hero-m-stat-num">с 2020</div>
        <div class="hero-m-stat-label">готовлю к ЕГЭ</div>
      </div>
      <div class="hero-m-stat hero-m-stat--accent hero-m-stat--avito">
        <div class="hero-m-avito-head">
          <svg class="hero-m-avito-logo" viewBox="0 8 230 210" aria-hidden="true"><circle cx="70" cy="153" r="68" fill="#67D46F"/><circle cx="172" cy="68" r="55" fill="#4A9FF0"/><circle cx="188" cy="173" r="41" fill="#E2525B"/><circle cx="82" cy="55" r="25" fill="#8C5BE0"/></svg>
          <span>Авито</span>
        </div>
        <div class="hero-m-stat-num">36</div>
        <div class="hero-m-stat-label">отзывов</div>
      </div>
    </div>
 
    <!-- HEADLINE -->
    <h1 class="text-3xl md:text-6xl font-medium md:tracking-tight mb-6">
      Репетитор ЕГЭ<br><span class="hero-accent" id="hero-h1-accent">по обществознанию</span> подготовит <span class="whitespace-nowrap">даже с нуля</span>
    </h1>
    <script>
      // Перенос «общество-/знанию» только на мобилке. В исходном HTML слово цельное —
      // поисковики читают «обществознанию». Скрипт стоит сразу после h1, поэтому
      // срабатывает до первой отрисовки — заголовок не прыгает.
      (function () {
        var el = document.getElementById('hero-h1-accent');
        if (!el) return;
        var mq = window.matchMedia('(max-width: 768px)');
        function apply() { el.innerHTML = mq.matches ? 'по общество-<br>знанию' : 'по обществознанию'; }
        apply();
        if (mq.addEventListener) mq.addEventListener('change', apply); else mq.addListener(apply);
      })();
    </script>
 
    <p class="hero-sub text-xl text-gray-500 leading-relaxed mb-7">
      Объясняю так, что ученики пишут пробники на 85+ баллов
    </p>

    <!-- ПРЕИМУЩЕСТВА -->
    <ul class="hero-benefits flex flex-col gap-3.5 mb-9">
      <li class="flex items-center gap-3.5">
        <span class="w-10 h-10 rounded-xl bg-blue-pale text-blue flex items-center justify-center flex-shrink-0">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
        </span>
        <span class="text-base md:text-lg text-gray-900 font-medium leading-snug">Более <span class="hero-accent">200&nbsp;учеников</span> за&nbsp;5&nbsp;лет</span>
      </li>
      <li class="flex items-center gap-3.5">
        <span class="w-10 h-10 rounded-xl bg-yellow-pale text-yellow-700 flex items-center justify-center flex-shrink-0">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 21h8M12 17v4"/><path d="M7 4h10v5a5 5 0 0 1-10 0z"/><path d="M17 5h3v2a3 3 0 0 1-3 3M7 5H4v2a3 3 0 0 0 3 3"/></svg>
        </span>
        <span class="text-base md:text-lg text-gray-900 font-medium leading-snug">Сам сдал ЕГЭ <span class="whitespace-nowrap">на <span class="hero-accent">96 баллов</span></span></span>
      </li>
    </ul>
 
    <button onclick="openSignupModal(null, 'Первый экран')" class="hero-cta flex items-center justify-center gap-3 bg-gray-900 text-white text-lg md:text-xl font-semibold px-10 py-5 rounded-2xl shadow-lg shadow-gray-900/20 hover:opacity-85 hover:-translate-y-0.5 transition-all mb-6 md:w-fit w-full">
      <span class="hero-cta-emoji text-2xl leading-none">🎓</span>
      Оставьте заявку и&nbsp;получите бесплатное занятие
    </button>

    <div class="hero-bonus">
      <img src="/img/rep/conspecti.webp" alt="Шпаргалки по обществознанию">
      <p class="hero-bonus-text">🎁 За запись на бесплатное занятие подарю <b>удобные шпаргалки по всем темам!</b></p>
    </div>
 
    <!-- <div class="hidden md:flex items-center gap-3 text-sm text-gray-500 leading-snug">
      <div class="w-9 h-9 bg-yellow-pale rounded-xl flex items-center justify-center text-base flex-shrink-0">👍</div>
      <span>Запишитесь до конца июня и получите скидку 20% на все уроки</span>
    </div> -->
 
  </div>
 
  <!-- RIGHT — ПК: фото-вырез на голубом круге + парящие плашки (на мобиле колонка скрыта) -->
  <div class="hero-d-visual">
    <!-- круг и фото растворяются внизу вместе, иначе край круга просвечивает сквозь фото -->
    <div class="hero-d-stage">
      <div class="hero-d-blob"></div>
      <img src="/img/rep/teacher_main_m.webp" alt="Александр Полтавский — репетитор ЕГЭ по обществознанию и истории" class="hero-d-photo">
    </div>

    <div class="hero-d-sign">Александр<br>Полтавский
      <svg viewBox="0 0 40 46" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M30 3C14 8 8 22 14 39"/><path d="M7 32l7 7 6-8"/></svg>
    </div>

    <div class="hero-d-card hero-d-card--avito">
      <span class="hero-d-card-icon hero-d-card-icon--avito"><svg viewBox="0 8 230 210" aria-hidden="true"><circle cx="70" cy="153" r="68" fill="#67D46F"/><circle cx="172" cy="68" r="55" fill="#4A9FF0"/><circle cx="188" cy="173" r="41" fill="#E2525B"/><circle cx="82" cy="55" r="25" fill="#8C5BE0"/></svg></span>
      <div>
        <div class="hero-d-card-num">36 отзывов</div>
        <div class="hero-d-card-label">на Авито</div>
      </div>
    </div>

    <div class="hero-d-card hero-d-card--since">
      <span class="hero-d-card-icon"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#0D47D9" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/><path d="m9 15 2 2 4-4"/></svg></span>
      <div>
        <div class="hero-d-card-num">с 2020 года</div>
        <div class="hero-d-card-label">готовлю к ЕГЭ</div>
      </div>
    </div>

    <button type="button" class="hero-d-card hero-d-card--lesson" onclick="openLessonVideo()">
      <span class="hero-d-lesson-play"><svg width="16" height="16" viewBox="0 0 24 24" fill="#fff"><path d="M8 5v14l11-7z"/></svg></span>
      <span class="hero-d-lesson-text">Посмотреть, как&nbsp;проходит урок</span>
    </button>
  </div>
</section>

<!-- ПРОБНОЕ ЗАНЯТИЕ: что ученик получит на бесплатном уроке -->
<section id="trial-section" class="max-w-7xl mx-auto px-8 md:pt-8 pt-6">
  <div class="trial-card">
    <div class="trial-head">
      <h2 class="text-2xl md:text-5xl font-medium tracking-tight text-gray-900">На бесплатном занятии <span class="hero-accent">вы:</span></h2>
    </div>

    <ol class="trial-list">
      <li class="trial-item">
        <span class="trial-num">1</span>
        <p><b>Научитесь решать 3&nbsp;сложные темы</b>, которые точно будут на&nbsp;ЕГЭ&nbsp;2027</p>
      </li>
      <li class="trial-item">
        <span class="trial-num">2</span>
        <p><b>Узнаете, как прийти к&nbsp;80+&nbsp;баллам</b> за&nbsp;оставшееся время&nbsp;— без выгорания, стресса и&nbsp;зубрёжки</p>
      </li>
      <li class="trial-item">
        <span class="trial-num">3</span>
        <p><b>Получите лайфхак</b>, как ничего не&nbsp;забывать из&nbsp;теории до&nbsp;самого экзамена</p>
      </li>
    </ol>

    <div class="trial-foot">
      <button onclick="openSignupModal(null, 'Пробное занятие')" class="trial-cta">Записаться на пробное занятие</button>
      <div class="trial-gift">
        <img src="/img/rep/conspecti.webp" alt="Шпаргалки по обществознанию" loading="lazy" decoding="async">
        <span>+ шпаргалки по&nbsp;всем темам <b>в&nbsp;подарок</b></span>
      </div>
    </div>
  </div>
</section>

<section class="max-w-4xl mx-auto px-8 mt-32">

  <div class="mb-20">
    <h2 id="diff-title" class="text-4xl md:text-5xl font-medium text-gray-900 leading-tight tracking-tight"></h2>

    </h2>
  </div>
 
  <div class="flex flex-col gap-12">
 
    <!-- Пункт 1 -->
    <div class="diff-block flex flex-col gap-3">
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-xs font-semibold uppercase tracking-widest text-gray-400">01</div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-2xl md:text-3xl font-black text-gray-900 leading-tight">
          Без воды и занудства.
          <span class="highlight-word"> Только&nbsp;то, что будет на ЕГЭ</span>
        </div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner md:text-xl text-base mt-2 text-gray-500 leading-relaxed max-w-lg">
          Никакого чтения учебника вслух. Разбираем только то, что реально встречается на ЕГЭ — ни минуты впустую.
        </div>
      </div>
    </div>
 
    <!-- Разделитель -->
    <div class="diff-line overflow-hidden">
      <div class="diff-inner h-px bg-gray-100"></div>
    </div>
 
    <!-- Пункт 2 -->
    <div class="diff-block flex flex-col gap-3">
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-xs font-semibold uppercase tracking-widest text-gray-400">02</div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-2xl md:text-3xl font-black text-gray-900 leading-tight">
          <span class="highlight-word">На&nbsp;одной&nbsp;волне</span> с учениками
        </div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner md:text-xl text-base mt-2 text-gray-500 leading-relaxed max-w-lg">
          Прикольные примеры, мягкий подход без давления. Объясняю по-человечески — без строгости и занудства.
        </div>
      </div>
    </div>
 
    <!-- Разделитель -->
    <div class="diff-line overflow-hidden">
      <div class="diff-inner h-px bg-gray-100"></div>
    </div>
 
    <!-- Пункт 3 -->
    <div class="diff-block flex flex-col gap-3">
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-xs font-semibold uppercase tracking-widest text-gray-400">03</div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner text-2xl md:text-3xl font-black text-gray-900 leading-tight">
          <span class="highlight-word">Быстрый&nbsp;результат</span> — уже через месяц
        </div>
      </div>
      <div class="diff-line overflow-hidden">
        <div class="diff-inner md:text-xl text-base mt-2 text-gray-500 leading-relaxed max-w-lg">
          +20 баллов за счет знания самой важной теории и критериев заданий.
        </div>
      </div>
    </div>
 
  </div>
 
</section>



<!-- Отступ чтобы скролл работал -->

 
<!-- HOW -->
<section id="how-section" class="max-w-6xl mx-auto px-16 py-24 md:mt-24 mt-0">
  <div id="how-inner" class="flex gap-20 items-start">
    <div id="how-left" class="w-72 flex-shrink-0">
      <h2 class="text-2xl md:text-4xl font-black tracking-tight text-gray-900 leading-tight mb-4">Как проходят занятия</h2>
      <p class="text-gray-400 text-sm leading-relaxed">Это живые онлайн-занятия! Не видео-записи</p>
    </div>
    <div id="how-cards-list" class="flex flex-col gap-16 flex-1">
    <div class="card-item">
      <!-- превью урока: по клику — модалка с фрагментом урока (openLessonVideo, ID видео — в LESSON_VIDEO) -->
      <div class="lesson-preview w-full aspect-video rounded-2xl mb-6 overflow-hidden" onclick="openLessonVideo()">
        <video autoplay muted loop playsinline class="w-full h-full object-cover">
          <source src="/video/rep/example.mp4" type="video/mp4">
        </video>
        <button type="button" class="lesson-play" aria-label="Посмотреть фрагмент урока">
          <svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5v14l11-7z"/></svg>
        </button>
        <div class="lesson-hint" aria-hidden="true">
          <span>Посмотрите<br>фрагмент урока</span>
          <svg viewBox="0 0 60 50" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><g class="outline"><path d="M48 4C42 26 28 38 7 43"/><path d="M15 35l-8 8 10 4"/></g><path d="M48 4C42 26 28 38 7 43"/><path d="M15 35l-8 8 10 4"/></svg>
        </div>
      </div>
      <div class="flex items-center gap-3 mb-2">
        <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0" style="background:#EBF0FF;color:#0D47D9;">1</span>
        <h3 class="text-xl font-bold text-gray-900">Разбираем тему онлайн</h3>
      </div>
      <p class="text-gray-500 leading-relaxed pl-10">Объясняю каждую тему с нуля — просто, с примерами и без занудства.</p>
    </div>
      <!-- Блок "Решаем практику" закомментирован
      <div class="card-item">
              <div class="w-full aspect-video rounded-2xl mb-6 overflow-hidden">
        <video autoplay muted loop playsinline class="w-full h-full object-cover">
          <source src="/video/rep/practice.mp4" type="video/mp4">
        </video>
      </div>
        <div class="flex items-center gap-3 mb-2">
          <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0" style="background:#EBF0FF;color:#0D47D9;">2</span>
          <h3 class="text-xl font-bold text-gray-900">Решаем практику</h3>
        </div>
        <p class="text-gray-500 leading-relaxed pl-10">Разбираем задания из прошлых ЕГЭ — только то, что реально встречается на экзамене.</p>
      </div>
      -->
      <div class="card-item">
        <div class="w-full aspect-video bg-blue-50 rounded-2xl mb-6 flex items-center justify-center text-gray-400 text-sm font-medium">
          <img loading="lazy" decoding="async" style="width: 90%;" src="/img/rep/conspecti.webp" alt="">
        </div>
        <div class="flex items-center gap-3 mb-2">
          <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0" style="background:#EBF0FF;color:#0D47D9;">2</span>
          <h3 class="text-xl font-bold text-gray-900">Заполняете удобный PDF-конспект</h3>
        </div>
        <p class="text-gray-500 leading-relaxed pl-10">Докупать учебники и пособия не нужно. Благодаря умным конспектам можно почти не писать от руки.</p>
      </div>
      <div class="card-item">
        <div class="w-full aspect-video bg-blue-50 rounded-2xl mb-6 flex items-center justify-center text-gray-400 text-sm font-medium">
          <img loading="lazy" decoding="async" class="rounded-2xl" style="width: 98%; height: 97%;" src="/img/rep/homework.webp" alt="">
        </div>
        <div class="flex items-center gap-3 mb-2">
          <span class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold flex-shrink-0" style="background:#EBF0FF;color:#0D47D9;">3</span>
          <h3 class="text-xl font-bold text-gray-900">Решаете домашку</h3>
        </div>
        <p class="text-gray-500 leading-relaxed pl-10">Каждое ДЗ проверяю лично с развёрнутым комментарием.</p>
      </div>
      <!-- Пустой div после последней карточки — только на мобиле (см. .how-cards-tail-spacer
           в media-запросе). У sticky-элемента, который реально последний ребёнок контейнера,
           собственный margin-bottom не работает как запас на "залипание" (проверено эмпирически) —
           карточка пролетает мимо своего top без остановки. Этот div решает это самым простым
           способом: последняя карточка перестаёт быть последним ребёнком в DOM. -->
      <div class="how-cards-tail-spacer"></div>

    </div>
  </div>
</section>

<section id="extras-section" class="max-w-7xl mx-auto px-8 py-24">

  <h2 id="extras-heading" class="text-2xl md:text-4xl font-black tracking-tight text-gray-900 text-center md:mb-16 mb-8">Что ещё <span class="highlight-word">интересненького?</span></h2>

  <div id="extras-cards" class="grid grid-cols-3 md:gap-12 gap-4">
 
    <div class="flex flex-col items-center text-center bg-gray-50 rounded-2xl p-8">

      <h3 class="text-xl md:text-2xl font-medium text-gray-900 mb-3">Пробники</h3>
      <p class="text-sm text-gray-500 leading-relaxed">Решаем реалистный пробный вариант ЕГЭ после каждого пройденного блока</p>
      <div class="w-40 h-40 rounded-xl flex items-center justify-center text-xl mt-auto">
        <div class="w-40 h-40 bg-white border rounded-xl relative overflow-hidden flex items-center justify-center p-3">
  
  <svg id="probnik-sheet" viewBox="0 0 120 120" class="w-full h-full">
    <!-- Рамка бланка -->
    <rect x="2" y="2" width="116" height="116" fill="none" stroke="#D1D5DB" stroke-width="1.5"/>
    
    <!-- Чёрные метки-квадраты по углам -->
    <rect x="2" y="2" width="8" height="8" fill="#111827"/>
    <rect x="110" y="2" width="8" height="8" fill="#111827"/>

    <!-- Строки с номерами и ячейками ответов -->
    <g id="answer-rows">
      <!-- Ряд 1 -->
      <text x="8" y="24" font-size="7" fill="#6B7280" font-family="sans-serif">1</text>
      <rect class="probnik-cell" x="18" y="18" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="28" y="18" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="38" y="18" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="48" y="18" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>

      <!-- Ряд 2 -->
      <text x="8" y="40" font-size="7" fill="#6B7280" font-family="sans-serif">2</text>
      <rect class="probnik-cell" x="18" y="34" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="28" y="34" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="38" y="34" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="48" y="34" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>

      <!-- Ряд 3 -->
      <text x="8" y="56" font-size="7" fill="#6B7280" font-family="sans-serif">3</text>
      <rect class="probnik-cell" x="18" y="50" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="28" y="50" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="38" y="50" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="48" y="50" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>

      <!-- Ряд 4 -->
      <text x="8" y="72" font-size="7" fill="#6B7280" font-family="sans-serif">4</text>
      <rect class="probnik-cell" x="18" y="66" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="28" y="66" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="38" y="66" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="48" y="66" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>

      <!-- Ряд 5 -->
      <text x="8" y="88" font-size="7" fill="#6B7280" font-family="sans-serif">5</text>
      <rect class="probnik-cell" x="18" y="82" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="28" y="82" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="38" y="82" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
      <rect class="probnik-cell" x="48" y="82" width="9" height="9" fill="none" stroke="#60A5FA" stroke-width="1"/>
    </g>

    <!-- Цифры, появляющиеся в ячейках -->
    <g id="answer-letters" font-family="sans-serif" font-size="7" font-weight="700" fill="#111827" text-anchor="middle">
      <text class="probnik-letter" x="22.5" y="25" opacity="0">1</text>
      <text class="probnik-letter" x="32.5" y="25" opacity="0">2</text>
      <text class="probnik-letter" x="42.5" y="25" opacity="0"></text>
      <text class="probnik-letter" x="52.5" y="25" opacity="0"></text>

      <text class="probnik-letter" x="22.5" y="41" opacity="0">1</text>
      <text class="probnik-letter" x="32.5" y="41" opacity="0">1</text>
      <text class="probnik-letter" x="42.5" y="41" opacity="0">2</text>
      <text class="probnik-letter" x="52.5" y="41" opacity="0">1</text>

      <text class="probnik-letter" x="22.5" y="57" opacity="0">2</text>
      <text class="probnik-letter" x="32.5" y="57" opacity="0">3</text>
      <text class="probnik-letter" x="42.5" y="57" opacity="0">4</text>
      <text class="probnik-letter" x="52.5" y="57" opacity="0"></text>

      <text class="probnik-letter" x="22.5" y="73" opacity="0">1</text>
      <text class="probnik-letter" x="32.5" y="73" opacity="0">3</text>
      <text class="probnik-letter" x="42.5" y="73" opacity="0">5</text>
      <text class="probnik-letter" x="52.5" y="73" opacity="0"></text>

      <text class="probnik-letter" x="22.5" y="89" opacity="0">2</text>
      <text class="probnik-letter" x="32.5" y="89" opacity="0">3</text>
      <text class="probnik-letter" x="42.5" y="89" opacity="0">1</text>
      <text class="probnik-letter" x="52.5" y="89" opacity="0">2</text>
    </g>

    <!-- Пунктирные строки снизу -->
    <g stroke="#E5E7EB" stroke-width="0.7">
      <line x1="8" y1="100" x2="110" y2="100"/>
      <line x1="8" y1="105" x2="110" y2="105"/>
      <line x1="8" y1="110" x2="110" y2="110"/>
    </g>
  </svg>

  <!-- Галочка -->
  <div id="probnik-check" class="absolute inset-0 flex items-center justify-center opacity-0 bg-white">
    <svg viewBox="0 0 60 60" class="w-16 h-16">
      <circle cx="30" cy="30" r="28" fill="#0D47D9"/>
      <path d="M18 31 L26 39 L42 21" stroke="white" stroke-width="4" fill="none" stroke-linecap="round" stroke-linejoin="round"/>
    </svg>
  </div>

  <!-- Счётчик балла -->
  <div id="probnik-score" class="absolute inset-0 flex flex-col items-center justify-center opacity-0 bg-white">
    <div id="probnik-score-num" class="text-4xl font-bold text-blue">0</div>
    <div class="text-xs text-gray-500 mt-1">баллов</div>
  </div>

</div>
      </div>
    </div>
 
    <div class="flex flex-col items-center text-center bg-gray-50 rounded-2xl p-8">
      <h3 class="text-xl md:text-2xl font-medium text-gray-900 mb-3">Готовые ответы на вторую часть</h3>
      <p class="text-sm text-gray-500 leading-relaxed">Удобно повторять перед экзаменом</p>
            <div class="w-40 h-40 bg-yellow-100 rounded-full flex items-center justify-center text-xl mt-10">
              <video class="rounded-full" src="/video/rep/cheating.mp4" autoplay muted loop playsinline></video>
            </div>
    </div>
 
    <div class="flex flex-col items-center text-center bg-gray-50 rounded-2xl p-8 relative">
      <h3 class="text-xl md:text-2xl font-medium text-gray-900 mb-3">Разбор ошибок учеников прошлых лет</h3>
      <p class="text-sm text-gray-500 leading-relaxed">Учимся на чужих ошибках, чтобы не делать своих!</p>
            <div class="w-full h-40 rounded-xl overflow-hidden mt-10 relative ">
              <div class="flex h-full task-slider-track">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_1.jpg" class="w-30 object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_2.jpg" class="w-30 object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_3.jpg" class="w-30 object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_4.jpg" class="w-30 object-cover flex-shrink-0" alt="">
                <!-- дублируем тот же набор для бесшовной прокрутки -->
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_1.jpg" class="w-30  object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_2.jpg" class="w-30  object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_3.jpg" class="w-30  object-cover flex-shrink-0" alt="">
                <img loading="lazy" decoding="async" src="/img/rep/scans/scan_4.jpg" class="w-30  object-cover flex-shrink-0" alt="">
              </div>
            </div>
    <div class="absolute -bottom-3 bg-blue-100 px-4 py-1 rounded-full text-sm">Этого не делают 90% других репетиторов!</div>
    </div>
 
  </div>
 
</section>

<section id="about-section" class="max-w-7xl mx-auto px-8 py-24">

  <!-- TOP: фото + текст -->
  <div id="about-top" class="grid grid-cols-2 gap-16 items-center md:mb-16 mb-8">
 
    <!-- Фото -->
    <div class="relative">
      <div class="w-full aspect-square bg-yellow-pale rounded-3xl flex items-center justify-center overflow-hidden" style="background:#FFF8DC;">
        <div class="flex flex-col items-center gap-3 text-yellow-600 w-full h-full">
          <img loading="lazy" decoding="async" src="/img/rep/teacher_2.webp" alt="Александр Полтавский готовит материалы к уроку" class="w-full h-full object-cover" style="object-position: 30% center;">
        </div>
      </div>
    </div>
 
    <!-- Текст -->
    <div>
      <!-- <div class="text-sm font-semibold text-blue mb-3 uppercase tracking-wider">Обо мне</div> -->
      <h2 class="text-2xl md:text-4xl font-normal tracking-tight text-gray-900 leading-tight mb-6">
        Ваш преподаватель —<br><span class="font-black">Александр Полтавский</span>
      </h2>
      <p class="text-gray-500 leading-relaxed mb-4">
        Я политолог по образованию, поэтому обществознание для меня — не набор определений из учебника, а моя профессия
      </p>
      <p class="text-gray-900 font-semibold leading-relaxed mb-8">
        Я верю, что учёбой можно заинтересовать любого человека, а при правильном подходе каждый может сдать ЕГЭ на 80+ баллов. Даже если в школе всё плохо.
      </p>

      <!-- Цифры -->
      <div class="grid grid-cols-2 gap-3 mb-8">
        <div class="rounded-2xl px-5 py-4" style="background:#EBF0FF;">
          <div class="text-3xl font-black text-gray-900" style="letter-spacing:-1px;">70+</div>
          <div class="text-sm text-gray-500">учеников поступили на бюджет</div>
        </div>
        <div class="rounded-2xl px-5 py-4" style="background:#FFF8DC;">
          <div class="text-3xl font-black text-gray-900" style="letter-spacing:-1px;">4</div>
          <div class="text-sm text-gray-500">ученика сдали на 100 баллов</div>
        </div>
      </div>

      <!-- Факты -->
      <div class="flex flex-col gap-3">
        <div class="fact-item flex items-center gap-3 bg-gray-50 rounded-xl px-4 py-3">
          <span class="text-lg">🎮</span>
          <span class="text-sm font-medium text-gray-700">Сам разрабатываю игровые тренажёры, чтобы готовиться к ЕГЭ было не скучно</span>
        </div>
        <div class="fact-item flex items-center gap-3 bg-gray-50 rounded-xl px-4 py-3">
          <span class="text-lg">✍️</span>
          <span class="text-sm font-medium text-gray-700">Прошёл курсы по проверке второй части — знаю, за что эксперты снимают баллы</span>
        </div>
        <div class="fact-item flex items-center gap-3 bg-gray-50 rounded-xl px-4 py-3">
          <span class="text-lg">🤝</span>
          <span class="text-sm font-medium text-gray-700">Помогаю справиться не только с предметом, но и со страхом перед экзаменом</span>
        </div>
      </div>
    </div>
 
  </div>
 
</section>

<section class="py-24 md:mt-0 -mt-12 overflow-hidden">
 
  <!-- Header -->
  <div id="reviews-header" class="max-w-6xl mx-auto px-16 md:mb-12 mb-4 flex items-start justify-between">
    <div>
      <h2 class="text-2xl md:text-4xl font-black tracking-tight text-gray-900 mb-3">Что говорят ученики</h2>
      <!-- <p class="text-gray-500 text-base"></p> -->
    </div>
    <div id="reviews-rating" class="flex flex-col sm:flex-row items-end sm:items-end md:gap-8 gap-2">
      <div id="reviews-rating-number" class="text-right">
        <div class="text-3xl font-black text-gray-900" style="letter-spacing:-1px;">4.9</div>
        <div id="reviews-rating-label" class="text-xs text-gray-400 font-medium">средняя оценка</div>
      </div>
      <div id="reviews-stars" class="flex flex-col items-end gap-0.5">
        <div class="flex gap-0.5">
          <span style="color:#FFBE00;font-size:18px;">★</span>
          <span style="color:#FFBE00;font-size:18px;">★</span>
          <span style="color:#FFBE00;font-size:18px;">★</span>
          <span style="color:#FFBE00;font-size:18px;">★</span>
          <span style="color:#FFBE00;font-size:18px;">★</span>
        </div>
        <div id="reviews-count" class="text-xs text-gray-400">36 отзывов</div>
      </div>
    </div>
  </div>
 
  <!-- Scrolling track -->
  <div class="relative">
    <div id="reviews-viewport" style="display:flex;gap:20px;overflow:hidden;padding:24px 0;">
      <div class="reviews-track" id="track">
 
        <!-- Card 1 -->
        <div class="review-card" onclick="openModal(0)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #EBF0FF, #FFF8DC);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_1.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">100 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Я пришла на экзамен и поняла, что незнакомых тем для меня нет. Всё это мы уже проходили на занятиях"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <!-- <div style="width:32px;height:32px;border-radius:50%;background:#EBF0FF;display:flex;align-items:center;justify-content:center;font-size:14px;">А</div> -->
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Полина</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила на журналиста</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 2 -->
        <div class="review-card" onclick="openModal(1)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FFF8DC, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_2.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">81 балл</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Александр может найти подход к любому ученику. Благодаря нему я перестала бояться экзаменов"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Юлия</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила на юрфак</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 3 -->
        <div class="review-card" onclick="openModal(2)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #F0FDF4, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_3.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">94 балла</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"На занятиях было очень интересно, Александр легко объяснял темы и никогда не приходилось зубрить"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Настя</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила в КФУ</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 4 -->
        <div class="review-card" onclick="openModal(3)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FFF7ED, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_4.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">98 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Сначала моя семья с недоверием отнеслась к Александру из-за того, что он молодой. Но за одно занятие с ним я узнал больше, чем за год в школе"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Сергей</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступил на юрфак</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 5 -->
        <div class="review-card" onclick="openModal(4)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FDF2F8, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_5.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">85 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Сначала я очень боялась сложных заданий, но в итоге эти задания стали моими любимыми"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Лиза</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила в СПбГУ</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Дублируем для бесконечного скролла -->
        <!-- Card 1 -->
        <div class="review-card" onclick="openModal(0)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #EBF0FF, #FFF8DC);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_1.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">100 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Я пришла на экзамен и поняла, что незнакомых тем для меня нет. Всё это мы уже проходили на занятиях"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <!-- <div style="width:32px;height:32px;border-radius:50%;background:#EBF0FF;display:flex;align-items:center;justify-content:center;font-size:14px;">А</div> -->
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Полина</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила на журналиста</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 2 -->
        <div class="review-card" onclick="openModal(1)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FFF8DC, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_2.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">81 балл</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Александр может найти подход к любому ученику. Благодаря нему я перестала бояться экзаменов"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Юлия</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила на юрфак</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 3 -->
        <div class="review-card" onclick="openModal(2)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #F0FDF4, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_3.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">94 балла</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"На занятиях было очень интересно, Александр легко объяснял темы и никогда не приходилось зубрить"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Настя</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила в КФУ</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 4 -->
        <div class="review-card" onclick="openModal(3)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FFF7ED, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_4.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">98 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Сначала моя семья с недоверием отнеслась к Александру из-за того, что он молодой. Но за одно занятие с ним я узнал больше, чем за год в школе"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Сергей</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступил на юрфак</div>
              </div>
            </div>
          </div>
        </div>
 
        <!-- Card 5 -->
        <div class="review-card" onclick="openModal(4)">
          <div class="video-thumb" style="background: linear-gradient(135deg, #FDF2F8, #EBF0FF);">
            <img loading="lazy" decoding="async" src="/img/rep/otzivi/otziv_5.webp" alt="Аня К." class="thumb-img">
            <div class="score-badge">85 баллов</div>
            <div class="play-btn">
              <svg width="18" height="18" viewBox="0 0 24 24" fill="#0D47D9"><path d="M8 5v14l11-7z"/></svg>
            </div>
          </div>
          <div style="padding:16px;">
            <p style="font-size:14px;color:#374151;line-height:1.6;margin-bottom:12px;">"Сначала я очень боялась сложных заданий, но в итоге эти задания стали моими любимыми"</p>
            <div style="display:flex;align-items:center;gap:8px;">
              <div>
                <div style="font-size:13px;font-weight:700;color:#111827;">Лиза</div>
                <div style="font-size:11px;color:#9CA3AF;">Поступила в СПбГУ</div>
              </div>
            </div>
          </div>
        </div>
 
      </div>
    </div>
 
    <!-- Fade edges -->
    <div class="reviews-fade-edge" style="position:absolute;top:0;left:0;width:80px;height:100%;background:linear-gradient(to right, #F9FAFB, transparent);pointer-events:none;"></div>
    <div class="reviews-fade-edge" style="position:absolute;top:0;right:0;width:80px;height:100%;background:linear-gradient(to left, #F9FAFB, transparent);pointer-events:none;"></div>
  </div>
 
</section>

<!-- VIDEO MODAL -->
<div class="modal-overlay" id="videoModal" onclick="closeModal(event)">
  <div class="modal-inner">
    <div class="modal-close" onclick="closeModalDirect()">×</div>
    <div id="modalVideo" style="aspect-ratio:9/16;background:#111;display:flex;align-items:center;justify-content:center;">
      <div style="text-align:center;color:rgba(255,255,255,0.4);">
        <div style="font-size:48px;margin-bottom:12px;">🎬</div>
        <div style="font-size:14px;">Вставь сюда URL видео</div>
      </div>
    </div>
  </div>
</div>

<!-- SIGNUP MODAL: общая форма записи — открывается со всех кнопок "Попробовать/Начать" по сайту -->
<div class="modal-overlay" id="signupModal" onclick="closeSignupModalBg(event)">
  <div class="modal-inner signup-sheet" role="dialog" aria-modal="true" aria-labelledby="signup-title">
    <button type="button" class="signup-close" onclick="closeSignupModal()" aria-label="Закрыть">
      <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
    <div class="signup-body">
      <div class="signup-teacher">
        <span class="signup-avatar"><img src="/img/rep/teacher_main_m.webp" alt=""></span>
        <div>
          <div class="signup-teacher-name">Александр Полтавский</div>
          <div class="signup-teacher-note"><i></i>Обычно отвечаю в течение 15 минут</div>
        </div>
      </div>
      <h3 id="signup-title" class="signup-title">Запишитесь на бесплатное занятие</h3>
      <p id="signup-tariff-line" class="signup-tariff" style="display:none;"></p>

      <form id="signup-form" class="ts-form" action="{{ route('rep.lead') }}" method="POST" onsubmit="return submitTrialSteps(event, signupModalOpenedAt)">
        @csrf
        <input type="hidden" name="source" id="signup-source" value="Попап — запись">
        <!-- Honeypot: та же ловушка для ботов, что и в остальных формах -->
        <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;height:0;width:0;overflow:hidden;" aria-hidden="true">
          <label for="signup-website">Website</label>
          <input type="text" id="signup-website" name="website" tabindex="-1" autocomplete="off">
        </div>
        <div class="ts"></div><!-- шаги рисует initTrialSteps() -->
      </form>
    </div>
  </div>
</div>

<section id="faq" class="max-w-6xl md:mt-0 -mt-24 mx-auto px-16 py-24">
  <div class="grid grid-cols-2 gap-20 items-start">
 
    <!-- LEFT -->
    <div class="sticky top-24">
      <!-- <div class="text-sm font-semibold uppercase tracking-wider mb-3" style="color:#0D47D9;">Вопросы и ответы</div> -->
      <h2 class="text-2xl md:text-4xl font-black tracking-tight text-gray-900 leading-tight md:mb-6 mb-3">Часто <br class="md:block hidden">спрашивают</h2>
      <p class="text-gray-500 leading-relaxed mb-8">Не нашли ответ на свой вопрос? Задайте его на бесплатном занятии.</p>
    </div>
 
    <!-- RIGHT — аккордеон -->
    <div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Как проходит урок? Это живое занятие или запись?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Занятие проходит онлайн. Я объясняю тему, разбираем задания вместе, вы задаёте вопросы. Записи занятий остаются у вас.</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Сколько длится занятие? Как часто нужно заниматься?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Один урок — 60 минут. Рекомендую 2 раза в неделю. Обычно этого достаточно.</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Есть ли домашние задания?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Да, после каждого урока. Проверяю лично, даю свои комментарии. Совсем без ДЗ прогресс будет хуже, но я стараюсь не перегружать.</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">А если я ничего не знаю? Можно с нуля?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Да, большинство учеников приходит именно с нуля. Во многих школах преподают очень плохо, к сожалению. Не нужно ничего знать заранее — выстроим всё с самого начала по чёткой системе.</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Готовите ли к ОГЭ (9 класс)?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Нет, только к ЕГЭ (11 класс).</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">В какой программе мы будем заниматься?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">У меня своя платформа, встроенная на сайт. Поэтому можно спокойно заниматься и не бояться блокировок</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Как происходит оплата?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Оплата помесячно, онлайн на сайте или переводом на карту</p>
        </div>
      </div>
 
      <div class="faq-item py-5 cursor-pointer" onclick="toggleFaq(this)" style="border-bottom:none;">
        <div class="flex items-center justify-between gap-4">
          <span class="text-xl font-medium text-gray-900">Есть ли пробный урок?</span>
          <div class="faq-icon">+</div>
        </div>
        <div class="faq-answer">
          <p class="text-sm text-gray-500 leading-relaxed pt-3 pb-1">Да — первый урок бесплатно.</p>
        </div>
      </div>
 
    </div>
  </div>
</section>

{{-- БЛОК "СТОИМОСТЬ" ЗАКОММЕНТИРОВАН (внутренние комментарии заменены на <!~~ ~~>)
<section id="pricing" class="max-w-7xl mx-auto px-16 py-24 bg-gray-50 rounded-3xl">
 
  <div class="text-center md:mb-14 mb-10">
    <div class="text-sm font-semibold uppercase tracking-wider mb-3" style="color:#0D47D9;">Стоимость</div>
    <h2 class="text-2xl md:text-4xl font-black tracking-tight text-gray-900">Общество + История — вместе дешевле</h2>
  </div>
 
  <div id="pricing-cards" class="grid grid-cols-2 gap-8 max-w-6xl mx-auto">

    <!~~ Тариф 1 ~~>
    <div class="pricing-card bg-white rounded-2xl p-10 flex flex-col border border-gray-200">
    <div class="mb-8">
        <div class="text-xs font-semibold text-gray-400 uppercase tracking-wider mb-1">Тариф</div>
        <div class="text-2xl font-black text-gray-900">1 предмет</div>
    </div>
 
      <ul class="flex flex-col gap-3 mb-10 flex-1">
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          История или обществознание — на выбор
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          8 живых уроков в месяц
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Домашние задания с проверкой
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Вопросы в любое время
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Пробный урок бесплатно
        </li>
      </ul>
 
      <div class="mb-6">
        <div class="border-t border-gray-200 pt-6 mb-6"></div>
        <div class="text-3xl md:text-4xl font-black text-gray-900 mb-1" style="letter-spacing:-1.5px;">4 400 ₽<span class="text-lg font-medium text-gray-400">/ мес</span></div>
        <div class="text-sm text-gray-400">550 ₽ за урок · 8 уроков в месяц</div>
      </div>
 
      <button onclick="openSignupModal('1 предмет — 4 400 ₽/мес')" class="w-full py-4 rounded-xl font-semibold text-base border-2 border-gray-900 text-gray-900 hover:bg-gray-900 hover:text-white transition-colors">
        Начать за 4 400 ₽
      </button>
    </div>
 
    <!~~ Тариф 2 — золотая обводка ~~>
    <div class="pricing-card bg-white rounded-2xl p-10 flex flex-col relative" style="border: 2px solid #FFBE00;">
    <div class="absolute -top-3.5 left-1/2 -translate-x-1/2 text-xs font-bold px-4 py-1.5 rounded-full whitespace-nowrap" style="background:#ffc927;color:#111827;">
        🔥 Выгоднее на 2400 ₽
      </div>
 
    <div class="mb-8">
    <div class="text-xs font-semibold uppercase tracking-wider mb-1" style="color:#FFBE00;">Скидка -30%</div>
    <div class="text-2xl font-black text-gray-900">2 предмета</div>
    </div>
 
      <ul class="flex flex-col gap-3 mb-10 flex-1">
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          История и обществознание — оба предмета
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          16 живых уроков в месяц
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Домашние задания с проверкой
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Вопросы в любое время
        </li>
        <li class="flex items-center gap-2.5 text-sm text-gray-600">
          <span class="w-5 h-5 rounded-full flex items-center justify-center flex-shrink-0 text-xs font-bold" style="background:#EBF0FF;color:#0D47D9;">✓</span>
          Пробный урок бесплатно
        </li>
      </ul>
 
      <div class="mb-6">
        <div class="border-t border-gray-200 pt-6 mb-6"></div>
        <div class="text-3xl md:text-4xl font-black text-gray-900 mb-1" style="letter-spacing:-1.5px;">6 400 ₽<span class="text-lg font-medium text-gray-400">/ мес</span></div>
        <div class="text-sm text-gray-400">400 ₽ за урок · 16 уроков в месяц</div>
      </div>
 
      <button onclick="openSignupModal('2 предмета — 6 400 ₽/мес')" class="w-full py-4 rounded-xl font-semibold text-base text-white hover:opacity-90 transition-opacity" style="background:#0D47D9;">
        Начать за 6 400 ₽
      </button>
    </div>

  </div>

  <!~~ Точки-индикатор для свайп-карусели тарифов — только мобилка ~~>
  <div id="pricing-dots" class="hidden gap-2 justify-center mt-5">
    <div class="pricing-dot" style="width:8px;height:8px;border-radius:50%;background:#111827;transition:all 0.2s;"></div>
    <div class="pricing-dot" style="width:8px;height:8px;border-radius:50%;background:#D1D5DB;transition:all 0.2s;"></div>
  </div>

  <!~~ <p class="text-center text-sm text-gray-400 mt-8">Первый урок — бесплатно. Оплата помесячно, без предоплаты вперёд.</p> ~~>
 
</section>
--}}

<style>
    /* CTA мобилка */
@media (max-width: 768px) {
  #cta { padding: 0 8px 64px !important; margin-top: 32px; }
  #cta .absolute.bottom-0.left-0,
  #cta .absolute.bottom-2.left-6 { display: none !important; }
  #cta .absolute.top-0.right-0.bottom-0 {
    position: static !important;
    width: 100% !important;
    padding: 0 !important;
  }
  #cta .bg-white.rounded-2xl {
    padding: 20px !important;
    border-radius: 20px !important;
    overflow: visible !important;
    outline: 4px solid #0D47D9 !important;
  }
  #cta h2 { font-size: 1.4rem !important; }
  #cta .grid.grid-cols-2.gap-3 { grid-template-columns: 1fr !important; }
  #cta .relative.rounded-3xl { padding: 8px !important; }
}
</style>

<section id="cta" class="max-w-6xl mx-auto py-24">
 
  <!-- Обёртка с градиентом на весь фон -->
  <div class="relative rounded-3xl overflow-hidden" style="background: linear-gradient(135deg, #1a3fd4 0%, #0D47D9 50%, #1a5aff 100%); min-height: 560px;">
 
    <!-- Декоративные круги на фоне -->
    <div style="position:absolute;width:400px;height:400px;border-radius:50%;background:rgba(255,255,255,0.05);top:-100px;left:-80px;pointer-events:none;"></div>
    <div style="position:absolute;width:250px;height:250px;border-radius:50%;background:rgba(255,190,0,0.08);bottom:-60px;left:200px;pointer-events:none;"></div>
    <div style="position:absolute;width:180px;height:180px;border-radius:50%;background:rgba(255,255,255,0.04);top:60px;left:320px;pointer-events:none;"></div>
 
<div class="absolute bottom-0 left-0 top-0 p-4 pr-4" style="width:45%;">
  <img loading="lazy" decoding="async" src="/img/rep/teacher_heart.webp" alt="" class="w-full h-full object-cover rounded-3xl" style="object-position: center bottom;">
</div>
 
    <!-- Три шага — поверх фото снизу слева -->
    <div class="md:block hidden absolute bottom-4 z-10" style="left:16px;width:calc(45% - 32px);">
      <div class="rounded-2xl p-4" style="background:rgba(255,255,255);backdrop-filter:blur(12px);border:1px solid rgba(255,255,255);">
        <div class="flex items-start gap-3">
          <div class="flex flex-col items-center gap-1 flex-1">
            <div class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold text-white" style="background:#EBF0FF; color: #0D47D9;">1</div>
            <p class="text-xs text-center font-medium text-gray-500 mt-1">Оставьте<br>заявку</p>
          </div>
          <div style="color:rgba(255,255,255,0.3);margin-top:8px;font-size:12px;">
            <img loading="lazy" decoding="async" src="/img/rep/curved-arrow.png" alt="" class="w-8 h-8 object-contain" style="transform:rotate(40deg);">
          </div>
          <div class="flex flex-col items-center gap-1 flex-1">
            <div class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold text-white" style="background:#EBF0FF; color: #0D47D9;">2</div>
            <p class="text-xs text-center font-medium text-gray-500 mt-1">Обсудим что да как</p>
          </div>
          <div style="color:rgba(255,255,255,0.3);margin-top:8px;font-size:12px;">
            <img loading="lazy" decoding="async" src="/img/rep/curved-arrow.png" alt="" class="w-8 h-8 object-contain" style="transform:rotate(40deg);">
          </div>
          <div class="flex flex-col items-center gap-1 flex-1">
            <div class="w-7 h-7 rounded-lg flex items-center justify-center text-xs font-bold text-white" style="background:#EBF0FF; color: #0D47D9;">3</div>
            <p class="text-xs text-center font-medium text-gray-500 mt-1">Придёте на занятие</p>
          </div>
        </div>
      </div>
    </div>

    <!-- Фото для мобильной версии — над формой -->
    <div class="block md:hidden relative z-10 mb-2">
      <img loading="lazy" decoding="async" src="/img/rep/teacher_heart.webp" alt="" class="w-full rounded-3xl object-cover" style="max-height:320px; object-position: center top;">
    </div>
 
    <!-- Форма — белая карточка справа поверх фона -->
    <div class="absolute top-0 right-0 bottom-0 flex items-center p-4 pl-0" style="width:55%;">
      <div class="bg-white rounded-2xl p-8 w-full shadow-2xl">
        <h2 class="text-2xl md:text-4xl font-black text-gray-900 leading-tight tracking-tight mb-4">
          Начните подготовку —<br>первый урок бесплатно
        </h2>
        <!-- <p class="text-sm text-gray-500 leading-relaxed mb-2">
          Никаких обязательств. Познакомимся, разберём уровень и составим план.
        </p> -->
        <div class="signup-teacher-note signup-teacher-note--pill"><i></i>Обычно отвечаю в течение 15 минут</div>
 
        <form id="lead-form" class="ts-form" action="{{ route('rep.lead') }}" method="POST" onsubmit="return submitTrialSteps(event, leadFormLoadedAt)">
        @csrf
          <input type="hidden" name="source" value="Форма внизу страницы">
          <!-- Honeypot: невидимое человеку поле-ловушка для ботов.
               Не display:none/hidden — некоторые боты это распознают и пропускают такие поля,
               поэтому прячем через off-screen позиционирование + opacity, а не через display. -->
          <div style="position:absolute;left:-9999px;top:-9999px;opacity:0;height:0;width:0;overflow:hidden;" aria-hidden="true">
            <label for="lead-website">Website</label>
            <input type="text" id="lead-website" name="website" tabindex="-1" autocomplete="off">
          </div>
          <div class="ts"></div><!-- шаги рисует initTrialSteps() -->
        </form>
      </div>
    </div>

  </div>
</section>

<script>
  // Время загрузки формы — боты обычно отправляют форму мгновенно после парсинга страницы,
  // живой человек тратит на заполнение хотя бы пару секунд.
  const leadFormLoadedAt = Date.now();
  const MIN_FILL_TIME_MS = 2500;

  // Простая защита от ботов перед обычной отправкой формы (без AJAX — форма
  // уходит обычным POST в RepLeadController и получает редирект на /rep/thanks).
  function checkAntiBot(e, openedAt) {
    const honeypot = e.target.querySelector('input[name="website"]');
    const elapsed = Date.now() - openedAt;
    if ((honeypot && honeypot.value !== '') || elapsed < MIN_FILL_TIME_MS) {
      console.warn('Заявка отклонена как бот-трафик');
      e.preventDefault();
      return false;
    }
    return true;
  }

  // --- Модалка "Записаться" — общая для кнопок "Попробовать/Начать" по всему сайту ---
  let signupModalOpenedAt = 0;
  function openSignupModal(tariff, location) {
    signupModalOpenedAt = Date.now();
    const tariffLine = document.getElementById('signup-tariff-line');
    const sourceInput = document.getElementById('signup-source');
    if (tariff) {
      tariffLine.textContent = 'Выбранный тариф: ' + tariff;
      tariffLine.style.display = 'block';
      sourceInput.value = 'Попап — тариф: ' + tariff;
    } else {
      tariffLine.style.display = 'none';
      // location — где именно на странице находится кнопка (шапка/хиро/блок),
      // чтобы в CRM разные кнопки не сливались в один одинаковый источник
      sourceInput.value = 'Попап — ' + (location || 'запись');
    }
    resetTrialSteps(document.getElementById('signup-form'));
    document.getElementById('signupModal').classList.add('open');
    document.documentElement.style.overflow = 'hidden'; // страница под окном не прокручивается
  }
  function closeSignupModal() {
    document.getElementById('signupModal').classList.remove('open');
    document.documentElement.style.overflow = '';
  }
  function closeSignupModalBg(e) {
    if (e.target === document.getElementById('signupModal')) closeSignupModal();
  }

  // --- Пошаговая запись на пробное: класс → мессенджер → контакт ---
  // В обработчике заявок нет поля «класс», поэтому класс уходит в поле name.
  const TS_ARROW = '<svg class="ts-opt-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6l6 6-6 6"/></svg>';
  const TS_GRADES = [
    { value: '10 класс' },
    { value: '11 класс' },
    { value: 'Уже закончил школу', label: 'Уже закончил(а) школу' }
  ];
  const TS_CHANNELS = {
    Telegram: {
      icon: '/img/rep/Telegram_2019_Logo.svg',
      label: 'Ваш username или номер в Telegram',
      placeholder: '@username или +7 999 000-00-00',
      type: 'text', inputmode: 'text',
      warn: 'Проверьте, что username написан верно, а номер не скрыт в настройках приватности Telegram, — иначе я не смогу вам написать.'
    },
    Max: {
      icon: '/img/rep/max-messenger-sign-logo.svg',
      label: 'Номер телефона, привязанный к Max',
      placeholder: '+7 (999) 000-00-00',
      type: 'tel', inputmode: 'tel',
      warn: 'Я найду вас в Max по этому номеру. Если в настройках приватности Max поиск по номеру закрыт, я не смогу вам написать — проверьте это заранее.'
    }
  };

  function initTrialSteps(form) {
    form.querySelector('.ts').innerHTML = `
      <input type="hidden" name="name">
      <input type="hidden" name="contact_method">
      <div class="ts-progress">
        <button type="button" class="ts-back" aria-label="Назад"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 6l-6 6 6 6"/></svg></button>
        <span class="ts-segs"><i></i><i></i><i></i></span>
        <span class="ts-progress-text"></span>
      </div>

      <div class="ts-step" data-step="1">
        <div class="ts-q">В каком вы классе?</div>
        <div class="ts-options">
          ${TS_GRADES.map(g => `
            <button type="button" class="ts-opt ts-opt--text" data-grade="${g.value}">
              <span class="ts-opt-text">${g.label || g.value}</span>
              ${TS_ARROW}
            </button>`).join('')}
        </div>
      </div>

      <div class="ts-step" data-step="2" hidden>
        <div class="ts-q">Где вам удобнее общаться?</div>
        <div class="ts-options">
          ${Object.keys(TS_CHANNELS).map(k => `
            <button type="button" class="ts-opt" data-channel="${k}">
              <span class="ts-opt-icon"><img src="${TS_CHANNELS[k].icon}" alt=""></span>
              <span class="ts-opt-text">${k}</span>
              ${TS_ARROW}
            </button>`).join('')}
        </div>
      </div>

      <div class="ts-step" data-step="3" hidden>
        <div class="ts-chips"></div>
        <label class="ts-q ts-contact-label"></label>
        <div class="ts-field">
          <img alt="">
          <input type="text" name="contact" class="ts-input" autocomplete="off">
        </div>
        <div class="ts-error" hidden></div>
        <div class="ts-warn">
          <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="M12 8v4M12 16h.01"/></svg>
          <span></span>
        </div>
        <button type="submit" class="ts-submit">Записаться на бесплатное занятие <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></button>
        <p class="ts-consent">Отправляя заявку, вы даёте <a href="{{ route('rep.consent') }}" target="_blank">согласие на обработку персональных данных</a></p>
      </div>`;

    form.querySelectorAll('[data-grade]').forEach(b => b.addEventListener('click', () => {
      form._tsGrade = b.dataset.grade;
      form.elements.name.value = 'Класс: ' + b.dataset.grade;
      tsMarkPicked(form, '[data-grade]', b);
      tsGo(form, 2);
    }));
    form.querySelectorAll('[data-channel]').forEach(b => b.addEventListener('click', () => {
      const key = b.dataset.channel, c = TS_CHANNELS[key];
      const input = form.elements.contact;
      if (form.elements.contact_method.value !== key) input.value = '';
      form.elements.contact_method.value = key;
      tsMarkPicked(form, '[data-channel]', b);
      form.querySelector('.ts-contact-label').textContent = c.label;
      form.querySelector('.ts-warn span').textContent = c.warn;
      form.querySelector('.ts-field img').src = c.icon;
      input.type = c.type; input.inputMode = c.inputmode; input.placeholder = c.placeholder;
      tsClearError(form);
      tsRenderChips(form);
      tsGo(form, 3);
      // на телефоне не открываем клавиатуру сразу — она закрывает предупреждение
      if (window.matchMedia('(min-width: 769px)').matches) input.focus();
    }));
    form.querySelector('.ts-back').addEventListener('click', () => tsGo(form, form._tsStep - 1, true));

    const input = form.elements.contact;
    input.addEventListener('input', () => {
      tsClearError(form);
      if (form.elements.contact_method.value === 'Max') input.value = tsFormatPhone(input.value);
    });
    // в Telegram username без «@» — добавляем сами
    input.addEventListener('blur', () => {
      if (form.elements.contact_method.value === 'Telegram' && /^[A-Za-z][A-Za-z0-9_]{3,}$/.test(input.value.trim())) {
        input.value = '@' + input.value.trim();
      }
    });
    tsGo(form, 1);
  }

  function tsMarkPicked(form, selector, picked) {
    form.querySelectorAll(selector).forEach(b => b.classList.toggle('is-picked', b === picked));
  }

  function tsRenderChips(form) {
    const pen = '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20h4L19 9l-4-4L4 16z"/></svg>';
    const ch = form.elements.contact_method.value;
    form.querySelector('.ts-chips').innerHTML =
      `<button type="button" class="ts-chip" data-goto="1">${form._tsGrade === 'Уже закончил школу' ? 'Закончил(а) школу' : form._tsGrade} ${pen}</button>` +
      `<button type="button" class="ts-chip" data-goto="2"><img src="${TS_CHANNELS[ch].icon}" alt="">${ch} ${pen}</button>`;
    form.querySelectorAll('[data-goto]').forEach(b => b.addEventListener('click', () => tsGo(form, +b.dataset.goto, true)));
  }

  function tsGo(form, step, back) {
    form._tsStep = step;
    form.querySelectorAll('.ts-step').forEach(el => {
      const on = +el.dataset.step === step;
      el.hidden = !on;
      el.classList.toggle('ts-step--back', on && !!back);
    });
    form.querySelectorAll('.ts-segs i').forEach((seg, i) => seg.classList.toggle('on', i < step));
    form.querySelector('.ts-progress-text').textContent = 'Шаг ' + step + ' из 3';
    form.querySelector('.ts-back').disabled = step === 1;
  }

  function tsFormatPhone(v) {
    let d = v.replace(/\D/g, '');
    if (!d) return '';
    if (d[0] === '8') d = '7' + d.slice(1);
    if (d[0] !== '7') d = '7' + d;
    d = d.slice(0, 11);
    let out = '+7';
    if (d.length > 1) out += ' (' + d.slice(1, 4);
    if (d.length >= 4) out += ')';
    if (d.length > 4) out += ' ' + d.slice(4, 7);
    if (d.length > 7) out += '-' + d.slice(7, 9);
    if (d.length > 9) out += '-' + d.slice(9, 11);
    return out;
  }

  function tsClearError(form) {
    form.querySelector('.ts-error').hidden = true;
    form.elements.contact.classList.remove('is-invalid');
  }

  function tsSetLoading(form, on) {
    const btn = form.querySelector('.ts-submit');
    if (!btn._label) btn._label = btn.innerHTML;
    btn.disabled = on;
    btn.innerHTML = on ? '<span class="ts-spinner"></span>Отправляем…' : btn._label;
  }

  function resetTrialSteps(form) {
    form.elements.name.value = '';
    form.elements.contact_method.value = '';
    form.elements.contact.value = '';
    form.querySelectorAll('.ts-opt').forEach(b => b.classList.remove('is-picked'));
    tsClearError(form);
    tsSetLoading(form, false);
    tsGo(form, 1);
  }

  function submitTrialSteps(e, openedAt) {
    const form = e.target;
    const input = form.elements.contact;
    const value = input.value.trim();
    const digits = value.replace(/\D/g, '');
    const isPhone = digits.length >= 10 && digits.length <= 12 && /^[+\d\s()\-]+$/.test(value);
    const isUsername = /^@?[A-Za-z0-9_]{5,32}$/.test(value);
    const isMax = form.elements.contact_method.value === 'Max';
    if (!(isMax ? isPhone && digits.length === 11 : isPhone || isUsername)) {
      e.preventDefault();
      const err = form.querySelector('.ts-error');
      err.textContent = !value ? 'Заполните это поле'
        : isMax ? 'Введите номер полностью, например +7 (999) 000-00-00'
        : 'Введите username (например, @ivan_ege) или номер телефона';
      err.hidden = false;
      input.classList.add('is-invalid');
      input.focus();
      return false;
    }
    if (!checkAntiBot(e, openedAt)) return false;
    tsSetLoading(form, true);
    return true;
  }

  document.querySelectorAll('.ts-form').forEach(initTrialSteps);
  // «Назад» в браузере со страницы «Спасибо» возвращает страницу из кеша — снимаем «Отправляем…»
  window.addEventListener('pageshow', e => { if (e.persisted) document.querySelectorAll('.ts-form').forEach(f => tsSetLoading(f, false)); });
  document.addEventListener('keydown', e => {
    if (e.key === 'Escape' && document.getElementById('signupModal').classList.contains('open')) closeSignupModal();
  });
</script>

<style>
/* Точки под свайп-каруселями — подсказка, что блок листается (только мобилка) */
.m-dots { display: none; }
@media (max-width: 768px) {
  .m-dots { display: flex; justify-content: center; gap: 6px; margin-top: 10px; }
  .m-dots span { width: 7px; height: 7px; border-radius: 999px; background: #D1D5DB; transition: all .25s ease; }
  .m-dots span.on { width: 20px; background: #0D47D9; }
}
</style>
<script>
// count — сколько уникальных карточек (в отзывах карточки продублированы для бесконечной ленты на ПК)
function addCarouselDots(scroller, items, count) {
  if (!scroller || !items.length) return;
  var dots = document.createElement('div');
  dots.className = 'm-dots';
  for (var i = 0; i < count; i++) dots.appendChild(document.createElement('span'));
  scroller.insertAdjacentElement('afterend', dots);
  function update() {
    var center = scroller.scrollLeft + scroller.clientWidth / 2, best = 0, min = Infinity;
    // сортируем по положению на экране: в «интересненьком» порядок карточек на мобилке меняется через CSS order
    items.slice().sort(function (a, b) { return a.offsetLeft - b.offsetLeft; }).forEach(function (el, i) {
      var d = Math.abs(el.offsetLeft + el.offsetWidth / 2 - center);
      if (d < min) { min = d; best = i; }
    });
    Array.prototype.forEach.call(dots.children, function (d, i) { d.classList.toggle('on', i === best % count); });
  }
  scroller.addEventListener('scroll', update, { passive: true });
  window.addEventListener('resize', update);
  update();
}
document.addEventListener('DOMContentLoaded', function () {
  var ex = document.getElementById('extras-cards');
  if (ex) addCarouselDots(ex, Array.prototype.slice.call(ex.children), ex.children.length);
  var rv = document.getElementById('reviews-viewport');
  if (rv) {
    var cards = Array.prototype.slice.call(rv.querySelectorAll('.review-card'));
    addCarouselDots(rv, cards, Math.max(1, Math.round(cards.length / 2)));
  }
});
</script>
<footer style="background:#18181B;">
<script>document.addEventListener("DOMContentLoaded",function(){var y=document.getElementById("footer-year");if(y)y.textContent=new Date().getFullYear();});</script>
  <div class="max-w-6xl mx-auto px-16 py-10">
    <div class="flex items-center justify-between flex-wrap gap-6">

      <!-- Лого + копирайт -->
      <div>
        <div class="text-white font-bold text-base mb-1">Александр Полтавский</div>
        <div class="text-sm" style="color:rgba(255,255,255,0.35);">© <span id="footer-year">2026</span> · Репетитор по истории и обществознанию</div>
      </div>

    </div>

    <!-- Юридическая информация. Документы — resources/views/legal, данные — config/legal.php -->
    <div class="footer-legal">
      <div>
        <div class="footer-legal-title">Документы</div>
        <a href="{{ route('rep.offer') }}" target="_blank">Публичная оферта</a>
        <a href="{{ route('rep.offer') }}#payment" target="_blank">Оплата и возврат</a>
        <a href="{{ route('rep.privacy') }}" target="_blank">Политика обработки персональных данных</a>
        <a href="{{ route('rep.consent') }}" target="_blank">Согласие на обработку персональных данных</a>
        <a href="{{ route('rep.ads') }}" target="_blank">Согласие на рекламные сообщения</a>
      </div>
      <div>
        <div class="footer-legal-title">Реквизиты</div>
        <p>{{ config('legal.name') }}</p>
        <p>{{ config('legal.status') }}</p>
        <p>ИНН {{ config('legal.inn') }}</p>
      </div>
      <div>
        <div class="footer-legal-title">Контакты</div>
        @include('legal.contacts')
      </div>
    </div>
  </div>
</footer>
 
<script>
const reviews = [
  { name: 'Аня К.', sub: 'Поступила в МГИМО', score: 'История — 89', quote: 'Сдала историю на 89! До этого не понимала предмет вообще.', video: 'iJ3LPU1BjVcSCh2FCxRj2J' },
  { name: 'Максим Р.', sub: 'Поступил в НИУ ВШЭ', score: 'Общество — 91', quote: 'Обществознание 91 балл — сам не верил. Уроки реально интересные.', video: '2FREwHkDmRxCQzKijLbnKT', videoRatio: 179.1 },
  { name: 'Даша М.', sub: 'Поступила на бюджет в МГУ', score: 'История — 84', quote: 'История 84, общество 88 — бюджет! Начинала с нуля в сентябре.', video: 'vkkDsV5z6HGs43YuvXfRQy', videoRatio: 56.1 },
  { name: 'Илья С.', sub: 'Поступил в РУДН', score: 'Общество — 87', quote: 'Думал, что 80+ нереально для меня. Оказалось реально.', video: '0MS3r4feVJaSaozZrmauGK', videoRatio: 56.25 },
  { name: 'Катя В.', sub: 'Поступила в СПбГУ', score: 'История — 92', quote: '92 по истории — мама не верила. Объясняет как друг, а не учитель.', video: 'awPDZ45pckDHHYx66vSPPa', videoRatio: 56.25 },
];

function openModal(i) {
  const r = reviews[i];
  const modalVideo = document.getElementById('modalVideo');

  if (r.video) {
    // Видео подставляется в DOM только по клику (ленивая загрузка Kinescope-плеера)
    modalVideo.style.aspectRatio = 'auto';
    modalVideo.innerHTML = `
      <div style="position:relative;padding-top:${r.videoRatio || 56.72}%;width:100%;">
        <iframe src="https://kinescope.io/embed/${r.video}" allow="autoplay; fullscreen; picture-in-picture; encrypted-media; gyroscope; accelerometer; clipboard-write; screen-wake-lock;" frameborder="0" allowfullscreen style="position:absolute;width:100%;height:100%;top:0;left:0;"></iframe>
      </div>
    `;
  } else {
    modalVideo.style.aspectRatio = '9/16';
    modalVideo.innerHTML = `
      <div style="text-align:center;color:rgba(255,255,255,0.4);">
        <div style="font-size:48px;margin-bottom:12px;">🎬</div>
        <div style="font-size:14px;">Видео скоро будет</div>
      </div>
    `;
  }

  document.getElementById('videoModal').classList.add('open');
}
// Фрагмент урока — кнопка «плей» в «Разбираем тему онлайн». ID видео из Kinescope
// (как в reviews выше); если пусто — в модалке показывается заглушка.
const LESSON_VIDEO = '0Yk6HqDERJGSoVyxMzNwrT';
function openLessonVideo() {
  const modalVideo = document.getElementById('modalVideo');
  document.querySelector('#videoModal .modal-inner').classList.add('modal-inner--wide');
  modalVideo.style.aspectRatio = '16/9';
  modalVideo.innerHTML = LESSON_VIDEO
    ? `<iframe src="https://kinescope.io/embed/${LESSON_VIDEO}?autoplay=1" allow="autoplay; fullscreen; picture-in-picture; encrypted-media; gyroscope; accelerometer; clipboard-write; screen-wake-lock;" frameborder="0" allowfullscreen style="width:100%;height:100%;display:block;"></iframe>`
    : `<div style="text-align:center;color:rgba(255,255,255,0.4);"><div style="font-size:48px;margin-bottom:12px;">🎬</div><div style="font-size:14px;">Здесь будет фрагмент урока</div></div>`;
  document.getElementById('videoModal').classList.add('open');
}
function closeModal(e) { if(e.target===document.getElementById('videoModal')) closeModalDirect(); }
function closeModalDirect() {
  document.getElementById('videoModal').classList.remove('open');
  document.querySelector('#videoModal .modal-inner').classList.remove('modal-inner--wide');
  // Стираем iframe при закрытии, чтобы видео не играло в фоне
  document.getElementById('modalVideo').innerHTML = '';
}
</script>
 
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/gsap.min.js"></script>
<script src="https://cdnjs.cloudflare.com/ajax/libs/gsap/3.12.5/ScrollTrigger.min.js"></script>
<script>
  gsap.registerPlugin(ScrollTrigger);
 
  gsap.utils.toArray('.fact-item').forEach((el, i) => {
    gsap.to(el, {
      opacity: 1, x: 0, duration: 0.5, ease: 'power2.out',
      delay: i * 0.1,
      scrollTrigger: { trigger: el, start: 'top 88%', toggleActions: 'play none none none' }
    });
  });
 
  gsap.utils.toArray('.stat-item').forEach((el, i) => {
    gsap.to(el, {
      opacity: 1, y: 0, duration: 0.6, ease: 'power2.out',
      delay: i * 0.12,
      scrollTrigger: { trigger: el, start: 'top 90%', toggleActions: 'play none none none' }
    });
  });

  const isMobileHow = window.matchMedia('(max-width: 768px)').matches;

  /* Десктоп: заголовок пином сверху секции + карточки проявляются на скролле.
     Мобилка: стопка карточек целиком на CSS (position:sticky, см. медиа-запрос
     в <style> выше) — ни одной строчки JS. Раньше тут была куча ручного
     JS-расчёта под закреплённый заголовок, и на реальных устройствах это
     регулярно ломалось (дёргалось, карточки прыгали) — то, что не смог
     воспроизвести в тестах на компьютере, стабильно ловилось на телефоне.
     Простейшая версия — самая надёжная: браузер сам анимирует sticky в
     композиторе, без JS означает нечему сбоить. */
  if (!isMobileHow) {
    ScrollTrigger.create({
      trigger: '#how-inner',
      start: 'top 100px',
      end: 'bottom bottom',
      pin: '#how-left',
      pinSpacing: false,
    });

    gsap.utils.toArray('.card-item').forEach((card) => {
      gsap.to(card, {
        opacity: 1, y: 0, duration: 0.7, ease: 'power2.out',
        scrollTrigger: { trigger: card, start: 'top 85%', toggleActions: 'play none none none' }
      });
    });
  }

window.addEventListener('load', () => setTimeout(() => ScrollTrigger.refresh(), 100));
</script>
 

 
<script>
  function toggleFaq(el) {
    const isOpen = el.classList.contains('open');
    document.querySelectorAll('.faq-item').forEach(i => i.classList.remove('open'));
    if (!isOpen) el.classList.add('open');
  }
</script>
 

 
<!-- STORY MODAL -->
<style>
@keyframes prog {
  from { width: 0; }
  to { width: 100%; }
}

.story-card {
  transition: transform 0.3s ease, opacity 0.3s ease;
}
.story-slide-left {
  animation: slideInLeft 0.3s ease forwards;
}
.story-slide-right {
  animation: slideInRight 0.3s ease forwards;
}
@keyframes slideInLeft {
  from { transform: translateX(100%); opacity: 0; }
  to { transform: translateX(0); opacity: 1; }
}
@keyframes slideInRight {
  from { transform: translateX(-100%); opacity: 0; }
  to { transform: translateX(0); opacity: 1; }
}

.story-modal {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 100;
  background: rgba(0,0,0,0.85);
  align-items: center;
  justify-content: center;
}
.story-modal.open { display: flex; }
.story-wrap {
  position: relative;
  display: flex;
  align-items: center;
  gap: 16px;
}
.story-side {
  width: 60px;
  height: 400px;
  border-radius: 12px;
  overflow: hidden;
  opacity: 0.4;
  flex-shrink: 0;
  cursor: pointer;
  transition: opacity 0.2s;
}
.story-side:hover { opacity: 0.6; }
.story-side img, .story-side video {
  width: 100%;
  height: 100%;
  object-fit: cover;
}
.story-card {
  width: 340px;
  height: 580px;
  border-radius: 20px;
  overflow: hidden;
  position: relative;
  flex-shrink: 0;
  background: #0D47D9;
}
.story-close {
  position: fixed;
  top: 24px;
  right: 24px;
  width: 40px;
  height: 40px;
  background: rgba(255,255,255,0.15);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 20px;
  cursor: pointer;
  z-index: 101;
}
.story-nav {
  position: absolute;
  top: 0;
  bottom: 0;
  width: 50%;
  cursor: pointer;
  z-index: 10;
}
.story-nav-left { left: 0; }
.story-nav-right { right: 0; }
.story-arrow {
  position: absolute;
  top: 50%;
  transform: translateY(-50%);
  width: 32px;
  height: 32px;
  background: rgba(255,255,255,0.2);
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  color: white;
  font-size: 14px;
}
.story-arrow-left { left: 8px; }
.story-arrow-right { right: 8px; }
</style>

<div id="storyModal" class="story-modal" onclick="closeStoryOutside(event)">
  <div class="story-close" onclick="closeStoryDirect()">×</div>
  <div class="story-wrap">
    <!-- Превью слева -->
    <div class="story-side" id="storySideLeft" onclick="prevStory()"></div>

    <!-- Основная карточка -->
    <div class="story-card" id="storyCard">
      <!-- Прогресс-бар -->
      <div id="storyProgress" style="position:absolute;top:12px;left:12px;right:12px;display:flex;gap:4px;z-index:5;"></div>

      <!-- Шапка -->
      <div style="position:absolute;top:28px;left:12px;right:12px;display:flex;align-items:center;gap:8px;z-index:5;">
        <div id="storyAvatar" style="width:36px;height:36px;border-radius:50%;background:rgba(255,255,255,0.2);display:flex;align-items:center;justify-content:center;font-size:16px;border:2px solid rgba(255,255,255,0.4);overflow:hidden;"></div>
        <div>
          <div style="font-size:13px;font-weight:700;color:white;">Александр Полтавский</div>
          <div id="storyCategory" style="font-size:11px;color:rgba(255,255,255,0.6);"></div>
        </div>
      </div>

      <!-- Контент -->
      <div id="storyBg" style="position:absolute;inset:0;"></div>
      <div id="storyMedia" style="position:absolute;inset:0;"></div>
      <div id="storyContent" style="position:absolute;left:0;right:0;bottom:0;padding:20px;z-index:5;"></div>

      <!-- Навигация кликом -->
      <div class="story-nav story-nav-left" onclick="prevStory()">
        <div class="story-arrow story-arrow-left">‹</div>
      </div>
      <div class="story-nav story-nav-right" onclick="nextStory()">
        <div class="story-arrow story-arrow-right">›</div>
      </div>
    </div>

    <!-- Превью справа -->
    <div class="story-side" id="storySideRight" onclick="nextStory()"></div>
  </div>
</div>

<script>
// ============================================================
// СТОРИС — РЕДАКТИРУЙ ЗДЕСЬ
// ============================================================
// Каждая группа = один кружок на странице
// Каждый slides[] = один слайд внутри группы
//
// Поля слайда:
//   bg       — CSS градиент или цвет фона
//   image    — путь к картинке, например 'images/story1.jpg'
//   video    — путь к видео,    например 'videos/story1.mp4'
//   title    — заголовок
//   text     — подпись
//   dark     — true если фон светлый (текст будет тёмным)
//   cta      — текст кнопки
//   ctaLink  — ссылка кнопки
//   duration — время в мс (по умолчанию 5000; для видео ставь null)
// ============================================================

const storyGroups = [
  {
    label: 'О нас',
    avatar: '👨‍🏫',
    slides: [
      { bg: 'linear-gradient(160deg,#0D47D9,#1a5aff)', image:null, video:null, title:'Привет, я Александр', text:'Готовлю к ЕГЭ по истории и обществознанию с 2019 года. Более 50 учеников сдали на 80+ баллов.', cta:'Обо мне', ctaLink:'#about', duration:5000 },
      { bg: 'linear-gradient(160deg,#0a35a8,#0D47D9)', image:null, video:null, title:'Сдал ЕГЭ на 96 и 92', text:'В 2018 году сам сдал ЕГЭ: обществознание на 96 баллов, историю на 92. Знаю экзамен изнутри.', cta:null, ctaLink:null, duration:5000 },
    ]
  },
  {
    label: 'Результаты',
    avatar: '📊',
    slides: [
      { bg: 'linear-gradient(160deg,#1a3fd4,#0D47D9)', image:null, video:null, title:'93% сдают на 85+', text:'Мои ученики стабильно показывают результаты выше среднего по России.', cta:'Смотреть отзывы', ctaLink:'#reviews', duration:5000 },
      { bg: 'linear-gradient(160deg,#0D47D9,#4C7AFF)', image:null, video:null, title:'Аня — 89 по истории', text:'"Поступила в МГИМО на бюджет. Начинала с нуля в сентябре."', cta:null, ctaLink:null, duration:5000 },
      { bg: 'linear-gradient(160deg,#0a35a8,#1a3fd4)', image:null, video:null, title:'Максим — 91 по обществу', text:'"Поступил в НИУ ВШЭ. Уроки реально интересные, не скучно."', cta:'Все отзывы', ctaLink:'#reviews', duration:5000 },
    ]
  },
  {
    label: 'Предметы',
    avatar: '📚',
    slides: [
      { bg: 'linear-gradient(160deg,#FFBE00,#FFD93D)', image:null, video:null, title:'История', text:'От Рюрика до XXI века — систематизируем даты, события и причинно-следственные связи.', dark:true, cta:'Подробнее', ctaLink:'#subjects', duration:5000 },
      { bg: 'linear-gradient(160deg,#D6E4FF,#EBF0FF)', image:null, video:null, title:'Обществознание', text:'Право, экономика, политика — разберём каждую тему так, чтобы писал эссе уверенно.', dark:true, cta:'Подробнее', ctaLink:'#subjects', duration:5000 },
    ]
  },
  {
    label: 'Отзывы',
    avatar: '💬',
    slides: [
      { bg: 'linear-gradient(160deg,#0D47D9,#1a5aff)', image:null, video:null, title:'Даша — бюджет в МГУ', text:'"История 84, общество 88. Начинала с нуля в сентябре."', cta:'Все отзывы', ctaLink:'#reviews', duration:5000 },
      { bg: 'linear-gradient(160deg,#0a35a8,#0D47D9)', image:null, video:null, title:'Катя — 92 по истории', text:'"Мама не верила. Александр объясняет как друг, а не как учитель."', cta:null, ctaLink:null, duration:5000 },
    ]
  },
  {
    label: 'Как учимся',
    avatar: '🎯',
    slides: [
      { bg: 'linear-gradient(160deg,#0D47D9,#4C7AFF)', image:null, video:null, title:'Живые уроки в Zoom', text:'2-3 раза в неделю, 60 минут. Разбираем тему + практика на реальных заданиях ЕГЭ.', cta:null, ctaLink:null, duration:5000 },
      { bg: 'linear-gradient(160deg,#1a3fd4,#0D47D9)', image:null, video:null, title:'Домашние задания с проверкой', text:'Каждое ДЗ проверяю лично с развёрнутым комментарием — где ошибся и как исправить.', cta:'Записаться', ctaLink:'#cta', duration:5000 },
    ]
  },
];

// ============================================================
// ДВИЖОК — не трогай
// ============================================================
let curGroup=0, curSlide=0, timer=null, videoEl=null;

function openStory(groupIndex) {
  curGroup=groupIndex; curSlide=0;
  document.getElementById('storyModal').classList.add('open');
  document.body.style.overflow='hidden';
  renderStory();
}

function renderStory(direction = null) {
  clearTimeout(timer);
  if(videoEl){videoEl.pause();videoEl=null;}

  const card = document.getElementById('storyCard');
  if(direction) {
    card.classList.remove('story-slide-left','story-slide-right');
    void card.offsetWidth;
    card.classList.add(direction==='left'?'story-slide-left':'story-slide-right');
  }

  const group=storyGroups[curGroup], slide=group.slides[curSlide];

  document.getElementById('storyProgress').innerHTML=group.slides.map((_,i)=>
    `<div style="flex:1;height:3px;border-radius:2px;background:rgba(255,255,255,0.3);overflow:hidden;">
      <div style="height:100%;background:white;${i<curSlide?'width:100%':i===curSlide?'width:0;animation:prog '+(slide.duration||5000)+'ms linear forwards':'width:0'}"></div>
    </div>`).join('');

  document.getElementById('storyAvatar').textContent=group.avatar;
  document.getElementById('storyCategory').textContent=group.label;
  document.getElementById('storyBg').style.background=slide.bg||'#0D47D9';

  const mediaEl=document.getElementById('storyMedia');
  mediaEl.innerHTML='';
  if(slide.video){
    videoEl=document.createElement('video');
    videoEl.src=slide.video; videoEl.autoplay=true; videoEl.muted=true; videoEl.playsinline=true;
    videoEl.style.cssText='position:absolute;inset:0;width:100%;height:100%;object-fit:cover;';
    videoEl.onended=()=>nextSlide();
    mediaEl.appendChild(videoEl);
  } else if(slide.image){
    mediaEl.innerHTML=`<img loading="lazy" decoding="async" src="${slide.image}" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;">`;
  }
  if(slide.image||slide.video){
    const ov=document.createElement('div');
    ov.style.cssText='position:absolute;inset:0;background:linear-gradient(to top,rgba(0,0,0,0.7) 0%,rgba(0,0,0,0.1) 60%,transparent 100%);';
    mediaEl.appendChild(ov);
  }

  const tc=(slide.dark&&!slide.image&&!slide.video)?'#111827':'white';
  const sc=(slide.dark&&!slide.image&&!slide.video)?'rgba(0,0,0,0.6)':'rgba(255,255,255,0.85)';
  const bc=(slide.dark&&!slide.image&&!slide.video)?'#0D47D9':'rgba(255,255,255,0.15)';
  document.getElementById('storyContent').innerHTML=`
    <div style="font-size:22px;font-weight:900;color:${tc};margin-bottom:8px;line-height:1.2;">${slide.title}</div>
    <div style="font-size:14px;color:${sc};line-height:1.6;margin-bottom:${slide.cta?'14px':'0'}">${slide.text}</div>
    ${slide.cta?`<a href="${slide.ctaLink}" onclick="closeStoryDirect()" style="display:block;background:${bc};border:1px solid rgba(255,255,255,0.3);backdrop-filter:blur(8px);color:white;text-align:center;padding:13px;border-radius:12px;font-size:14px;font-weight:700;text-decoration:none;">${slide.cta} →</a>`:''}
  `;

  const pg=storyGroups[curGroup-1], ng=storyGroups[curGroup+1];
  const sl=document.getElementById('storySideLeft'), sr=document.getElementById('storySideRight');
  sl.style.background=pg?pg.slides[0].bg:'transparent'; sl.style.opacity=pg?'0.4':'0'; sl.style.pointerEvents=pg?'auto':'none';
  sr.style.background=ng?ng.slides[0].bg:'transparent'; sr.style.opacity=ng?'0.4':'0'; sr.style.pointerEvents=ng?'auto':'none';

  if(!slide.video) timer=setTimeout(()=>nextSlide(), slide.duration||5000);
}

function nextSlide() {
  const g = storyGroups[curGroup];
  if (curSlide < g.slides.length - 1) {
    curSlide++; renderStory(null); // внутри группы — без анимации
  } else if (curGroup < storyGroups.length - 1) {
    curGroup++; curSlide = 0; renderStory('left'); // смена группы — анимация
  } else closeStoryDirect();
}

function prevStory() {
  if (curSlide > 0) {
    curSlide--; renderStory(null); // внутри группы — без анимации
  } else if (curGroup > 0) {
    curGroup--; curSlide = storyGroups[curGroup].slides.length - 1; renderStory('right'); // смена группы — анимация
  }
}
function nextStory(){nextSlide();}
function closeStoryOutside(e){if(e.target===document.getElementById('storyModal'))closeStoryDirect();}
function closeStoryDirect(){
  if(videoEl){videoEl.pause();videoEl=null;}
  document.getElementById('storyModal').classList.remove('open');
  document.body.style.overflow='';
  clearTimeout(timer);
}
document.addEventListener('keydown', e => {
  if (!document.getElementById('storyModal').classList.contains('open')) return;
  if (e.key === 'Escape') closeStoryDirect();
  if (e.key === 'ArrowRight') nextSlide();
  if (e.key === 'ArrowLeft') prevStory();
});
</script>
<!-- Sticky кнопка -->
<div id="sticky-btn" style="display:none;position:fixed;bottom:28px;left:50%;transform:translateX(-50%);z-index:999;">
  <a href="#cta" style="display:inline-flex;align-items:center;gap:8px;background:linear-gradient(135deg,#0D47D9 0%,#4C7AFF 100%);color:white;font-family:'Golos Text',sans-serif;font-size:20px;font-weight:600;padding:14px 28px;border-radius:50px;text-decoration:none;outline: 4px solid white;white-space:nowrap;">
    <span aria-hidden="true">🎓</span> Бесплатное занятие
  </a>
</div>

<script>
const btn = document.getElementById('sticky-btn');
const cta = document.getElementById('cta');

gsap.set(btn, { opacity: 0, y: 20, display: 'none' });
let btnVisible = false;

function checkBtn() {
  // Раньше ориентировались на низ секции #subjects, но она теперь скрыта (display:none)
  // и getBoundingClientRect() у неё всегда возвращает нули — кнопка показывалась сразу.
  // Вместо этого просто смотрим, проскроллил ли пользователь больше одного экрана.
  const scrolledPastFold = window.scrollY > window.innerHeight * 0.9;
  const ctaTop = cta.getBoundingClientRect().top;
  const shouldShow = scrolledPastFold && ctaTop > window.innerHeight;

  if (shouldShow && !btnVisible) {
    btnVisible = true;
    gsap.to(btn, { display: 'flex', opacity: 1, y: 0, duration: 0.5, ease: 'power2.out' });
  } else if (!shouldShow && btnVisible) {
    btnVisible = false;
    gsap.to(btn, { opacity: 0, y: 20, duration: 0.3, ease: 'power2.in',
      onComplete: () => gsap.set(btn, { display: 'none' })
    });
  }
}

window.addEventListener('scroll', checkBtn);
window.addEventListener('load', checkBtn);
</script>

<script>
// Виджет "Как с вами связаться?" используется в нескольких формах на странице
// (главная форма + 2 модалки), поэтому работает через ближайший .cs-wrap
// (closest), а не через id — иначе несколько копий виджета конфликтовали бы.
function toggleCS(trigger) {
  const wrap = trigger.closest('.cs-wrap');
  const d = wrap.querySelector('.cs-dropdown');
  const c = wrap.querySelector('.cs-chevron');
  const open = d.style.display === 'block';
  d.style.display = open ? 'none' : 'block';
  c.style.transform = open ? '' : 'rotate(180deg)';
}
const CS_ICONS = {
  'WhatsApp': { bg: 'transparent', svg: '<img loading="lazy" decoding="async" src="/img/rep/WhatsApp_Logo.svg" alt="WhatsApp" style="width:100%;height:100%;object-fit:cover;border-radius:6px;display:block;">' },
  'Telegram': { bg: 'transparent', svg: '<img loading="lazy" decoding="async" src="/img/rep/Telegram_2019_Logo.svg" alt="Telegram" style="width:100%;height:100%;object-fit:cover;border-radius:6px;display:block;">' },
  'Max': { bg: 'transparent', svg: '<img loading="lazy" decoding="async" src="/img/rep/max-messenger-sign-logo.svg" alt="Max" style="width:100%;height:100%;object-fit:cover;border-radius:6px;display:block;">' },
  // 'Позвоните мне': { bg: '#F3F4F6', svg: '<svg width="14" height="14" viewBox="0 0 24 24" fill="#4B5563"><path d="M6.62 10.79a15.05 15.05 0 006.59 6.59l2.2-2.2a1 1 0 011.01-.24c1.12.37 2.33.57 3.58.57a1 1 0 011 1V20a1 1 0 01-1 1C10.61 21 3 13.39 3 4a1 1 0 011-1h3.5a1 1 0 011 1c0 1.25.2 2.46.57 3.58a1 1 0 01-.25 1.01l-2.2 2.2z"/></svg>' }
};
function selectCS(el, label) {
  const wrap = el.closest('.cs-wrap');
  wrap.querySelectorAll('.cs-option').forEach(o => {
    o.style.background = '';
    o.querySelector('.cs-check').style.display = 'none';
  });
  el.style.background = '#F0F4FF';
  el.querySelector('.cs-check').style.display = 'block';
  const labelEl = wrap.querySelector('.cs-label');
  labelEl.textContent = label;
  labelEl.style.color = '#111827';
  const icon_el = wrap.querySelector('.cs-icon');
  const iconData = CS_ICONS[label];
  icon_el.innerHTML = iconData.svg;
  icon_el.style.background = iconData.bg;
  wrap.querySelector('.cs-value').value = label;
  wrap.querySelector('.cs-dropdown').style.display = 'none';
  wrap.querySelector('.cs-chevron').style.transform = '';
}
document.addEventListener('click', e => {
  document.querySelectorAll('.cs-wrap').forEach(wrap => {
    if (!wrap.contains(e.target)) {
      const d = wrap.querySelector('.cs-dropdown');
      const c = wrap.querySelector('.cs-chevron');
      if (d) d.style.display = 'none';
      if (c) c.style.transform = '';
    }
  });
});


</script>

<script>

  // Разбиваем заголовок на слова и анимируем
const titleWords = ['Мои', 'уроки', '—', 'не', 'такие,', '<br>', 'как', 'вы', 'привыкли'];
const titleEl = document.getElementById('diff-title');

titleWords.forEach(word => {
  if (word === '<br>') {
    titleEl.appendChild(document.createElement('br'));
    return;
  }
  const wrap = document.createElement('span');
wrap.style.cssText = 'display:inline-block;overflow:hidden;vertical-align:bottom;margin-right:0.25em;';
  const inner = document.createElement('span');
  inner.textContent = word;
inner.style.cssText = 'display:inline-block;transform:translateY(110%);opacity:0;padding-bottom:0.15em;';
  wrap.appendChild(inner);
  titleEl.appendChild(wrap);
});

ScrollTrigger.create({
  trigger: '#diff-title',
  start: 'top 85%',
  onEnter: () => {
    gsap.to('#diff-title span span', {
      y: 0,
      opacity: 1,
      duration: 0.6,
      ease: 'power3.out',
      stagger: 0.07,
    });
  }
});

  gsap.registerPlugin(ScrollTrigger);
 
  // Анимация строк — вылетают снизу
  gsap.utils.toArray('.diff-line').forEach((line, i) => {
    const inner = line.querySelector('.diff-inner');
    gsap.to(inner, {
      opacity: 1,
      y: 0,
      duration: 0.7,
      ease: 'power3.out',
      scrollTrigger: {
        trigger: line,
        start: 'top 88%',
        toggleActions: 'play none none none',
      },
      delay: 0,
    });
  });
 
  // Подсветка маркером — срабатывает когда заголовок блока виден
  gsap.utils.toArray('.diff-block').forEach((block) => {
    const word = block.querySelector('.highlight-word');
    if (!word) return;
    ScrollTrigger.create({
      trigger: block,
      start: 'top 70%',
      onEnter: () => {
        setTimeout(() => word.classList.add('lit'), 400);
      },
    });
  });

  // Та же подсветка маркером для заголовка "Что ещё будет на курсе?"
  const extrasHeading = document.getElementById('extras-heading');
  if (extrasHeading) {
    const extrasWord = extrasHeading.querySelector('.highlight-word');
    ScrollTrigger.create({
      trigger: extrasHeading,
      start: 'top 70%',
      onEnter: () => {
        setTimeout(() => extrasWord.classList.add('lit'), 400);
      },
    });
  }
</script>

<script>
(function() {
  const tl = gsap.timeline({ repeat: -1, repeatDelay: 1.2 });
  const scoreObj = { val: 0 };
  const scoreEl = document.getElementById('probnik-score-num');

  // 1. Буквы "вписываются" в ячейки по одной
  tl.to('.probnik-letter', {
    opacity: 1,
    duration: 0.1,
    stagger: 0.08,
    ease: 'none'
  })
  // 2. Пауза, бланк исчезает
  .to('#probnik-sheet', {
    opacity: 0,
    scale: 0.85,
    duration: 0.4,
    delay: 0.4
  })
  // 3. Галочка выскакивает
  .to('#probnik-check', {
    opacity: 1,
    duration: 0.2
  }, '-=0.1')
  .fromTo('#probnik-check svg',
    { scale: 0 },
    { scale: 1, duration: 0.5, ease: 'back.out(2)' },
    '<'
  )
  // 4. Галочка исчезает, появляется счётчик
  .to('#probnik-check', {
    opacity: 0,
    duration: 0.3,
    delay: 0.6
  })
  .to('#probnik-score', {
    opacity: 1,
    duration: 0.2
  }, '-=0.1')
  // 5. Счётчик крутится от 0 до 87
  .to(scoreObj, {
    val: 87,
    duration: 1,
    ease: 'power2.out',
    onUpdate: () => {
      scoreEl.textContent = Math.round(scoreObj.val);
    }
  })
  // 6. Пауза, затем всё гаснет и ресет
  .to('#probnik-score', {
    opacity: 0,
    duration: 0.4,
    delay: 1
  })
  .set('.probnik-letter', { opacity: 0 })
  .set('#probnik-sheet', { opacity: 1, scale: 1 })
  .set(scoreObj, { val: 0 })
  .set(scoreEl, { textContent: '0' });

})();
</script>

<script>
  // Синхронизация точек-индикатора со свайп-каруселью тарифов (только мобилка)
  (function() {
    const track = document.getElementById('pricing-cards');
    const dots = document.querySelectorAll('#pricing-dots .pricing-dot');
    if (!track || !dots.length) return;

    function updateDots() {
      const cards = track.querySelectorAll('.pricing-card');
      if (!cards.length) return;
      let closest = 0;
      let minDist = Infinity;
      cards.forEach((card, i) => {
        const dist = Math.abs(card.offsetLeft - track.scrollLeft);
        if (dist < minDist) { minDist = dist; closest = i; }
      });
      dots.forEach((dot, i) => {
        const active = i === closest;
        dot.style.background = active ? '#111827' : '#D1D5DB';
        dot.style.width = active ? '20px' : '8px';
        dot.style.borderRadius = active ? '4px' : '50%';
      });
    }

    track.addEventListener('scroll', updateDots);
    window.addEventListener('load', updateDots);
  })();
</script>

</body>
</html>