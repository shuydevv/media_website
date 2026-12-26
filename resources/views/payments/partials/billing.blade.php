{{--
    «Оплата и доступ» — общий блок страницы родителя (parent/show) и страницы
    оплаты ученика (payments/pay). Карточка на каждый курс или пакет: статус
    доступа, полоска «сколько осталось», внизу — оплата (сумма, что продлит,
    кнопки способов). Карточки сами себе контейнер — в x-ui.card не вкладывать. Курсы без оплаты (бессрочный, приостановлен) — та же
    карточка без нижней части. Ниже — история оплат.
    $courses — AccessSummary::courses() (или ParentReport::build()['courses']),
    $payments — AccessSummary::payments(), $offers — OnlinePayments::offers(),
    $action — fn(string $key): string, адрес формы оплаты,
    $closedHint — строка под «закрыт с …» (кто не может заниматься),
    $withLegal — документы и реквизиты под блоком (по умолчанию да; у родителя они внизу страницы).
--}}
@php
    use App\Support\Money;
    $date = fn ($d) => $d->copy()->locale('ru')->isoFormat('D MMMM YYYY');
    $days = fn (int $n) => \App\Service\ParentReport::plural($n, ['день', 'дня', 'дней']);
    $access = $courses->mapWithKeys(fn ($c) => [$c['course']->id => $c['access']]);

    // Карточки: сначала предложения оплаты (курс или пакет), потом курсы без оплаты.
    $cards = $offers->map(fn ($o) => [
        'offer' => $o,
        'items' => $o['rows']->map(fn ($r) => ['title' => $r['course']->title, 'image' => $r['course']->main_image, 'access' => $access[$r['course']->id] ?? null]),
    ]);
    $paid = $offers->flatMap(fn ($o) => $o['rows']->pluck('course.id'))->all();
    foreach ($courses->reject(fn ($c) => in_array($c['course']->id, $paid, true)) as $c) {
        $cards->push(['offer' => null, 'items' => collect([['title' => $c['course']->title, 'image' => $c['course']->main_image, 'access' => $c['access']]])]);
    }

    // Корм за СБП показываем только в кабинете ученика. Родителю и по ссылке
    // на оплату про корм не пишем (решение автора 26.12.2026), хотя ученик его получает.
    $corm = request()->routeIs('student.pay.*') ? (int) config('fish.corm.sbp_payment') : 0;
    $foodIcon = $corm > 0 ? app(\App\Service\FishFoodService::class)->foodImageUrl(auth()->user()?->fish_food) : null;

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
            $covers = $card['items']->filter(fn ($i) => ! empty($i['image']));
        @endphp
        <div class="pb-card pb-card--{{ $tone }}">
            {{-- Метка доступа — поверх обложек; у курса без обложки — рядом с названием. --}}
            @if($covers->isNotEmpty())
                <div class="pb-covers">
                    @foreach($covers as $it)
                        <img src="{{ asset('storage/' . $it['image']) }}" alt="{{ $it['title'] }}" decoding="async">
                    @endforeach
                    @include('payments.partials.access-pill', ['state' => $worst['state'], 'tone' => $tone])
                </div>
            @endif
            <div class="pb-card__head">
                <div class="pb-card__courses">
                    {{ $card['items']->pluck('title')->implode(' + ') }}
                    @if($isPackage)<span class="pb-tag">пакет</span>@endif
                </div>
                @if($covers->isEmpty())
                    @include('payments.partials.access-pill', ['state' => $worst['state'], 'tone' => $tone])
                @endif
            </div>

            {{-- Статус доступа --}}
            @if($worst['state'] === 'closed')
                <div class="pb-alert">
                    @if($worst['until'])<b>Закрыт с {{ $date($worst['until']) }}.</b>@endif
                    {{ $closedHint }}
                </div>
            @elseif($worst['until'])
                <div class="pb-status">
                    {{ $worst['state'] === 'promise' ? 'открыт в долг до' : 'доступ до' }} <b>{{ $date($worst['until']) }}</b>
                </div>
                @if($worst['percentLeft'] !== null)
                    <div class="pb-bar" aria-hidden="true"><span style="width: {{ max(3, $worst['percentLeft']) }}%"></span></div>
                    <div class="pb-hint">{{ $worst['daysLeft'] <= 0 ? 'заканчивается сегодня' : 'осталось ' . $days($worst['daysLeft']) }}</div>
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
                    <div class="pb-sum">
                        <span class="pb-sum__value">{{ Money::format($offer['amountCents']) }}</span>
                        <span class="pb-sum__what">{{ $offer['intervalDays'] === \App\Service\BillingService::HALF_MONTH ? 'Оплата за 2 недели' : 'Оплата за месяц' }} — до <b>{{ $date($newDue) }}</b></span>
                    </div>
                    {{-- Каждая кнопка ведёт сразу на свой способ в ЮKassa (config yookassa.methods). --}}
                    @foreach(config('yookassa.methods') as $type => $method)
                        <button type="submit" name="method" value="{{ $type }}" class="pb-btn {{ $loop->first ? '' : 'pb-btn--alt' }}">
                            <span class="pb-btn__logo"><img src="{{ asset('img/pay/' . $method['logo']) }}" alt=""></span>
                            <span class="pb-btn__text">
                                <span data-label>{{ $method['button'] }}</span>
                                @if($type === 'sbp' && $corm > 0)<span class="pb-btn__note">+{{ $corm }} <img src="{{ $foodIcon }}" alt="корма"> за оплату</span>@endif
                            </span>
                        </button>
                    @endforeach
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

@if($withLegal ?? true)
    @include('payments.partials.legal')
@endif

<style>
    .pb { display: flex; flex-direction: column; gap: 12px; }
    .pb-card, .pb-hist {
        border-radius: 18px; background: rgb(var(--d-surface, 255 255 255));
        border: 1px solid rgb(var(--d-gray-200, 228 228 231));
    }
    .pb-card { padding: 20px 22px; }
    .pb-covers { position: relative; display: flex; gap: 8px; margin-bottom: 16px; }
    .pb-covers img {
        flex: 1 1 0; min-width: 0; aspect-ratio: 16 / 9; object-fit: cover; border-radius: 12px;
        background: rgb(var(--d-stone-100, 246 247 248));
    }
    .pb-covers img:only-of-type { aspect-ratio: 2 / 1; }
    .pb-covers .pb-pill { position: absolute; top: 10px; right: 10px; padding: 5px 12px; font-size: 13px; box-shadow: 0 1px 6px rgb(0 0 0 / .25); }

    .pb-card__head { display: flex; align-items: flex-start; justify-content: space-between; gap: 10px; margin-bottom: 10px; }
    .pb-card__courses { font-size: 17px; line-height: 1.35; font-weight: 500; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-tag {
        display: inline-block; margin-left: 6px; padding: 1px 8px; border-radius: 999px; vertical-align: 1px;
        font-size: 12px; font-weight: 500; background: rgb(var(--d-blue-100, 219 234 254)); color: rgb(var(--d-blue-700, 29 78 216));
    }
    .pb-pill { flex-shrink: 0; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 500; white-space: nowrap; }
    .pb-pill--ok { background: rgb(var(--d-green-100, 220 252 231)); color: rgb(var(--d-green-700, 21 128 61)); }
    .pb-pill--warn { background: rgb(var(--d-orange-100, 255 237 213)); color: rgb(var(--d-orange-700, 194 65 12)); }
    .pb-pill--bad { background: #fbbf24; color: #451a03; }
    .pb-pill--muted { background: rgb(var(--d-gray-200, 228 228 231)); color: rgb(var(--d-gray-600, 82 82 91)); }

    .pb-status { font-size: 15px; line-height: 1.4; color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-status b { font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-alert {
        padding: 10px 14px; border-radius: 12px; font-size: 14px; line-height: 1.45;
        background: rgb(var(--d-amber-100, 254 243 199)); color: rgb(var(--d-gray-700, 63 63 70));
    }
    .pb-alert b { font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-bar { height: 6px; border-radius: 999px; background: rgb(var(--d-gray-200, 228 228 231)); overflow: hidden; margin-top: 10px; }
    .pb-bar span { display: block; height: 100%; border-radius: 999px; background: rgb(var(--d-green-500, 34 197 94)); }
    .pb-card--warn .pb-bar span { background: rgb(var(--d-orange-500, 249 115 22)); }
    .pb-hint { font-size: 13px; color: rgb(var(--d-gray-500, 113 113 122)); margin-top: 6px; }
    .pb-sub { font-size: 13px; color: rgb(var(--d-gray-600, 82 82 91)); margin-top: 8px; display: flex; flex-direction: column; gap: 2px; }

    .pb-pay { margin-top: 18px; padding-top: 18px; border-top: 1px solid rgb(var(--d-gray-200, 228 228 231)); }
    .pb-sum { display: flex; flex-wrap: wrap; align-items: baseline; gap: 2px 12px; margin-bottom: 20px; }
    .pb-sum__value { font-size: 28px; line-height: 1.2; font-weight: 600; color: rgb(var(--d-gray-900, 24 24 27)); white-space: nowrap; }
    .pb-sum__what { font-size: 14px; color: rgb(var(--d-gray-600, 82 82 91)); }
    .pb-sum__what b { font-weight: 500; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pb-btn {
        display: flex; align-items: center; justify-content: center; gap: 12px; width: 100%; min-height: 58px;
        padding: 8px 16px; border-radius: 14px; font-size: 16px; line-height: 1.25; font-weight: 500; color: #ffffff;
        background: rgb(var(--d-blue-600, 37 99 235)); transition: background .15s, transform .1s;
    }
    .pb-btn:hover { background: rgb(var(--d-blue-700, 29 78 216)); }
    .pb-btn:active { transform: scale(.98); }
    .pb-btn[disabled] { opacity: .6; cursor: wait; }
    .pb-btn--alt { margin-top: 12px; color: rgb(var(--d-gray-900, 24 24 27)); background: rgb(var(--d-stone-100, 246 247 248)); }
    .pb-btn--alt:hover { background: rgb(var(--d-gray-200, 228 228 231)); }
    .pb-btn__text { display: flex; flex-direction: column; gap: 3px; text-align: left; }
    .pb-btn__note { display: flex; align-items: center; gap: 4px; font-size: 13px; font-weight: 400; color: rgb(255 255 255 / .8); }
    .pb-btn__note img { width: 17px; height: 17px; object-fit: contain; }
    /* Знак СБП цветной — на синей кнопке ему нужна белая подложка. */
    .pb-btn__logo { flex-shrink: 0; display: flex; align-items: center; justify-content: center; width: 38px; height: 38px; border-radius: 10px; background: #ffffff; }
    .pb-btn__logo img { height: 26px; width: auto; }
    .pb-btn--alt .pb-btn__logo img { height: 20px; }
    @media (min-width: 521px) { .pb-btn { min-height: 66px; font-size: 17px; } .pb-btn__note { font-size: 14px; } }
    @media (max-width: 520px) { .pb-card { padding: 16px; } }

    .pb-hist { margin-top: 12px; }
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
                // Меняем только подпись: логотип в кнопке остаётся.
                var label = pressed.querySelector('[data-label]');
                label.dataset.text = label.textContent;
                label.textContent = 'Открываем…';
            }, 0);
        });
        // Вернулись со страницы ЮKassa кнопкой «назад» — можно выбрать снова.
        window.addEventListener('pageshow', function (e) {
            if (!e.persisted) return;
            buttons.forEach(function (b) {
                b.disabled = false;
                var label = b.querySelector('[data-label]');
                if (label.dataset.text) label.textContent = label.dataset.text;
            });
        });
    });
</script>
