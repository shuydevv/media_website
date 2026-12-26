{{--
    Общие поля формы пользователя — create.blade.php и edit.blade.php.
    $user       — редактируемый пользователь или null при создании
    $enrolledUntil — [course_id => 'Y-m-d'] уже выданных доступов (только edit)
    $priceForm  — цена за месяц (Admin\User\EditController::priceForm()) или null,
                  если её правят только на странице ученика
--}}
@php
    $user = $user ?? null;
    $enrolledUntil = $enrolledUntil ?? [];
@endphp

<x-ui.card class="space-y-4">
    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
        <x-ui.input name="first_name" label="Имя" value="{{ old('first_name', $user?->first_name) }}" required autocomplete="off" />
        <x-ui.input name="last_name" label="Фамилия" value="{{ old('last_name', $user?->last_name) }}" autocomplete="off" />
    </div>

    <x-ui.input name="email" label="Email" value="{{ old('email', $user?->email) }}" required autocomplete="off" inputmode="email" />

    <x-ui.input name="name" label="Имя пользователя в телеграм" value="{{ old('name', $user?->name) }}" placeholder="@username" autocomplete="off"
                :hint="$user ? null : 'Необязательно — если не знаете, ученик укажет сам при первом входе.'" />

    <x-ui.input name="phone" type="tel" label="Телефон" value="{{ old('phone', $user?->phone) }}" placeholder="+7 999 123-45-67" autocomplete="off" />

    <x-ui.select name="role" label="Роль">
        @foreach ($roles as $id => $role)
            <option value="{{ $id }}" @selected(old('role', $user?->role) == $id)>{{ $role }}</option>
        @endforeach
    </x-ui.select>
</x-ui.card>

<x-ui.card>
    <h2 class="sans-medium text-lg text-zinc-900">Доступ к курсам</h2>
    <p class="text-sm text-zinc-500 mt-1 mb-4">
        {{ $user ? 'Уже выданные курсы отмечены — можно поменять дату или добавить новые.' : 'Необязательно. Можно выбрать несколько — у каждого своя дата. Если ученик ещё не платил, ставьте сегодняшнюю: оплата прибавит период к этой дате.' }}
    </p>

    <div class="space-y-2">
        @foreach ($courses as $course)
            @php
                $currentUntil = $enrolledUntil[$course->id] ?? null;
                $isChecked = collect(old('course_ids', $currentUntil !== null ? [$course->id] : []))->contains($course->id);
            @endphp
            <div class="course-row flex flex-wrap items-center gap-x-3 gap-y-2 border border-zinc-200 rounded-xl px-3 py-2.5">
                <div class="flex-1 min-w-[200px]">
                    <x-ui.checkbox name="course_ids[]" :value="$course->id" :checked="$isChecked" class="course-toggle" data-price="{{ (int) $course->price_cents }}">{{ $course->title }}</x-ui.checkbox>
                </div>
                <input type="date" name="access_until[{{ $course->id }}]"
                       value="{{ old('access_until.'.$course->id, $currentUntil) }}"
                       class="course-access-date ui-input ui-input-sm w-full sm:w-44" aria-label="Доступ до"
                       @disabled(! $isChecked)>
                @error('access_until.'.$course->id) <p class="ui-error w-full mt-0">{{ $message }}</p> @enderror
            </div>
        @endforeach
    </div>

    @if($priceForm)
        <div class="mt-4 pt-4 border-t border-zinc-100" id="price-block" data-form='@json($priceForm)'>
            <x-ui.input name="price_rub" type="number" min="1" step="any" label="Цена за месяц, ₽" note="за все отмеченные курсы" inputmode="decimal" class="sm:max-w-[200px]"
                        value="{{ old('price_rub', $priceForm['amountCents'] ? $priceForm['amountCents'] / 100 : null) }}" />
            <p class="ui-hint" id="price-hint"></p>
        </div>
    @elseif($user?->isStudent())
        <p class="text-xs text-zinc-500 mt-4">Цена этого ученика меняется <a href="{{ route('admin.user.show', $user) }}" class="text-apple-blue-700 hover:underline">на его странице</a>.</p>
    @endif
</x-ui.card>

@push('page-scripts')
<script>
// Дата доступа активна только для отмеченных курсов — иначе disabled-поле
// не попадёт в отправку формы вовсе, даже если в нём есть значение.
document.querySelectorAll('.course-toggle').forEach(function (checkbox) {
    var dateInput = checkbox.closest('.course-row').querySelector('.course-access-date');
    var sync = function () { dateInput.disabled = !checkbox.checked; };
    checkbox.addEventListener('change', sync);
    sync(); // сразу применить при отрисовке (в т.ч. после ошибки валидации с old())
});

// Цена за месяц подставляется по отмеченным курсам: один — цена курса, два —
// пакет (то же считает StudentPricing::standardPrice()). Вписанную руками
// и старую цену ученика не трогаем.
(function () {
    var block = document.getElementById('price-block');
    if (!block) return;
    var form = JSON.parse(block.dataset.form);
    var input = block.querySelector('input');
    var hint = document.getElementById('price-hint');
    var typed = @json(old('price_rub') !== null);
    var initial = form.courseIds.map(String).sort().join();

    var checked = function () { return Array.from(document.querySelectorAll('.course-toggle')).filter(function (c) { return c.checked; }); };
    var standard = function (boxes) {
        var prices = boxes.map(function (c) { return +c.dataset.price; }).filter(function (p) { return p > 0; });
        if (prices.length === 1) return prices[0];
        if (prices.length === 2) return Math.min(prices[0] + prices[1], form.package || Infinity);
        return null;
    };
    var sync = function () {
        var boxes = checked();
        var same = boxes.map(function (c) { return c.value; }).sort().join() === initial;
        var cents = same ? form.amountCents : (form.guess ? standard(boxes) : null);
        if (!typed) input.value = cents ? cents / 100 : '';
        block.hidden = boxes.length === 0;
        hint.textContent = input.value
            ? 'Закрепится за учеником на весь год. Меняется только вручную.'
            : (form.amountCents && !same
                ? 'Сейчас своя цена ' + form.amountCents / 100 + ' ₽ — впишите новую за отмеченные курсы.'
                : 'Цены нет — впишите, иначе ученик попадёт в список «Без цены».');
    };
    input.addEventListener('input', function () { typed = input.value !== ''; sync(); });
    document.querySelectorAll('.course-toggle').forEach(function (c) { c.addEventListener('change', sync); });
    sync();
})();
</script>
@endpush
