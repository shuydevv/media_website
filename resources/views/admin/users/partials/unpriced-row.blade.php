{{-- Предложенная цена на странице самого ученика (StudentPricing::unpriced()). $row --}}
<form method="POST" action="{{ route('admin.user.tariffs.store', $row['user']) }}" class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2 text-sm">
    @csrf
    @foreach($row['courseIds'] as $id)
        <input type="hidden" name="course_ids[]" value="{{ $id }}">
    @endforeach
    <div class="flex-1 min-w-[200px]">
        <div class="text-xs text-zinc-500">{{ $row['titles'] }} · {{ $row['hint'] }}</div>
    </div>
    <div class="flex items-center gap-1.5 text-zinc-600">
        <input type="number" name="amount_rub" min="1" step="any" required value="{{ $row['amountCents'] ? $row['amountCents'] / 100 : '' }}"
               class="ui-input ui-input-sm w-24" aria-label="Цена, ₽"> ₽
        @include('admin.users.partials.tariff-period', ['value' => $row['interval'], 'class' => 'ui-input-sm'])
    </div>
    <x-ui.button type="submit" variant="secondary" size="xs">Закрепить</x-ui.button>
</form>
