{{--
    Что оплачивается, возврат, документы и реквизиты — под блоком оплаты у
    ученика и родителя. ЮKassa проверяет это на сайте. Данные — config/legal.php.
--}}
<div class="pl">
    {{-- Только проверяющему: у учеников цены свои, общая сбила бы с толку. --}}
    @if(\App\Service\Payments\OnlinePayments::isReviewer(auth()->user()))
        <div class="pl-block pl-block--wide">
            <h3>Стоимость за месяц</h3>
            @foreach(config('legal.prices') as $count => $rubles)
                <p>{{ $count === 1 ? 'Один курс' : 'Два курса' }} — {{ number_format($rubles, 0, ',', ' ') }} ₽</p>
            @endforeach
        </div>
    @endif
    <div class="pl-block">
        <h3>Что входит в оплату</h3>
        <p>Онлайн-занятия по выбранному курсу на месяц, записи уроков, конспекты и домашние задания с проверкой.</p>
        <p>Занятия идут на этом сайте, доступ к урокам открывается сразу после оплаты.</p>
    </div>
    <div class="pl-block">
        <h3>Возврат</h3>
        <p>Отказаться можно в любой момент. Деньги за непроведённые занятия вернём в течение 10 дней.</p>
        <p><a href="{{ route('rep.offer') }}#refund" target="_blank">Условия возврата</a></p>
    </div>
    <div class="pl-block">
        <h3>Документы</h3>
        <p><a href="{{ route('rep.offer') }}" target="_blank">Публичная оферта</a></p>
        <p><a href="{{ route('rep.privacy') }}" target="_blank">Политика обработки персональных данных</a></p>
        <p><a href="{{ route('rep.consent') }}" target="_blank">Согласие на обработку персональных данных</a></p>
    </div>
    <div class="pl-block">
        <h3>Реквизиты и контакты</h3>
        <p>{{ config('legal.name') }}</p>
        <p>{{ config('legal.status') }}</p>
        <p>ИНН {{ config('legal.inn') }}</p>
        @include('legal.contacts')
    </div>
</div>

<style>
    .pl {
        display: grid; grid-template-columns: 1fr 1fr; gap: 20px 28px;
        margin-top: 20px; padding-top: 20px; border-top: 1px solid rgb(var(--d-gray-200, 228 228 231));
        font-size: 14px; line-height: 1.45; color: rgb(var(--d-gray-600, 82 82 91));
    }
    .pl-block--wide { grid-column: 1 / -1; }
    .pl h3 { margin-bottom: 6px; font-size: 14px; font-weight: 500; color: rgb(var(--d-gray-900, 24 24 27)); }
    .pl p { margin-bottom: 4px; overflow-wrap: anywhere; }
    .pl a { text-decoration: underline; }
    @media (max-width: 520px) { .pl { grid-template-columns: 1fr; } }
</style>
