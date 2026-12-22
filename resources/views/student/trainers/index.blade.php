{{-- resources/views/student/trainers/index.blade.php
     «Качалка» — локация, как в игре: залы историков и обществоведов
     (переключаются вкладками), в зале на фоне — станции-снаряды рядами.
     Открытые — тренажёры ученика (клик — в тренажёр), остальные — «скоро» /
     «нет доступа». Залы и станции — config/trainers.php, данные —
     App\Service\Trainers\TrainerGym.

     ПК (от 768px): слева вкладки залов и корм, под ними зал; справа
     колонка — карточка тренера и «План на сегодня».
     Телефон: тренер, «План на сегодня», вкладки на всю ширину, зал с двумя
     станциями в ряд.

     Части: partials/coach (тренер), partials/hall-tabs (вкладки),
     partials/hall-scene (зал), partials/quests (план на сегодня).
     До 13.12.2026 снаряды стояли на фоне по координатам x/y — места не
     хватило, теперь ряды переносятся и зал растёт вниз. Стили — здесь же,
     обычным CSS (.gym-*), чтобы не пересобирать Tailwind. --}}
@extends('layouts.main')

@section('title', 'Качалка — Школа Полтавского')
@section('back_url', route('student.dashboard'))

@php
  $badgeColor = fn (?string $situation) => match ($situation) {
      \App\Service\Trainers\Trainer::OVERDUE => '#C2410C',
      \App\Service\Trainers\Trainer::UNFINISHED => '#B45309',
      default => '#2563EB',
  };
@endphp

@section('content')
<style>
  /* Ширина и поля — как у дашборда (max-w-6xl mx-auto px-4 py-6). */
  .gym { --gym-ink: rgb(var(--d-gray-800, 29 46 58)); --gym-muted: rgb(var(--d-gray-600, 72 92 106)); color: var(--gym-ink); max-width: 72rem; margin: 0 auto; padding: 24px 16px; box-sizing: border-box; }
  .gym [hidden] { display: none !important; }

  .gym-head { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; margin-bottom: 16px; }
  @if($library)
  .gym-library { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; padding: 12px 16px; border-radius: 16px; background: rgb(var(--d-surface, 255 255 255)); box-shadow: 0 4px 18px rgba(37,99,235,.10); color: inherit; text-decoration: none; font-size: 16px; }
  .gym-library b { font-weight: 600; }
  .gym-library i { flex: 1; font-style: normal; font-size: 14px; color: var(--gym-muted); }
  .gym-library:hover { background: rgb(var(--d-indigo-50, 234 243 251)); }
  @endif
  .gym-title { margin: 0; font-size: 26px; font-weight: 600; line-height: 1.15; }
  .gym-chips { display: flex; gap: 8px; flex-wrap: wrap; }
  .gym-chip { display: inline-flex; align-items: center; gap: 8px; background: rgb(var(--d-surface, 255 255 255)); border-radius: 999px; padding: 6px 14px 6px 8px; font-size: 14px; box-shadow: 0 2px 10px rgba(37,99,235,.08); }
  .gym-chip img { width: 22px; height: 22px; }
  .gym-aside-title { margin: 0; padding-top: 14px; min-height: 40px; display: flex; align-items: center; }
  .gym-count { min-width: 24px; height: 24px; padding: 0 7px; box-sizing: border-box; border-radius: 999px; color: #fff; font-size: 12px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
  .gym-done { width: 22px; height: 22px; border-radius: 50%; background: rgb(var(--d-green-700, 21 128 61)); color: #fff; display: inline-flex; align-items: center; justify-content: center; }
  .gym-done svg { width: 13px; height: 13px; }

  /* Вкладки на всю ширину (телефон): x-ui.tabs внутри — inline-flex. */
  .gym-tabs-full > div { display: flex; width: 100%; box-sizing: border-box; }
  .gym-tabs-full [data-hall-tab] { flex: 1 1 0; justify-content: center; min-height: 44px; }

  /* Упражнения на сегодня */
  .gym-quests { background: rgb(var(--d-surface, 255 255 255)); border-radius: 20px; box-shadow: 0 4px 18px rgba(37,99,235,.10); }
  .gym-quests > summary { list-style: none; cursor: pointer; display: flex; align-items: center; justify-content: space-between; gap: 8px; padding: 14px 16px; min-height: 44px; box-sizing: border-box; font-size: 16px; font-weight: 600; }
  .gym-quests > summary::-webkit-details-marker { display: none; }
  .gym-quests > summary svg { width: 18px; height: 18px; color: rgb(var(--d-gray-400, 148 169 184)); transition: transform .15s; }
  .gym-quests[open] > summary svg { transform: rotate(180deg); }
  .gym-quest-list { padding: 0 8px 8px; display: flex; flex-direction: column; gap: 2px; }
  .gym-quest { display: flex; align-items: center; gap: 12px; padding: 9px 8px; border-radius: 12px; text-decoration: none; color: inherit; }
  .gym-quest:hover { background: rgb(var(--d-gray-100, 241 246 249)); }
  .gym-quest-dot { width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0; }
  .gym-quest-body { flex: 1; min-width: 0; display: flex; flex-direction: column; gap: 1px; }
  .gym-quest-title { font-size: 15px; font-weight: 600; }
  .gym-quest-title span { font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }
  .gym-quest-note { font-size: 13px; color: var(--gym-muted); }
  .gym-quest.is-done .gym-quest-title { color: var(--gym-muted); }
  .gym-empty { padding: 4px 16px 16px; font-size: 14px; color: var(--gym-muted); }

  /* План на сегодня (partials/quests): норма, полоска, окно смены нормы */
  .gym-plan-min { font-weight: 400; color: rgb(var(--d-gray-500, 101 123 139)); }
  .gym-plan-light { margin: 0 16px 8px; padding: 6px 10px; border-radius: 10px; background: rgb(var(--d-indigo-50, 234 243 251)); font-size: 13px; color: rgb(var(--d-blue-700, 29 78 216)); }
  .gym-plan-progress { display: flex; align-items: center; gap: 10px; padding: 0 16px 6px; font-size: 13px; color: var(--gym-muted); }
  .gym-plan-bar { flex: 1; height: 6px; border-radius: 3px; background: rgb(var(--d-slate-200, 230 238 243)); overflow: hidden; }
  .gym-plan-bar i { display: block; height: 100%; border-radius: 3px; background: rgb(var(--d-green-700, 21 128 61)); transition: width .4s; }
  .gym-quest-check { width: 18px; height: 18px; margin: 0 -4px; border-radius: 50%; background: rgb(var(--d-green-700, 21 128 61)); flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
  .gym-quest.is-done .gym-quest-note { color: rgb(var(--d-green-700, 21 128 61)); }
  .gym-plan-done { margin: 2px 16px 4px; font-size: 14px; font-weight: 600; color: rgb(var(--d-green-700, 21 128 61)); }
  .gym-plan-foot { display: flex; align-items: center; justify-content: space-between; gap: 12px; margin: 4px 8px 8px; padding: 10px 8px 10px 12px; border-radius: 14px; background: rgb(var(--d-gray-100, 244 248 251)); }
  .gym-plan-norm { display: flex; flex-direction: column; gap: 1px; line-height: 1.2; }
  .gym-plan-norm span { font-size: 12px; color: rgb(var(--d-gray-500, 101 123 139)); }
  .gym-plan-norm b { font-size: 15px; font-weight: 600; }
  .gym-plan-edit { min-height: 36px; padding: 0 14px; border: 0; border-radius: 10px; background: rgb(var(--d-surface, 255 255 255)); color: rgb(var(--d-blue-700, 29 78 216)); font: inherit; font-size: 14px; font-weight: 600; cursor: pointer; box-shadow: 0 1px 4px rgba(37,99,235,.12); }
  .gym-plan-edit:hover { background: rgb(var(--d-indigo-50, 234 243 251)); }
  .gym-norm-ask { padding: 0 16px 16px; }
  .gym-norm-q { font-size: 15px; font-weight: 600; }
  .gym-norm-sub { margin-top: 2px; font-size: 13px; color: var(--gym-muted); }
  .gym-norm-options { display: flex; gap: 8px; margin-top: 12px; }
  .gym-norm-option { flex: 1; min-height: 44px; padding: 8px 6px; border: 0; border-radius: 12px; background: rgb(var(--d-indigo-50, 234 243 251)); color: rgb(var(--d-gray-800, 29 46 58)); font: inherit; font-size: 14px; cursor: pointer; display: flex; flex-direction: column; align-items: center; justify-content: center; line-height: 1.2; }
  .gym-norm-option b { font-size: 18px; font-weight: 600; }
  .gym-norm-option { position: relative; }
  .gym-norm-option:hover { background: rgb(var(--d-blue-100, 214 232 247)); }
  .gym-norm-option.is-current { background: rgb(var(--d-blue-100, 214 232 247)); cursor: default; }
  .gym-norm-mark { position: absolute; top: 6px; right: 6px; width: 18px; height: 18px; border-radius: 50%; background: rgb(var(--d-blue-600, 37 99 235)); display: flex; align-items: center; justify-content: center; }
  .gym-norm-dialog { border: 0; padding: 0; border-radius: 20px; width: min(380px, calc(100vw - 32px)); color: rgb(var(--d-gray-800, 29 46 58)); box-shadow: 0 12px 36px rgba(15,30,41,.2); }
  .gym-norm-dialog::backdrop { background: rgba(15,30,41,.35); backdrop-filter: blur(2px); }
  .gym-norm-box { position: relative; padding: 20px 18px 18px; }
  .gym-norm-close { position: absolute; top: 8px; right: 8px; width: 36px; height: 36px; border: 0; background: none; color: rgb(var(--d-gray-400, 148 169 184)); cursor: pointer; border-radius: 10px; display: flex; align-items: center; justify-content: center; }
  .gym-norm-close:hover { background: rgb(var(--d-gray-100, 241 246 249)); color: rgb(var(--d-gray-600, 72 92 106)); }
  .gym-norm-dialog .gym-norm-q { padding-right: 32px; }

  /* Карточка тренера */
  .gym-coach-card { background: rgb(var(--d-surface, 255 255 255)); border-radius: 20px; padding: 12px 14px 12px 8px; box-shadow: 0 4px 18px rgba(37,99,235,.10); display: flex; gap: 6px; align-items: center; }
  .gym-coach-pic { width: 64px; height: 64px; flex-shrink: 0; display: flex; align-items: center; justify-content: center; }
  /* Тренер качалки — img/trainers/coach.webp (обрезан по фигуре, без полей). */
  .gym-coach-pic img { width: 64px; height: 64px; object-fit: contain; animation: gym-bob 3.2s ease-in-out infinite; }
  .gym-coach-bubble { flex: 1; min-width: 0; background: rgb(var(--d-indigo-50, 234 243 251)); border-radius: 14px; padding: 10px 12px; font-size: 14px; line-height: 1.45; }
  .gym-coach-label { font-size: 11px; font-weight: 600; color: rgb(var(--d-gray-600, 72 92 106)); letter-spacing: .06em; text-transform: uppercase; margin-bottom: 1px; }
  .gym-coach-link { color: rgb(var(--d-blue-700, 29 78 216)); font-weight: 600; text-decoration: none; }
  .gym-coach-link:hover { color: rgb(var(--d-blue-900, 30 58 138)); text-decoration: underline; }

  /* Сцена зала (partials/hall-scene): сверху — полоса стены (картинка
     целиком, по ширине сцены), под ней — пол (картинка пола, ниже — его
     цвет). Станции стоят рядами только на полу: отступ сверху = высота
     стены до плинтуса (--wall-k — доля ширины), поэтому на стену они не
     залезают при любом числе рядов. Высота — по рядам: один ряд — пола
     немного, больше рядов — пол длиннее, стена та же. isolation — слои станций не перекрывают меню сайта; подсказки
     выходят за край сцены, фон режет .gym-clip. */
  .gym-scene { position: relative; isolation: isolate; display: flex; flex-direction: column; border-radius: 28px; background: rgb(var(--d-surface-2, 29 46 58)); box-shadow: 0 12px 36px rgba(15,30,41,.16); }
  .gym-clip { position: absolute; inset: 0; overflow: hidden; border-radius: inherit; display: flex; flex-direction: column; }
  .gym-hall { position: relative; flex: 1; display: flex; flex-direction: column; border-radius: inherit; }
  .gym-wall { flex: none; aspect-ratio: var(--wall-ratio); background: var(--wall-img) 50% 0 / 100% 100% no-repeat; }
  .gym-ground { flex: 1; margin-top: -1px; background: var(--floor-img) 50% 0 / 100% auto no-repeat, var(--floor-color); }
  .gym-clip.is-empty { background: rgb(var(--d-gray-300, 203 216 225)); }
  /* Лёгкое затемнение к низу — таблички на полу читаются на любом фоне. */
  .gym-shade { position: absolute; inset: 0; background: linear-gradient(to bottom, transparent 45%, rgba(15,30,41,.10)); }
  .gym-floor { position: relative; flex: 1; display: flex; flex-wrap: wrap; justify-content: center; align-items: flex-end; align-content: flex-start; gap: 14px 2%; padding: calc(100% * var(--wall-k, .2) + 10px) 16px 4%; }
  .gym-station { position: relative; width: 31%; display: flex; justify-content: center; }
  .gym-station:hover, .gym-station:focus-within, .gym-station.tip-open { z-index: 10; }
  .gym-hit { display: flex; flex-direction: column; align-items: center; gap: 4px; width: auto; max-width: 100%; background: none; border: 0; padding: 0; font: inherit; color: inherit; text-decoration: none; cursor: pointer; }
  .gym-hit:focus-visible { outline: 3px solid #fff; outline-offset: 4px; border-radius: 18px; }
  .gym-object { position: relative; width: calc(120px * var(--z, 1)); height: calc(120px * var(--z, 1)); display: flex; align-items: flex-end; justify-content: center; transition: transform .18s ease; }
  .gym-object img { position: relative; width: 100%; height: 100%; object-fit: contain; object-position: 50% 100%; filter: drop-shadow(0 8px 12px rgba(15,30,41,.3)); }
  .is-soon .gym-object img, .is-locked .gym-object img, .is-soon .gym-ph, .is-locked .gym-ph { filter: grayscale(1) opacity(.75); }
  .gym-hit:hover .gym-object, .gym-hit:focus-visible .gym-object, .gym-station.tip-open .gym-object { transform: translateY(-6px); }
  /* Тень на полу под снарядом. */
  .gym-spot { position: absolute; left: 8%; right: 8%; bottom: -6%; height: 16%; border-radius: 50%; background: rgba(15,30,41,.32); filter: blur(5px); }
  .gym-ring { position: absolute; left: 0; right: 0; bottom: -10%; height: 24%; border-radius: 50%; border: 3px solid var(--accent); box-shadow: 0 0 18px var(--accent); animation: gym-ring 1.8s ease-out infinite; }
  /* Снаряда без картинки пока нет — крупный значок на его месте. */
  .gym-ph { position: relative; align-self: center; font-size: calc(48px * var(--z, 1)); line-height: 1; filter: drop-shadow(0 8px 10px rgba(15,30,41,.3)); }
  .gym-tag { position: relative; z-index: 2; display: inline-flex; align-items: center; gap: 8px; max-width: 100%; box-sizing: border-box; background: rgb(var(--d-surface, 255 255 255)); border-radius: 12px; padding: 3px 8px; box-shadow: 0 4px 12px rgba(15,30,41,.25); font-size: 12px; font-weight: 600; white-space: nowrap; border-bottom: 3px solid var(--accent); }
  .gym-tag-emoji { font-size: 13px; line-height: 1; margin-right: -2px; }
  .is-soon .gym-tag, .is-locked .gym-tag { border-bottom-color: rgb(var(--d-gray-400, 148 169 184)); color: rgb(var(--d-gray-600, 72 92 106)); }
  .gym-tag .gym-count { min-width: 20px; height: 20px; padding: 0 6px; font-size: 11px; animation: gym-bob 1.6s ease-in-out infinite; }
  .gym-tag .gym-done { width: 18px; height: 18px; }
  .gym-soon { position: absolute; left: 50%; bottom: 8px; transform: translateX(-50%); font-size: 10px; font-weight: 600; letter-spacing: .06em; background: rgb(var(--d-surface, 255 255 255) / .85); color: rgb(var(--d-gray-500, 101 123 139)); padding: 1px 7px; border-radius: 999px; white-space: nowrap; pointer-events: none; }

  /* Подсказка станции (ПК) — над снарядом по наведению. */
  .gym-tip { position: absolute; left: 50%; bottom: calc(100% - 8px); width: 190px; margin-left: -95px; background: rgb(var(--d-surface, 255 255 255)); border-radius: 12px; padding: 8px 10px; box-shadow: 0 8px 22px rgba(15,30,41,.28); font-size: 12px; line-height: 1.4; opacity: 0; visibility: hidden; transform: translateY(6px); transition: opacity .15s, transform .15s, visibility .15s; pointer-events: none; }
  .gym-station:hover .gym-tip, .gym-station:focus-within .gym-tip, .gym-station.tip-open .gym-tip { opacity: 1; visibility: visible; transform: none; }
  .gym-tip-title { font-weight: 600; font-size: 13px; }
  .gym-tip-cta { margin-top: 4px; font-weight: 600; color: rgb(var(--d-blue-700, 29 78 216)); }
  .gym-tip-soon { display: inline-block; margin-bottom: 4px; font-size: 10px; font-weight: 600; padding: 1px 6px; border-radius: 999px; background: rgb(var(--d-amber-100, 254 243 199)); color: rgb(var(--d-amber-800, 146 64 14)); }

  /* Закрытый зал — стеклянная плашка поверх стены. */
  .gym-locked { position: absolute; top: 16px; left: 16px; right: 16px; z-index: 5; display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 18px; background: rgb(var(--d-surface, 255 255 255) / .88); backdrop-filter: blur(2px); -webkit-backdrop-filter: blur(2px); box-shadow: 0 4px 14px rgba(15,30,41,.18); }
  .gym-locked-icon { width: 40px; height: 40px; flex-shrink: 0; border-radius: 50%; background: rgb(var(--d-gray-100, 241 246 249)); color: rgb(var(--d-gray-600, 72 92 106)); display: flex; align-items: center; justify-content: center; }
  .gym-locked-icon svg { width: 20px; height: 20px; }
  .gym-locked-title { font-size: 15px; font-weight: 600; }
  .gym-locked-note { font-size: 13px; color: var(--gym-muted); }

  /* ===== ПК: вкладки и зал слева, тренер и «План на сегодня» справа ===== */
  .gym-desk { display: none; }
  .gym-main { flex: 999 1 640px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }
  .gym-bar { display: flex; align-items: center; justify-content: space-between; gap: 12px; min-height: 40px; padding-top: 14px; }
  .gym-aside { flex: 1 1 280px; max-width: 340px; min-width: 0; display: flex; flex-direction: column; gap: 16px; }

  /* ===== Телефон ===== */
  .gym-mobile { display: flex; flex-direction: column; gap: 12px; }
  .gym-mobile .gym-coach-pic, .gym-mobile .gym-coach-pic img { width: 56px; height: 56px; }
  /* Телефон: те же стена и пол, три станции в ряд, снаряды мельче,
     подсказок нет — тап по открытой станции сразу ведёт в тренажёр. */
  .gym-mini { border-radius: 20px; }
  .gym-mini .gym-floor { padding: calc(100% * var(--wall-k, .2) + 6px) 6px 5%; gap: 8px 1%; }
  .gym-mini .gym-station { width: 32%; }
  .gym-mini .gym-object { width: calc(76px * var(--mz, 1)); height: calc(76px * var(--mz, 1)); }
  .gym-mini .gym-hit { gap: 3px; }
  .gym-mini .gym-tag { font-size: 10px; gap: 3px; padding: 1px 5px; border-radius: 8px; border-bottom-width: 2px; }
  .gym-mini .gym-tag-emoji { font-size: 10px; margin-right: 0; }
  .gym-mini .gym-tag .gym-count { min-width: 15px; height: 15px; font-size: 9px; padding: 0 4px; }
  .gym-mini .gym-tag .gym-done { width: 14px; height: 14px; }
  .gym-mini .gym-done svg { width: 10px; height: 10px; }
  .gym-mini .gym-ph { font-size: calc(30px * var(--mz, 1)); }
  .gym-mini .gym-ring { border-width: 2px; box-shadow: 0 0 10px var(--accent); }
  .gym-mini .gym-tip { display: none; }
  .gym-mini .gym-locked { top: 10px; left: 10px; right: 10px; padding: 10px 12px; }

  @keyframes gym-bob { 0%, 100% { transform: translateY(0); } 50% { transform: translateY(-4px); } }
  @keyframes gym-ring { 0% { opacity: .9; transform: scale(.9); } 100% { opacity: 0; transform: scale(1.25); } }
  @media (prefers-reduced-motion: reduce) { .gym-coach-pic img, .gym-tag .gym-count, .gym-ring { animation: none; } }

  /* В самом конце — чтобы перебить display мобильной и ПК-версий выше. */
  @media (min-width: 768px) {
    .gym { padding: 24px 24px 40px; }
    .gym-title { font-size: 32px; }
    .gym-desk { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
    .gym-mobile { display: none; }
    .gym-head { display: none; }
  }
</style>

@php
  $icons = [
      'lock' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg>',
      'check' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5 9-10"/></svg>',
  ];
@endphp

<div class="gym" data-active="{{ $active }}">

  <div class="gym-head">
    <h1 class="gym-title">Качалка</h1>
    {{-- На ПК корм — над залом справа (.gym-bar). --}}
    <div class="gym-chips gym-head-corm">
      <span class="gym-chip">
        <img src="{{ auth()->user()->fish_food_icon_url }}" alt="">
        Корм <b style="font-weight:600">{{ $cormBalance }}</b>
      </span>
    </div>
  </div>

  @if($library)
    <a class="gym-library" href="{{ route('student.library.index') }}">
      <span aria-hidden="true">📚</span><b>Библиотека</b><i>Теория по темам</i><span aria-hidden="true">→</span>
    </a>
  @endif

  {{-- ===== ПК ===== --}}
  <div class="gym-desk">
    <div class="gym-main">
      {{-- Над залом: залы — слева, корм — справа. --}}
      <div class="gym-bar">
        @include('student.trainers.partials.hall-tabs', ['labelKey' => 'short'])
        <span class="gym-chip">
          <img src="{{ auth()->user()->fish_food_icon_url }}" alt="">
          Корм <b style="font-weight:600">{{ $cormBalance }}</b>
        </span>
      </div>
      <div class="gym-scene">
        @include('student.trainers.partials.hall-scene')
      </div>
    </div>
    <aside class="gym-aside">
      {{-- Заголовок на ПК — здесь, в одном ряду с вкладками и кормом;
           шапка .gym-head на ПК скрыта. --}}
      <h1 class="gym-title gym-aside-title">Качалка</h1>
      @include('student.trainers.partials.coach')
      @include('student.trainers.partials.quests')
    </aside>
  </div>

  {{-- ===== Телефон ===== --}}
  <div class="gym-mobile">
    @include('student.trainers.partials.coach')
    @include('student.trainers.partials.quests')
    @include('student.trainers.partials.hall-tabs', ['labelKey' => 'short', 'full' => true])
    <div class="gym-scene gym-mini">
      @include('student.trainers.partials.hall-scene')
    </div>
  </div>

</div>

@include('student.trainers.partials.norm-dialog')

<script>
(function () {
  var root = document.querySelector('.gym');
  if (!root) return;

  // Переключение залов: вкладки на ПК и на телефоне синхронны, зал — в ?hall=
  // (обновление страницы и «назад» из тренажёра вернут в тот же зал).
  // Анимация — GSAP из layouts/main (грузится с defer; к первому клику уже
  // есть). Без GSAP или при «уменьшить движение» залы просто меняются.
  var current = root.getAttribute('data-active');
  var order = Array.prototype.map.call(root.querySelectorAll('.gym-desk .gym-hall'), function (el) {
    return el.getAttribute('data-hall-panel');
  });
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
  var tl = null;

  function setHall(key) {
    if (key === current) return;
    var prev = current;
    current = key;
    if (tl) { tl.progress(1).kill(); tl = null; }

    root.querySelectorAll('[data-hall-panel]').forEach(function (el) {
      el.hidden = el.getAttribute('data-hall-panel') !== key;
    });

    // Снаряды нового зала вырастают из пола один за другим, реплика тренера
    // проявляется на месте; фон зала въезжает со стороны вкладки.
    if (window.gsap && !reduced.matches) {
      var dir = order.indexOf(key) > order.indexOf(prev) ? 1 : -1;
      var halls = root.querySelectorAll('.gym-hall[data-hall-panel="' + key + '"]');
      var bgs = root.querySelectorAll('.gym-hall[data-hall-panel="' + key + '"] .gym-bg');
      var hits = root.querySelectorAll('.gym-hall[data-hall-panel="' + key + '"] .gym-hit');
      var coach = root.querySelectorAll('.gym-coach-text[data-hall-panel="' + key + '"]');
      tl = gsap.timeline({
        onComplete: function () { gsap.set([bgs, hits, coach], { clearProps: 'transform,transformOrigin,opacity' }); }
      })
        .from(bgs, { xPercent: 12 * dir, opacity: 0, duration: 0.5, ease: 'power3.out' }, 0)
        .from(hits, { scaleY: 0, scaleX: 0.6, opacity: 0, transformOrigin: '50% 100%', duration: 0.45, ease: 'back.out(2)', stagger: 0.07 }, 0.15)
        .from(coach, { y: 6, opacity: 0, duration: 0.3, ease: 'power2.out' }, 0);
    }

    closeTips();
    // Классы активной/обычной вкладки — те же, что в x-ui.tab.
    var on = ['bg-surface', 'text-zinc-900', 'shadow-sm', 'font-medium'];
    var off = ['text-zinc-500', 'hover:text-zinc-900'];
    root.querySelectorAll('[data-hall-tab]').forEach(function (el) {
      var active = el.getAttribute('data-hall-tab') === key;
      el.setAttribute('aria-selected', active ? 'true' : 'false');
      on.forEach(function (c) { el.classList.toggle(c, active); });
      off.forEach(function (c) { el.classList.toggle(c, !active); });
    });
    try {
      var url = new URL(window.location.href);
      url.searchParams.set('hall', key);
      history.replaceState(null, '', url);
    } catch (e) {}
  }
  root.querySelectorAll('[data-hall-tab]').forEach(function (el) {
    el.addEventListener('click', function () { setHall(el.getAttribute('data-hall-tab')); });
  });

  // Станция «скоро» / без доступа: подсказка по наведению, по клику —
  // закрепляется (на телефоне подсказок нет).
  function closeTips(except) {
    root.querySelectorAll('.gym-station.tip-open').forEach(function (el) {
      if (el !== except) {
        el.classList.remove('tip-open');
        var b = el.querySelector('[data-station-toggle]');
        if (b) b.setAttribute('aria-expanded', 'false');
      }
    });
  }
  root.querySelectorAll('[data-station-toggle]').forEach(function (btn) {
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var station = btn.closest('.gym-station');
      closeTips(station);
      btn.setAttribute('aria-expanded', station.classList.toggle('tip-open') ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function () { closeTips(); });
})();
</script>
@endsection
