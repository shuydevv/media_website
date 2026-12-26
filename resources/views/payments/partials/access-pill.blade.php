{{-- Метка доступа в карточке оплаты (payments/partials/billing): $state, $tone. --}}
<span class="pb-pill pb-pill--{{ $tone }}">
    {{ match ($state) {
        'closed' => 'Доступ закрыт',
        'promise' => 'Отсрочка оплаты',
        'soon' => 'Скоро продление',
        'frozen' => 'Приостановлен',
        default => 'Доступ открыт',
    } }}
</span>
