{{--
    «Оплата и доступ» — общий блок страницы родителя (parent/show) и страницы
    оплаты ученика (payments/pay). Карточка на каждый курс или пакет: статус
    доступа крупно, полоска «сколько осталось», внизу — оплата (что продлит и
    кнопка с суммой). Курсы без оплаты (бессрочный, приостановлен) — та же
    карточка без нижней части. Ниже — история оплат.
    $courses — AccessSummary::courses() (или ParentReport::build()['courses']),
    $payments — AccessSummary::payments(), $offers — OnlinePayments::offers(),
    $action — fn(string $key): string, адрес формы оплаты,
    $closedHint — строка под «закрыт с …» (кто не может заниматься).
--}}
@php
    use App\Support\Money;
    $date = fn ($d) => $d->copy()->locale('ru')->isoFormat('D MMMM YYYY');
    $days = fn (int $n) => \App\Service\ParentReport::plural($n, ['день', 'дня', 'дней']);
    $access = $courses->mapWithKeys(fn ($c) => [$c['course']->id => $c['access']]);

    // Карточки: сначала предложения оплаты (курс или пакет), потом курсы без оплаты.
    $cards = $offers->map(fn ($o) => [
        'offer' => $o,
        'items' => $o['rows']->map(fn ($r) => ['title' => $r['course']->title, 'access' => $access[$r['course']->id] ?? null]),
    ]);
    $paid = $offers->flatMap(fn ($o) => $o['rows']->pluck('course.id'))->all();
    foreach ($courses->reject(fn ($c) => in_array($c['course']->id, $paid, true)) as $c) {
        $cards->push(['offer' => null, 'items' => collect([['title' => $c['course']->title, 'access' => $c['access']]])]);
    }

    // Тон карточки — по худшему курсу в ней.
    $rank = ['closed' => 0, 'promise' => 1, 'soon' => 2, 'frozen' => 3, 'open' => 4, 'unlimited' => 5];
    $toneOf = fn ($state) => match ($state) {
        'closed' => 'bad',
        'promise', 'soon' => 'warn',
        'frozen' => 'muted',
        default => 'ok',
    };
@endphp

@if($cards->isEmpty())
    <div class="text-sm text-zinc-500">Сейчас нет активных курсов.</div>
@endif

<div class="pb">
    @foreach($cards as $card)
        @php
            $worst = $card['items']->pluck('access')->filter()->sortBy(fn ($a) => $rank[$a['state']] ?? 9)->first()
                ?? ['state' => 'open', 'until' => null, 'daysLeft' => null, 'percentLeft' => null];
            $tone = $toneOf($worst['state']);
            $offer = $card['offer'];
            $isPackage = $card['items']->count() > 1;
        @endphp
        <div class="pb-card pb-card--{{ $tone }}">
            <div class="pb-card__head">
                <div class="pb-card__courses">
                    {{ $card['items']->pluck('title')->implode(' + ') }}
                    @if($isPackage)<span class="pb-tag">пакет</span>@endif
                </div>
                <span class="pb-pill pb-pill--{{ $tone }}">
                    {{ match ($worst['state']) {
                        'closed' => 'Доступ закрыт',
                        'promise' => 'Отсрочка оплаты',
                        'soon' => 'Скоро продление',
                        'frozen' => 'Приостановлен',
                        default => 'Доступ открыт',
                    } }}
                </span>
            </div>

            {{-- Статус крупно --}}
            @if($worst['until'])
                <div class="pb-status">
                    @if($worst['state'] === 'closed')
                        закрыт с <b>{{ $date($worst['until']) }}</b>
                    @elseif($worst['state'] === 'promise')
                        открыт в долг до <b>{{ $date($worst['until']) }}</b>
                    @else
                        доступ до <b>{{ $date($worst['until']) }}</b>
                    @endif
                </div>
                @if($worst['state'] !== 'closed' && $worst['percentLeft'] !== null)
                    <div class="pb-bar" aria-hidden="true"><span style="width: {{ max(3, $worst['percentLeft']) }}%"></span></div>
                    <div class="pb-hint">
                        @if($worst['daysLeft'] <= 0)
                            заканчивается сегодня
                        @else
                            осталось {{ $days($worst['daysLeft']) }}
                        @endif
                    </div>
                @elseif($worst['state'] === 'closed')
                    <div class="pb-hint">{{ $closedHint }}</div>
                @endif
            @elseif($worst['state'] === 'frozen')
                <div class="pb-status">{{ $offer ? 'доступ откроется сразу после оплаты' : 'обучение на паузе' }}</div>
            @else
                <div class="pb-status">доступ без ограничения срока</div>
            @endif

            {{-- В пакете у курсов разные даты — показываем каждый --}}
            @if($isPackage && $card['items']->pluck('access.until')->filter()->map(fn ($d) => $d->toDateString())->unique()->count() > 1)
                <div class="pb-sub">
                    @foreach($card['items'] as $it)
                        @if($it['access']['until'] ?? null)
                            <div>{{ $it['title'] }} — до {{ $date($it['access']['until']) }}</div>
                        @endif
                    @endforeach
                </div>
            @endif

            {{-- Оплата --}}
            @if($offer)
                @php $newDue = $offer['rows']->min('newDueAt'); @endphp
                <form method="POST" action="{{ $action($offer['key']) }}" class="pb-pay" data-pay-form>
                    @csrf
                    <div class="pb-pay__text">
                        {{ $offer['intervalDays'] === \App\Service\BillingService::HALF_MONTH ? 'Оплата за 2 недели' : 'Оплата за месяц' }} — до <b>{{ $date($newDue) }}</b>
                    </div>
                    {{-- Каждая кнопка ведёт сразу на свой способ в ЮKassa (config yookassa.methods). --}}
                    @php $methods = config('yookassa.methods'); $mainMethod = array_key_first($methods); @endphp
                    <button type="submit" name="method" value="{{ $mainMethod }}" class="pb-btn pb-btn--{{ $tone === 'bad' ? 'bad' : 'main' }}">
                        Оплатить {{ Money::format($offer['amountCents']) }} через {{ $methods[$mainMethod] }}
                    </button>
                    <div class="pb-other">
                        <span class="pb-other__label">Другой способ:</span>
                        @foreach(array_slice($methods, 1) as $type => $methodLabel)
                            <button type="submit" name="method" value="{{ $type }}" class="pb-alt">{{ $methodLabel }}</button>
                        @endforeach
                    </div>
                </form>
            @endif
        </div>
    @endforeach
</div>

@if($payments->isNotEmpty())
    <details class="pb-hist">
        <summary>
            <span class="pb-hist__title">История оплат</span>
            <span class="pb-hist__last">последняя — {{ $date($payments->first()['paidAt']) }}, {{ Money::format($payments->first()['amountCents']) }}</span>
        </summary>
        <div class="pb-hist__list">
            @foreach($payments as $p)
                <div class="pb-hist__row">
                    <div class="pb-hist__date">{{ $p['paidAt']->format('d.m.Y') }}</div>
                    <div class="pb-hist__what">{{ $p['courses']->implode(' + ') ?: '—' }}</div>
                    <div class="pb-hist__sum">{{ Money::format($p['amountCents']) }}</div>
                </div>
            @endforeach
        </div>
    </details>
@endif

<div class="pb-note">
    Если вы хотите поменять дату оплаты или взять обещанный платёж, свяжитесь с преподавателем.
</div>

@if($offers->isNotEmpty())
    <div class="pb-foot">🔒 Оплата на защищённой странице ЮKassa, доступ продлевается сразу. Оплачивая, вы принимаете <a href="{{ route('rep.offer') }}" target="_blank">условия оферты</a></div>
@endif

@include('payments.partials.legal')

<style>
    .pb { display: flex; flex-direction: column; gap: 12px; }
    .pb-card {
        position: relative; overflow: hidden;
        border-radius: 16px; padding: 16px 18px 16px 22px;
        background: rgb(var(--d-stone-100, 246 247 248));
    }
    .pb-card::before { content: ''; position: absolute; left: 0; top: 0; bottom: 0; width: 5px; }
    .pb-card--ok::before { background: rgb(var(--d-green-500, 34 197 94)); }
    .pb-card--warn::before { background: rgb(var(--d-orange-500, 249 115 22)); }
    .pb-card--bad { background: rgb(var(--d-amber-100, 254 243 199)); }
    .pb-card--bad::before { background: #fbbf24; }
    .pb-card--muted::before { background: rgb(var(--d-gray-400, 161 161 170)); }

    .pb-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 6px; }
    .pb-card__courses { font-size: 15px; font-weight: 500; color: rgb(var(--d-gray-700, 63 63 70)); }
    .pb-tag {
        display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; vertical-align: 1px;
        font-size: 12px; font-weight: 500; background: rgb(var(--d-blue-100, 219 234 254)); color: rgb(var(--d-blue-700, 29 78 216));
    }
    .pb-pill { flex-shrink: 0; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 500; white-space: nowrap; }
    .pb-pill--ok { background: rgb(var(--d-green-100, 220 252 231)); color: rgb(var(--d-green-700, 21 128 61)); }
    .pb-pill--warn { background: rgb(var(--d-orange-100, 255 237 213)); color: rgb(var(--d-orange-700, 194 65 12)); }
    .pb-pill--bad { background: #fbbf24; color: #451a03; }
    .pb-pill--muted { background: rgb(var(--d-gray-200, 228 228 231)); color: rgb(var(--d-gray-600, 82 82 91)); }

    .pb-status { font-size: 20px; line-height: 1.3; color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-status b { font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-card--bad .pb-hint { color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-bar { height: 6px; border-radius: 999px; background: rgb(var(--d-gray-200, 228 228 231)); overflow: hidden; margin-top: 10px; max-width: 420px; }
    .pb-bar span { display: block; height: 100%; border-radius: 999px; background: rgb(var(--d-green-500, 34 197 94)); }
    .pb-card--warn .pb-bar span { background: rgb(var(--d-orange-500, 249 115 22)); }
    .pb-hint { font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); margin-top: 6px; }
    .pb-sub { font-size: 13px; color: rgb(var(--d-gray-600, 82 82 91)); margin-top: 8px; display: flex; flex-direction: column; gap: 2px; }

    .pb-pay {
        display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px 16px;
        margin-top: 14px; padding-top: 14px; border-top: 1px solid rgb(var(--d-gray-200, 228 228 231));
    }
    .pb-card--bad .pb-pay { border-top-color: rgb(var(--d-amber-300, 252 211 77)); }
    .pb-pay__text { font-size: 14px; color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-pay__text b { font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-btn {
        padding: 11px 22px; border-radius: 12px; font-size: 15px; font-weight: 500; color: #ffffff;
        transition: background .15s, transform .1s;
    }
    .pb-btn:active { transform: scale(.98); }
    .pb-btn--main { background: rgb(var(--d-blue-600, 37 99 235)); }
    .pb-btn--main:hover { background: rgb(var(--d-blue-700, 29 78 216)); }
    .pb-btn--bad { background: #fbbf24; color: #451a03; }
    .pb-btn--bad:hover { background: #f59e0b; }
    .pb-btn[disabled], .pb-alt[disabled] { opacity: .6; cursor: wait; }
    .pb-other { flex-basis: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .pb-other__label { font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); }
    .pb-alt {
        min-height: 40px; padding: 8px 14px; border-radius: 10px; font-size: 14px; color: rgb(var(--d-gray-900, 24 24 27));
        background: rgb(var(--d-surface, 255 255 255)); box-shadow: inset 0 0 0 1px rgb(var(--d-gray-300, 212 212 216));
    }
    .pb-alt:hover { box-shadow: inset 0 0 0 1px rgb(var(--d-gray-500, 113 113 122)); }
    @media (max-width: 520px) { .pb-other__label { flex-basis: 100%; } .pb-alt { flex: 1; min-height: 44px; } }
    @media (max-width: 520px) { .pb-btn { width: 100%; } .pb-status { font-size: 18px; } }

    .pb-hist { margin-top: 12px; border-radius: 14px; background: rgb(var(--d-stone-100, 246 247 248)); }
    .pb-hist summary {
        display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 2px 12px;
        padding: 12px 16px; cursor: pointer; list-style: none;
    }
    .pb-hist summary::-webkit-details-marker { display: none; }
    .pb-hist__title { font-size: 14px; font-weight: 500; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-hist__title::after { content: ' ›'; display: inline-block; margin-left: 4px; color: rgb(var(--d-gray-400, 161 161 170)); transition: transform .15s; }
    .pb-hist[open] .pb-hist__title::after { transform: rotate(90deg); }
    .pb-hist__last { font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); }
    .pb-hist__list { padding: 0 16px 10px; }
    .pb-hist__row {
        display: grid; grid-template-columns: 88px 1fr auto; gap: 12px; align-items: baseline;
        padding: 8px 0; border-top: 1px solid rgb(var(--d-gray-200, 228 228 231)); font-size: 14px;
    }
    .pb-hist__date { color: rgb(var(--d-gray-500, 113 113 122)); }
    .pb-hist__what { color: rgb(var(--d-gray-700, 63 63 70)); min-width: 0; overflow-wrap: anywhere; }
    .pb-hist__sum { color: rgb(var(--d-gray-900, 24 24 27)); font-weight: 500; white-space: nowrap; }
    @media (max-width: 520px) {
        .pb-hist__row { grid-template-columns: 1fr auto; row-gap: 2px; }
        .pb-hist__what { grid-column: 1 / -1; grid-row: 2; font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); }
    }

    .pb-note { margin-top: 12px; font-size: 14px; color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-foot a { text-decoration: underline; }
    .pb-foot { margin-top: 6px; font-size: 12px; color: rgb(var(--d-gray-400, 161 161 170)); }
</style>
<script>
    document.querySelectorAll('.pb [data-pay-form]').forEach(function (form) {
        var buttons = form.querySelectorAll('button[type=submit]');
        form.addEventListener('submit', function (e) {
            var pressed = e.submitter || buttons[0];
            // После отправки: выключенная кнопка не передала бы выбранный способ.
            setTimeout(function () {
                buttons.forEach(function (b) { b.disabled = true; });
                pressed.dataset.text = pressed.textContent;
                pressed.textContent = 'Открываем…';
            }, 0);
        });
        // Вернулись со страницы ЮKassa кнопкой «назад» — можно выбрать снова.
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            buttons.forEach(function (b) {
                b.disabled = false;
                if (b.dataset.text) b.textContent = b.dataset.text;
            });
        });
    });
</script>
