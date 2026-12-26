@php
if (!function_exists('ru_plural')) {
    function ru_plural($n, $one, $few, $many) {
        $n = abs($n);
        $mod10 = $n % 10;
        $mod100 = $n % 100;
        if ($mod10 === 1 && $mod100 !== 11) return $one;
        if (in_array($mod10, [2, 3, 4]) && !in_array($mod100, [12, 13, 14])) return $few;
        return $many;
    }
}
@endphp

@php
    $payOnline = \App\Service\Payments\OnlinePayments::enabled();
    // На самой странице оплаты плашки с кнопкой «Оплатить» лишние: срок и кнопки там в карточке.
    $onPayPage = $payOnline && request()->routeIs('student.pay.*', 'pay.link', 'parent.show');
    $overdue = collect($onPayPage ? [] : $billingOverdue ?? []);
    $promised = $onPayPage ? [] : $billingPromised ?? [];
    $dueSoon = $onPayPage ? [] : $billingDueSoon ?? [];
    // Онлайн всё оплачивается на одной странице — одна плашка на все курсы.
    // Вручную у каждого курса своя страница — плашка на каждый.
    $overdueUrls = $payOnline && $overdue->isNotEmpty()
        ? [route('student.pay.show', $overdue->count() === 1 ? ['course' => $overdue->first()->id] : [])]
        : $overdue->map(fn ($course) => route('billing.overdue', $course))->all();
@endphp

@foreach($overdueUrls as $url)
    <div class="bill-wrap">
        <div class="bill bill--closed">
            <span class="bill__icon" aria-hidden="true">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4.5" y="10.5" width="15" height="10" rx="2.5"/><path d="M8 10.5V7a4 4 0 0 1 8 0v3.5"/></svg>
            </span>
            <div class="bill__text">
                <div class="bill__title">Доступ к платформе приостановлен</div>
                <div class="bill__sub">{{ $payOnline ? 'Оплатите курс, и он откроется сразу' : 'Оплатите курс, затем введите код доступа' }}</div>
            </div>
            <a href="{{ $url }}" class="bill__btn">{{ $payOnline ? 'Оплатить' : 'Оплатить вручную' }}</a>
        </div>
    </div>
@endforeach

@foreach($promised as $row)
    @php
        $days = $row['daysLeft'];
        $whenText = $days <= 0 ? 'сегодня' : 'через ' . $days . ' ' . ru_plural($days, 'день', 'дня', 'дней');
        $bannerId = 'billing-promise-banner-' . $row['course']->id;
        $dismissKey = 'billing_promise_dismissed_' . $row['course']->id . '_' . now()->toDateString();
    @endphp
    <div id="{{ $bannerId }}" class="bill-wrap">
        <div class="bill">
            @include('partials.billing-banner-clock')
            <div class="bill__text">
                <div class="bill__title">Доступ к курсу закроется {{ $whenText }}</div>
                <div class="bill__sub">Оплатите, чтобы не потерять доступ</div>
            </div>
            @if($payOnline)
                <a href="{{ route('student.pay.show', ['course' => $row['course']->id]) }}" class="bill__btn">Оплатить</a>
            @endif
            <button type="button" class="bill__close" aria-label="Закрыть"
                    onclick="(function(el){ try { localStorage.setItem('{{ $dismissKey }}', '1'); } catch (e) {} el.remove(); })(document.getElementById('{{ $bannerId }}'))">
                <x-icon name="x-close" width="16" height="16" />
            </button>
        </div>
    </div>
    <script>
        (function () {
            try {
                if (localStorage.getItem('{{ $dismissKey }}') === '1') {
                    var el = document.getElementById('{{ $bannerId }}');
                    if (el) el.remove();
                }
            } catch (e) {}
        })();
    </script>
@endforeach

@foreach($dueSoon as $row)
    @php
        // Автосписания нет — называем дату, до которой оплачено.
        $dueText = $row['daysLeft'] <= 0
            ? 'сегодня'
            : 'до ' . str_replace(' ', "\u{00A0}", \Illuminate\Support\Carbon::parse($row['course']->pivot->next_payment_due_at)->locale('ru')->isoFormat('D MMMM'));
        // Закрытая крестиком плашка молчит до конца дня, завтра напомнит снова.
        $bannerId = 'billing-due-banner-' . $row['course']->id;
        $dismissKey = 'billing_due_dismissed_' . $row['course']->id . '_' . now()->toDateString();
    @endphp
    <div id="{{ $bannerId }}" class="bill-wrap">
        <div class="bill">
            @include('partials.billing-banner-clock')
            <div class="bill__text">
                <div class="bill__title">Оплатите обучение {{ $dueText }}</div>
            </div>
            <a href="{{ $payOnline ? route('student.pay.show', ['course' => $row['course']->id]) : route('checkout.course.show', $row['course']) }}" class="bill__btn">Оплатить</a>
            <button type="button" class="bill__close" aria-label="Закрыть"
                    onclick="(function(el){ try { localStorage.setItem('{{ $dismissKey }}', '1'); } catch (e) {} el.remove(); })(document.getElementById('{{ $bannerId }}'))">
                <x-icon name="x-close" width="16" height="16" />
            </button>
        </div>
    </div>
    <script>
        (function () {
            try {
                if (localStorage.getItem('{{ $dismissKey }}') === '1') {
                    var el = document.getElementById('{{ $bannerId }}');
                    if (el) el.remove();
                }
            } catch (e) {}
        })();
    </script>
@endforeach

@if($overdueUrls || count($promised) || count($dueSoon))
<style>
    .bill-wrap { max-width: 72rem; margin: 12px auto 0; padding: 0 16px; }
    .bill {
        position: relative; display: flex; align-items: center; gap: 12px; padding: 12px 14px; border-radius: 16px;
        background: rgb(var(--d-amber-50, 255 251 235)); box-shadow: inset 0 0 0 1px rgb(var(--d-amber-200, 253 230 138));
        color: rgb(var(--d-gray-900, 24 24 27));
    }
    .bill--closed { background: rgb(var(--d-amber-100, 254 243 199)); box-shadow: none; }
    .bill__icon {
        flex-shrink: 0; display: grid; place-items: center; width: 40px; height: 40px; border-radius: 12px;
        background: #fbbf24; color: #451a03;
    }
    .bill__text { flex: 1; min-width: 0; }
    .bill__title { font-size: 15px; line-height: 1.3; font-weight: 500; }
    .bill__sub { margin-top: 2px; font-size: 13px; line-height: 1.35; color: rgb(var(--d-gray-600, 82 82 91)); }
    .bill__btn {
        flex-shrink: 0; padding: 10px 20px; border-radius: 12px; text-align: center; font-size: 15px; font-weight: 500;
        background: #fbbf24; color: #451a03; transition: background .15s, transform .1s;
    }
    .bill__btn:hover { background: #f59e0b; }
    .bill__btn:active { transform: scale(.98); }
    .bill__close { flex-shrink: 0; padding: 8px; color: rgb(var(--d-gray-500, 113 113 122)); }
    @media (max-width: 560px) {
        .bill { flex-wrap: wrap; }
        .bill__btn { order: 1; width: 100%; }
    }
</style>
@endif
