{{-- Документы /rep/* — отдельные лёгкие страницы без шапки кабинета и счётчиков. --}}
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title')</title>
    <link rel="icon" href="/favicon.ico?v=2" sizes="any">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #F7F9FF; color: #374151; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, sans-serif; font-size: 16px; line-height: 1.6; }
        .doc { max-width: 820px; margin: 40px auto; padding: 48px 56px; background: #fff; border-radius: 24px; border: 1px solid #EEF2FB; }
        .doc-back { display: inline-block; margin-bottom: 24px; font-size: 14px; }
        h1 { margin: 0 0 8px; font-size: 30px; line-height: 1.2; font-weight: 600; color: #111827; }
        .doc-meta { margin: 0 0 32px; font-size: 14px; color: #6B7280; }
        h2 { margin: 32px 0 12px; font-size: 20px; font-weight: 600; color: #111827; }
        p, li { margin: 0 0 10px; overflow-wrap: anywhere; }
        ul { padding-left: 22px; margin: 0 0 12px; }
        a { color: #6D28D9; }
        .doc-card { margin: 0 0 24px; padding: 18px 22px; border-radius: 16px; background: #F5F3FF; font-size: 15px; }
        .doc-card p { margin: 0 0 4px; }
        @media (max-width: 768px) {
            .doc { margin: 0; padding: 24px 16px 40px; border-radius: 0; border: 0; }
            h1 { font-size: 24px; }
            h2 { font-size: 18px; }
        }
    </style>
</head>
<body>
<main class="doc">
    <a href="{{ route('main.rep') }}" class="doc-back">← На главную</a>
    <h1>@yield('title')</h1>
    <p class="doc-meta">Редакция от {{ config('legal.revision') }}</p>
    <div class="doc-card">
        <p>@yield('role', 'Оператор'): {{ config('legal.name') }}</p>
        <p>{{ config('legal.status') }}</p>
        <p>ИНН {{ config('legal.inn') }}</p>
        @include('legal.contacts')
    </div>
    @yield('content')
</main>
</body>
</html>
