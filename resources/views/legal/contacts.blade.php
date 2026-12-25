{{-- Контакты исполнителя (config/legal.php) — подвал /rep и документы. --}}
@if (config('legal.phone'))
    <p>Телефон: <a href="tel:{{ preg_replace('/[^+\d]/', '', config('legal.phone')) }}">{{ config('legal.phone') }}</a></p>
@endif
@if (config('legal.email'))
    <p>Почта: <a href="mailto:{{ config('legal.email') }}">{{ config('legal.email') }}</a></p>
@endif
<p>Telegram: <a href="https://t.me/{{ config('legal.telegram') }}" target="_blank" rel="noopener">{{ '@'.config('legal.telegram') }}</a></p>
