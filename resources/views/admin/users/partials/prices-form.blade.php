{{-- Цены нескольких учеников одной кнопкой (TariffController::storeMany()). $rows --}}
<form method="POST" action="{{ route('admin.user.prices.store') }}" class="mt-2">
    @csrf
    <div class="divide-y divide-zinc-100">
        @foreach($rows as $row)
            <div class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 text-sm">
                <div class="flex-1 min-w-[200px]">
                    <a href="{{ route('admin.user.show', $row['user']) }}" class="text-zinc-900 hover:underline">{{ \App\Service\Payments\OnlinePayments::studentName($row['user']) }}</a>
                    <div class="text-xs text-zinc-500">{{ $row['titles'] }} · {{ $row['hint'] }}</div>
                </div>
                <div class="flex items-center gap-1.5 text-zinc-600">
                    <input type="number" name="prices[{{ $row['key'] }}]" min="1" step="any" inputmode="decimal"
                           value="{{ old('prices.'.$row['key'], $row['amountCents'] ? $row['amountCents'] / 100 : '') }}"
                           class="ui-input ui-input-sm w-24" aria-label="Цена, ₽"> ₽ {{ $row['period'] }}
                </div>
            </div>
        @endforeach
    </div>
    <div class="sticky bottom-0 bg-white pt-3 pb-1">
        <x-ui.button type="submit" size="xs">Сохранить все</x-ui.button>
    </div>
</form>
