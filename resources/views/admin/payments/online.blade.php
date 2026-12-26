@extends('admin.layouts.main')

@section('title', 'Онлайн-оплаты')

@php
    use App\Models\OnlinePayment;
    use App\Service\Payments\OnlinePayments;
    use App\Support\Money;
    $statusLabels = [
        OnlinePayment::STATUS_NEW => ['создаётся', 'gray'],
        OnlinePayment::STATUS_PENDING => ['не оплачен', 'gray'],
        OnlinePayment::STATUS_SUCCEEDED => ['оплачен', 'green'],
        OnlinePayment::STATUS_CANCELED => ['отменён', 'gray'],
        OnlinePayment::STATUS_ERROR => ['ошибка', 'red'],
    ];
    $tabs = ['receipts' => 'Нужен чек ('.$receiptsTodo.')', 'paid' => 'Оплаченные', 'all' => 'Все'];
@endphp

@section('content')
{{-- Онлайн-оплаты ЮKassa (Admin\Payments\OnlinePaymentsController). --}}
<x-ui.page-header title="Онлайн-оплаты">
    Оплаты через ЮKassa от учеников и родителей. Самозанятому ЮKassa чеки не формирует —
    чек выбивается в «Мой налог» вручную, потом отметьте его здесь.
</x-ui.page-header>

@unless($enabled)
    <x-ui.alert tone="orange" class="mb-4">Онлайн-оплата выключена (YOOKASSA_ENABLED=false): кнопки «Оплатить» никто не видит.</x-ui.alert>
@endunless

@if($unpriced->isNotEmpty() || $wrongPeriod->isNotEmpty())
    <x-ui.card class="mb-4">
        @includeWhen($unpriced->isNotEmpty(), 'admin.users.partials.unpriced', ['rows' => $unpriced, 'open' => false])
        @include('admin.users.partials.wrong-period', ['rows' => $wrongPeriod])
    </x-ui.card>
@endif

<div class="flex flex-wrap gap-2 mb-4">
    @foreach($tabs as $key => $tabLabel)
        <x-ui.button href="{{ route('admin.payments.online', ['show' => $key]) }}" size="xs" :variant="$filter === $key ? 'primary' : 'secondary'">{{ $tabLabel }}</x-ui.button>
    @endforeach
</div>

@if($payments->isEmpty())
    <x-ui.card class="text-sm text-zinc-500">{{ $filter === 'receipts' ? 'Все чеки выбиты.' : 'Оплат пока нет.' }}</x-ui.card>
@else
    <table class="ui-table">
        <thead>
            <tr>
                <th>Когда</th>
                <th>Ученик</th>
                <th>Курсы</th>
                <th class="md:text-right">Сумма</th>
                <th>Статус</th>
                <th>Чек «Мой налог»</th>
            </tr>
        </thead>
        <tbody>
            @foreach($payments as $p)
                @php [$stText, $stTone] = $statusLabels[$p->status] ?? [$p->status, 'gray']; @endphp
                <tr>
                    <td data-primary>
                        {{ ($p->paid_at ?? $p->created_at)->format('d.m.Y H:i') }}
                        <div class="text-xs font-normal text-zinc-500">платил {{ $p->paidBy() }}</div>
                    </td>
                    <td data-label="Ученик">
                        @if($p->user)
                            <a href="{{ route('admin.user.show', $p->user) }}" class="text-zinc-900 hover:underline">{{ OnlinePayments::studentName($p->user) }}</a>
                            @if($p->user->email)<div class="text-xs text-zinc-500 break-all">{{ $p->user->email }}</div>@endif
                        @else
                            —
                        @endif
                    </td>
                    <td data-label="Курсы" class="text-sm">{{ $p->courses()->pluck('title')->implode(' + ') }}</td>
                    <td data-label="Сумма" class="md:text-right md:whitespace-nowrap">{{ Money::format($p->amount_cents) }}
                        @if($p->methodLabel())<div class="text-xs text-zinc-500">{{ $p->methodLabel() }}</div>@endif
                    </td>
                    <td data-label="Статус">
                        <x-ui.badge :tone="$stTone">{{ $stText }}</x-ui.badge>
                        @if($p->is_test)<x-ui.badge>тест</x-ui.badge>@endif
                        @if($p->cancel_reason)<div class="text-xs text-zinc-500 mt-1">{{ $p->cancel_reason }}</div>@endif
                        @if($p->status === OnlinePayment::STATUS_PENDING)
                            <form method="POST" action="{{ route('admin.payments.online.check', $p) }}" class="mt-1">
                                @csrf
                                <button class="text-xs text-apple-blue-700 hover:underline">проверить в ЮKassa</button>
                            </form>
                        @endif
                    </td>
                    <td data-label="Чек">
                        @if($p->status === OnlinePayment::STATUS_SUCCEEDED && ! $p->is_test)
                            <form method="POST" action="{{ route('admin.payments.online.receipt', $p) }}">
                                @csrf
                                <input type="hidden" name="done" value="{{ $p->receipt_done_at ? 0 : 1 }}">
                                @if($p->receipt_done_at)
                                    <span class="text-sm text-zinc-600">✓ {{ $p->receipt_done_at->format('d.m') }}</span>
                                    <button class="ml-2 text-xs text-zinc-500 hover:underline">снять</button>
                                @else
                                    <x-ui.button type="submit" size="xs">Чек выбит</x-ui.button>
                                @endif
                            </form>
                        @else
                            <span class="text-zinc-400">—</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="mt-4">{{ $payments->links() }}</div>
@endif
@endsection
