{{--
    «Родителям и оплата» на странице ученика (Admin\User\ShowController):
    ссылка для родителя (/p/<токен>) и цена обучения ученика для онлайн-оплаты
    (StudentTariff; несколько курсов — пакет, одна оплата продлевает все).
--}}
@php
    use App\Models\OnlinePayment;
    use App\Support\Money;
    $courseTitles = $billing['enrollments']->mapWithKeys(fn ($p) => [$p->course_id => $p->course->title]);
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

    {{-- Ссылка для родителя (выключатель FEATURE_PARENT_PAGE) --}}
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

    {{-- Цена обучения (выключатель YOOKASSA_ENABLED) --}}
    @if(\App\Support\Feature::on('payments'))
    <div class="mt-5 pt-4 border-t border-zinc-100">
        <div class="{{ $label }} mb-1.5">Цена для ученика</div>
        @if(! \App\Service\Payments\OnlinePayments::enabled())
            <p class="text-xs text-apple-orange-800 mb-2">Онлайн-оплата пока выключена (YOOKASSA_ENABLED) — кнопки «Оплатить» никто не видит.</p>
        @endif

        @if($billing['enrollments']->isEmpty())
            <p class="text-sm text-zinc-500">Нет активных курсов.</p>
        @else
            @foreach($billing['tariffs'] as $tariff)
                @php $inTariff = $tariff->enrollments->pluck('course_id')->all(); @endphp
                <form method="POST" action="{{ route('admin.user.tariffs.update', [$user, $tariff]) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm">
                    @csrf
                    @method('PATCH')
                    <div class="flex items-center gap-1.5">
                        <input type="number" name="amount_rub" min="1" step="1" value="{{ (int) round($tariff->amount_cents / 100) }}" class="ui-input w-28" aria-label="Сумма, ₽"> ₽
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
                @foreach($billing['suggestions'] as $s)
                    <form method="POST" action="{{ route('admin.user.tariffs.store', $user) }}" class="flex flex-wrap items-center gap-2 py-2 text-sm">
                        @csrf
                        <input type="hidden" name="amount_rub" value="{{ $s['amountCents'] / 100 }}">
                        @foreach($s['course_ids'] as $id)
                            <input type="hidden" name="course_ids[]" value="{{ $id }}">
                        @endforeach
                        <span class="text-zinc-600">
                            По последней оплате ({{ $s['paidAt']->format('d.m.Y') }}):
                            <span class="text-zinc-900">{{ Money::format($s['amountCents']) }}</span> за
                            {{ collect($s['course_ids'])->map(fn ($id) => $courseTitles[$id] ?? '#'.$id)->implode(' + ') }}
                        </span>
                        <x-ui.button type="submit" variant="secondary" size="xs">Взять эту цену</x-ui.button>
                    </form>
                @endforeach

                <form method="POST" action="{{ route('admin.user.tariffs.store', $user) }}" class="flex flex-wrap items-center gap-x-4 gap-y-2 py-2 text-sm">
                    @csrf
                    <div class="flex items-center gap-1.5">
                        <input type="number" name="amount_rub" min="1" step="1" placeholder="Сумма" class="ui-input w-28" aria-label="Сумма, ₽"> ₽
                    </div>
                    @foreach($untariffed as $p)
                        <label class="inline-flex items-center gap-1.5 text-zinc-700">
                            <input type="checkbox" name="course_ids[]" value="{{ $p->course_id }}">
                            {{ $p->course->title }}
                        </label>
                    @endforeach
                    <x-ui.button type="submit" size="xs">Задать цену</x-ui.button>
                </form>
                <p class="text-xs text-zinc-500">
                    Без своей цены курс оплачивается по цене курса
                    ({{ $untariffed->map(fn ($p) => $p->course->title.' — '.Money::format((int) $p->course->price_cents))->implode(', ') }}).
                    Отметьте несколько курсов — получится пакет: одна оплата продлит все.
                </p>
            @endif
        @endif
    </div>
    @endif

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
                    <span class="text-xs text-zinc-500">{{ $op->payer === OnlinePayment::PAYER_PARENT ? 'родитель' : 'ученик' }}@if($op->is_test) · тест@endif</span>
                    @if($op->status === OnlinePayment::STATUS_SUCCEEDED && ! $op->is_test)
                        <span class="text-xs {{ $op->receipt_done_at ? 'text-zinc-500' : 'text-apple-red-650' }}">{{ $op->receipt_done_at ? 'чек выбит' : 'чек не выбит' }}</span>
                    @endif
                </div>
            @endforeach
        </div>
    @endif
</div>
