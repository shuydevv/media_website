{{-- Ученики без закреплённой цены (StudentPricing::unpriced()). $rows, $open --}}
@php
    $people = $rows->unique(fn ($r) => $r['user']->id)->count();
    $fromPayments = $rows->where('fromPayment', true)->count();
@endphp
@if($people === 0)
    <p class="text-sm text-zinc-500">Больше активных учеников без цены нет.</p>
@else
    <details @if($open) open @endif>
        <summary class="cursor-pointer text-sm text-zinc-900">Активные ученики без цены <x-ui.badge tone="red" class="ml-1">{{ $people }}</x-ui.badge></summary>
        <p class="text-xs text-zinc-500 mt-2">Пока цена не закреплена, онлайн они платят по текущей цене курса.</p>
        @if($fromPayments > 1)
            <form method="POST" action="{{ route('admin.user.prices.from-payments') }}" class="mt-2"
                  data-confirm="Закрепить цены по последним оплатам ({{ $fromPayments }})?">
                @csrf
                <x-ui.button type="submit" size="xs">Закрепить все по последним оплатам ({{ $fromPayments }})</x-ui.button>
            </form>
        @endif
        <div class="mt-2 divide-y divide-zinc-100">
            @foreach($rows as $row)
                @include('admin.users.partials.unpriced-row', ['row' => $row, 'showName' => true])
            @endforeach
        </div>
    </details>
@endif
