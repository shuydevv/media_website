{{-- За какой период цена; при смене сумма рядом делится пополам или удваивается. $value — 30 | 14 --}}
<select name="interval_days" data-tariff-period data-was="{{ $value }}" class="ui-input {{ $class ?? '' }}" style="width: auto" aria-label="Период оплаты">
    <option value="30" @selected($value !== 14)>за месяц</option>
    <option value="14" @selected($value === 14)>за 2 недели</option>
</select>
@once
    @push('page-scripts')
    <script>
    document.addEventListener('change', function (e) {
        var select = e.target;
        if (!select.matches || !select.matches('[data-tariff-period]') || select.value === select.dataset.was) return;
        var input = select.form.querySelector('[name=amount_rub]');
        if (input && input.value) input.value = select.value === '14' ? input.value / 2 : input.value * 2;
        select.dataset.was = select.value;
    });
    </script>
    @endpush
@endonce
