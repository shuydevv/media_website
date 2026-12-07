/**
 * Тёмная тема (кабинеты ученика, куратора, админка) — на CSS-переменных,
 * а не на dark:-вариантах у каждого класса: один и тот же bg-blue-50 светлый
 * днём и тёмно-синий ночью, новые экраны получают тёмную тему бесплатно.
 *
 * Как устроено:
 *  - каждая цветовая шкала ниже — 'rgb(var(--c-blue-50, <светлое>) / α)':
 *    без переменной это ровно прежний цвет (маркетинговый сайт не меняется);
 *  - плагин themeDarkVars в конце файла выпускает тёмные значения переменных
 *    под html.theme-dark .student-portal / .admin-portal / .mentor-portal —
 *    они считаются из тех же светлых шкал (darkRamp), руками не пишутся;
 *  - класс theme-dark на <html> ставит partials/theme-head до отрисовки;
 *  - белый (bg-white) не переопределяется — text-white на кнопках обязан
 *    остаться белым; для фона карточек есть токен surface (bg-surface).
 * Серые (gray/zinc) — своя тёмно-синяя шкала в app.css, не вычисляемая.
 */
const twColors = require('tailwindcss/colors');
const plugin = require('tailwindcss/plugin');

// Фон карточек в тёмной теме — тинты смешиваются с ним, а не с чёрным:
// «светлая плашка» на тёмной карточке должна быть чуть цветнее карточки.
const DARK_SURFACE = '#13243A';

const hexToRgb = (hex) => {
  const h = hex.replace('#', '');
  const n = parseInt(h.length === 3 ? h.split('').map((c) => c + c).join('') : h, 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
};
const mix = (a, b, t) => hexToRgb(a).map((v, i) => Math.round(v * t + hexToRgb(b)[i] * (1 - t)));
const rgbStr = (rgb) => rgb.join(' ');

// Тёмная версия шкалы. Светлые ступени (заливки) становятся тёмными
// подкрашенными, тёмные ступени (текст) — светлыми, середина (кнопки) почти
// не меняется. 600 → 500: синий текст ссылок на тёмном фоне иначе тусклый,
// а белый текст на 500 всё ещё читается.
const TINT = { 50: 0.16, 100: 0.22, 200: 0.32, 300: 0.48 };
const MIRROR = { 600: 500, 650: 450, 700: 400, 800: 300, 900: 200, 950: 100 };
function darkRamp(ramp) {
  const out = {};
  const base = ramp[500];
  for (const [k, hex] of Object.entries(ramp)) {
    if (typeof hex !== 'string' || !hex.startsWith('#')) continue;
    if (TINT[k] !== undefined) out[k] = rgbStr(mix(base, DARK_SURFACE, TINT[k]));
    else if (MIRROR[k] !== undefined && ramp[MIRROR[k]]) out[k] = rgbStr(hexToRgb(ramp[MIRROR[k]]));
    else out[k] = rgbStr(hexToRgb(hex));
  }
  return out;
}

const varRamp = (name, ramp) => Object.fromEntries(Object.entries(ramp).map(([k, v]) => [
  k,
  typeof v === 'string' && v.startsWith('#')
    ? `rgb(var(--c-${name}-${k}, ${rgbStr(hexToRgb(v))}) / <alpha-value>)`
    : v,
]));

// Шкалы, которые реально встречаются в кабинетах (подсчёт 07.12.2026).
// Новая шкала в кабинете — добавить сюда, иначе ночью она останется дневной.
const THEMED_TW = ['red', 'orange', 'amber', 'yellow', 'lime', 'green', 'emerald', 'teal', 'cyan',
  'sky', 'blue', 'indigo', 'violet', 'purple', 'fuchsia', 'pink', 'rose', 'slate', 'stone'];

const darkVars = {};
function themeColors(custom) {
  const out = {};
  for (const name of THEMED_TW) {
    const ramp = Object.fromEntries(Object.entries(twColors[name]).filter(([, v]) => v.startsWith('#')));
    out[name] = varRamp(name, ramp);
    for (const [k, v] of Object.entries(darkRamp(ramp))) darkVars[`--c-${name}-${k}`] = v;
  }
  for (const [name, ramp] of Object.entries(custom)) {
    out[name] = varRamp(name, ramp);
    if (name.startsWith('apple-')) {
      for (const [k, v] of Object.entries(darkRamp(ramp))) darkVars[`--c-${name}-${k}`] = v;
    }
  }
  // Поверхности: днём белые, ночью — тёмно-синие (значения — app.css).
  out.surface = {
    DEFAULT: 'rgb(var(--c-surface, 255 255 255) / <alpha-value>)',
    2: 'rgb(var(--c-surface-2, 248 250 252) / <alpha-value>)',
  };
  return out;
}

const DARK_SCOPES = 'html.theme-dark .student-portal, html.theme-dark .admin-portal, html.theme-dark .mentor-portal';

/** @type {import('tailwindcss').Config} */
module.exports = {
  content: [
    "./resources/**/*.blade.php",
    "./resources/**/*.js",
    "./resources/**/*.vue",
  ],
  theme: {
    extend: {
      fontFamily: {
        oktyabrina: ['Oktyabrina', 'cursive'],
      },
      // Кастомная палитра на основе системных цветов Apple (iOS/macOS HIG,
      // light mode) — ЧИСТО ДОБАВЛЕНИЕ новых имён (apple-*), ни один
      // существующий класс (bg-blue-600 и т.п.) не переопределён и не
      // затронут. 500 — сам исходный hex Apple без пересчёта; 50-400 и
      // 800-900 — тинты/шейды, посчитанные в HSL с сохранением hue/
      // saturation (см. /admin/design-system — раздел "Цветовая палитра").
      // Роль каждого цвета в интерфейсе — тоже там, не в самом токене:
      // палитра описывает ЦВЕТ, а не то, где он используется.
      colors: themeColors({
        // gray/zinc — через CSS-переменные: без переменной это ровно
        // стандартные значения Tailwind (fallback в var), а в кабинете
        // ученика (.student-portal в app.css) переменные переопределены на
        // серо-голубую палитру в тон фона. Так один класс text-zinc-500
        // нейтрально-серый в админке и серо-голубой в кабинете.
        gray: {
          50: 'rgb(var(--c-gray-50, 249 250 251) / <alpha-value>)',
          100: 'rgb(var(--c-gray-100, 243 244 246) / <alpha-value>)',
          200: 'rgb(var(--c-gray-200, 229 231 235) / <alpha-value>)',
          300: 'rgb(var(--c-gray-300, 209 213 219) / <alpha-value>)',
          400: 'rgb(var(--c-gray-400, 156 163 175) / <alpha-value>)',
          500: 'rgb(var(--c-gray-500, 107 114 128) / <alpha-value>)',
          600: 'rgb(var(--c-gray-600, 75 85 99) / <alpha-value>)',
          700: 'rgb(var(--c-gray-700, 55 65 81) / <alpha-value>)',
          800: 'rgb(var(--c-gray-800, 31 41 55) / <alpha-value>)',
          900: 'rgb(var(--c-gray-900, 17 24 39) / <alpha-value>)',
          950: 'rgb(var(--c-gray-950, 3 7 18) / <alpha-value>)',
        },
        zinc: {
          50: 'rgb(var(--c-zinc-50, 250 250 250) / <alpha-value>)',
          100: 'rgb(var(--c-zinc-100, 244 244 245) / <alpha-value>)',
          200: 'rgb(var(--c-zinc-200, 228 228 231) / <alpha-value>)',
          300: 'rgb(var(--c-zinc-300, 212 212 216) / <alpha-value>)',
          400: 'rgb(var(--c-zinc-400, 161 161 170) / <alpha-value>)',
          500: 'rgb(var(--c-zinc-500, 113 113 122) / <alpha-value>)',
          600: 'rgb(var(--c-zinc-600, 82 82 91) / <alpha-value>)',
          700: 'rgb(var(--c-zinc-700, 63 63 70) / <alpha-value>)',
          800: 'rgb(var(--c-zinc-800, 39 39 42) / <alpha-value>)',
          900: 'rgb(var(--c-zinc-900, 24 24 27) / <alpha-value>)',
          950: 'rgb(var(--c-zinc-950, 9 9 11) / <alpha-value>)',
        },
        'apple-blue': {
          50: '#F0F7FF', 100: '#DBECFF', 200: '#B3D7FF', 300: '#7ABAFF', 400: '#429DFF',
          500: '#007AFF', 600: '#006BE0', 700: '#0058B8', 800: '#003D80', 900: '#00254D',
        },
        'apple-green': {
          50: '#F3FCF5', 100: '#E3F8E8', 200: '#C2EFCE', 300: '#96E4A9', 400: '#69D885',
          500: '#34C759', 600: '#2AB24D', 700: '#21933D', 800: '#1A652D', 900: '#103D1B',
        },
        'apple-red': {
          50: '#FFF1F0', 100: '#FFDDDB', 200: '#FFB7B3', 300: '#FF817A', 400: '#FF4C42',
          500: '#FF3B30', 600: '#FF1E11', 700: '#E80C00', 800: '#800700', 900: '#4D0400',
          // 450/650 — не часть основного тинт/шейд-рампа (там saturation
          // константна = 100%, отсюда "неоновость"): это отдельно
          // приглушённые (saturation снижена в HSL) варианты специально для
          // статуса "просрочено" — обводка и текст, которым нужен спокойный
          // красный, а не самый яркий доступный. Остальным ролям 450/650 не
          // нужны, добавлены только эти два.
          450: '#D74A42', 650: '#A02922',
        },
        'apple-orange': {
          50: '#FFF9F0', 100: '#FFF0DB', 200: '#FFDFB3', 300: '#FFC87A', 400: '#FFB142',
          500: '#FF9500', 600: '#E08300', 700: '#B86B00', 800: '#804B00', 900: '#4D2D00',
        },
        'apple-purple': {
          50: '#F9F2FD', 100: '#F1E1F9', 200: '#E1BFF3', 300: '#CC90EA', 400: '#B661E1',
          500: '#AF52DE', 600: '#A435DD', 700: '#901FC9', 800: '#4E146B', 900: '#2F0C40',
        },
        'apple-indigo': {
          50: '#F3F3FC', 100: '#E3E2F8', 200: '#C2C1F0', 300: '#9694E5', 400: '#6967DA',
          500: '#5856D6', 600: '#3C3AD4', 700: '#2927BE', 800: '#1A1967', 900: '#100F3E',
        },
      }),
    },
  },
  plugins: [
    // --d-* — те же тёмные значения, но объявлены ТОЛЬКО в тёмной теме:
    // ими пишутся цвета в <style> экранов (tools/theme/tokenize_colors.py),
    // rgb(var(--d-gray-200, 220 234 243)) — днём ровно исходный цвет, ночью токен.
    plugin(({ addBase }) => addBase({ [DARK_SCOPES]: {
      ...darkVars,
      ...Object.fromEntries(
        [...Object.keys(darkVars), ...[50, 100, 200, 300, 400, 500, 600, 700, 800, 900, 950].map((k) => `--c-gray-${k}`), '--c-surface', '--c-surface-2']
          .map((v) => [v.replace('--c-', '--d-'), `var(${v})`])
      ),
    } })),
  ],
}

