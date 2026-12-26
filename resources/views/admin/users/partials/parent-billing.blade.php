{{--
    «Родителям и оплата» на странице ученика (Admin\User\ShowController):
    ссылка для родителя (/p/<токен>) и цена обучения ученика для онлайн-оплаты
    (StudentTariff; несколько курсов — пакет, одна оплата продлевает все).
--}}
@php
    use App\Models\OnlinePayment;
    use App\Service\Payments\StudentPricing;
    use App\Support\Money;
    $statusLabels = [
        OnlinePayment::STATUS_NEW => ['создаётся', 'gray'],
        OnlinePayment::STATUS_PENDING => ['не оплачен', 'gray'],
        OnlinePayment::STATUS_SUCCEEDED => ['оплачен', 'green'],
        OnlinePayment::STATUS_CANCELED => ['отменён', 'gray'],
        OnlinePayment::STATUS_ERROR => ['ошибка', 'red'],
    ];
@endphp

<div class="{{ $card }} mb-6">
    <h2 class="sans-medium text-lg text-zinc-900 mb-3">Родителям и оплата</h2>

    @if($billing['payUrl'])
    <div class="mb-5">
        <div class="{{ $label }} mb-1.5">Ссылка на оплату</div>
        @include('admin.users.partials.pay-link', ['payUrl' => $billing['payUrl']])
    </div>
    @endif

    {{-- Ссылка для родителя (выключатель — config/features.php) --}}
    @if(\App\Support\Feature::on('parent_page'))
    <div class="{{ $label }} mb-1.5">Ссылка для родителя</div>
    @if($user->parent_token)
        @php $parentUrl = route('parent.show', $user->parent_token); @endphp
        <div class="flex flex-wrap items-center gap-2 mb-1">
            <input type="text" readonly value="{{ $parentUrl }}" class="ui-input flex-1 min-w-[240px] text-sm" id="parent-link-input"
                   onclick="this.select()" aria-label="Ссылка для родителя">
            <x-ui.button size="xs" type="button"
                         onclick="(function(b){var i=document.getElementById('parent-link-input');navigator.clipboard.writeText(i.value).then(function(){b.textContent='Скопировано';setTimeout(function(){b.textContent='Копировать'},1500)})})(this)">Копировать</x-ui.button>
            <x-ui.button size="xs" variant="ghost" href="{{ $parentUrl }}" target="_blank" rel="noopener">Открыть</x-ui.button>
        </div>
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500 mb-1">
            <span>выдана {{ $user->parent_token_at?->format('d.m.Y') }}</span>
            <span>{{ $user->parent_seen_at ? 'родитель открывал '.$user->parent_seen_at->format('d.m.Y H:i') : 'родитель ещё не открывал' }}</span>
            <form method="POST" action="{{ route('admin.user.parent-link.store', $user) }}" data-confirm="Выдать новую ссылку? Старая перестанет работать.">
                @csrf
                <button class="text-apple-blue-700 hover:underline">Новая ссылка</button>
            </form>
            <form method="POST" action="{{ route('admin.user.parent-link.destroy', $user) }}" data-confirm="Отключить ссылку? Родитель больше не сможет открыть страницу.">
                @csrf
                @method('DELETE')
                <button class="text-apple-red-650 hover:underline">Отключить</button>
            </form>
        </div>
    @else
        <form method="POST" action="{{ route('admin.user.parent-link.store', $user) }}" class="mb-1">
            @csrf
            <x-ui.button type="submit" size="xs">Выдать ссылку</x-ui.button>
        </form>
        <p class="text-xs text-zinc-500">Родитель откроет без пароля: посещения, домашки и пробники, уроки, оплата и срок доступа — и сможет оплатить.</p>
    @endif

    @endif

    {{-- Цена обучения: видна админу всегда, цены заводят до включения онлайн-оплаты --}}
    @php
        $ownUnpriced = $billing['ownUnpriced'];
        $othersUnpriced = $billing['othersUnpriced'];
    @endphp
    <div class="@if(\App\Support\Feature::on('parent_page')) mt-5 pt-4 border-t border-zinc-100 @endif">
        <div class="flex flex-wrap items-center gap-2 mb-1.5">
            <div class="{{ $label }}">Цена для ученика</div>
            @if($ownUnpriced->isNotEmpty())<x-ui.badge tone="red">нет цены</x-ui.badge>@endif
        </div>

        @if($billing['enrollments']->isEmpty())
            <p class="text-sm text-zinc-500">Нет активных курсов.</p>
        @else
            @foreach($billing['tariffs'] as $tariff)
                @php $inTariff = $tariff->enrollments->pluck('course_id')->all(); @endphp
                <form method="POST" action="{{ route('admin.user.tariffs.update', [$user, $tariff]) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm">
                    @csrf
                    @method('PATCH')
                    <div class="flex items-center gap-1.5">
                        <input type="number" name="amount_rub" min="1" step="any" value="{{ $tariff->amount_cents / 100 }}" class="ui-input w-28" aria-label="Сумма, ₽"> ₽
                        @include('admin.users.partials.tariff-period', ['value' => $tariff->interval_days])
                    </div>
                    @foreach($billing['enrollments'] as $p)
                        <label class="inline-flex items-center gap-1.5 text-zinc-700">
                            <input type="checkbox" name="course_ids[]" value="{{ $p->course_id }}" @checked(in_array($p->course_id, $inTariff))>
                            {{ $p->course->title }}
                        </label>
                    @endforeach
                    <x-ui.button type="submit" variant="secondary" size="xs">Сохранить</x-ui.button>
                    @if(count($inTariff) > 1)<x-ui.badge tone="blue">пакет</x-ui.badge>@endif
                </form>
            @endforeach

            @php $untariffed = $billing['enrollments']->whereNull('tariff_id'); @endphp
            @if($untariffed->isNotEmpty())
                @foreach($ownUnpriced as $row)
                    @include('admin.users.partials.unpriced-row', ['row' => $row])
                @endforeach

                @if($ownUnpriced->isEmpty() || $billing['enrollments']->count() > 1)
                <form method="POST" action="{{ route('admin.user.tariffs.store', $user) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm">
                    @csrf
                    <div class="flex items-center gap-1.5">
                        <input type="number" name="amount_rub" min="1" step="1" placeholder="Другая" class="ui-input w-28" aria-label="Сумма, ₽"> ₽
                        @include('admin.users.partials.tariff-period', ['value' => 30])
                    </div>
                    @foreach($untariffed as $p)
                        <label class="inline-flex items-center gap-1.5 text-zinc-700">
                            <input type="checkbox" name="course_ids[]" value="{{ $p->course_id }}">
                            {{ $p->course->title }}
                        </label>
                    @endforeach
                    <x-ui.button type="submit" size="xs">Задать цену</x-ui.button>
                </form>
                @endif
            @endif
            <p class="text-xs text-zinc-500 mt-1">Цена закреплена на весь год: если изменится цена курса, у ученика останется эта. Несколько отмеченных курсов — пакет, одна оплата продлевает все. «За 2 недели» — ровно полмесяца, например 5-го и 20-го числа; перевести может только преподаватель.</p>
        @endif
    </div>

    {{-- Все остальные без цены --}}
    <div class="mt-5 pt-4 border-t border-zinc-100">
        @include('admin.users.partials.unpriced', ['rows' => $othersUnpriced, 'open' => false])
        @include('admin.users.partials.wrong-period', ['rows' => $billing['wrongPeriod']])
    </div>

    {{-- Онлайн-оплаты --}}
    @if(\App\Support\Feature::on('payments') && $billing['onlinePayments']->isNotEmpty())
        <div class="mt-5 pt-4 border-t border-zinc-100">
            <div class="flex items-baseline justify-between gap-3 mb-1.5">
                <div class="{{ $label }}">Онлайн-оплаты</div>
                <a href="{{ route('admin.payments.online', ['show' => 'all']) }}" class="text-xs text-apple-blue-700 hover:underline">все оплаты</a>
            </div>
            @foreach($billing['onlinePayments'] as $op)
                @php [$stText, $stTone] = $statusLabels[$op->status] ?? [$op->status, 'gray']; @endphp
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 py-1.5 text-sm">
                    <span class="w-28 text-zinc-500">{{ $op->created_at->format('d.m.Y H:i') }}</span>
                    <span class="text-zinc-900">{{ Money::format($op->amount_cents) }}</span>
                    <x-ui.badge :tone="$stTone">{{ $stText }}</x-ui.badge>
                    <span class="text-xs text-zinc-500">{{ $op->paidBy() }}@if($op->is_test) · тест@endif</span>
                    @if($op->status === OnlinePayment::STATUS_SUCCEEDED && ! $op->is_test)
                        <span class="text-xs {{ $op->receipt_done_at ? 'text-zinc-500' : 'text-apple-red-650' }}">{{ $op->receipt_done_at ? 'чек выбит' : 'чек не выбит' }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
