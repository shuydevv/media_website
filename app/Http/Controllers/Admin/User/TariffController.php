<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\CourseUser;
use App\Models\StudentTariff;
use App\Models\User;
use App\Service\BillingService;
use App\Service\Payments\StudentPricing;
use App\Service\Payments\Tariffs;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Цена обучения ученика (StudentTariff): сумма + курсы, которые она
 * продлевает. По ней ученик и родитель платят онлайн. Курс без тарифа
 * оплачивается по цене курса (с промокодом на скидку, если подключён).
 * Сами цены закрепляет Service\Payments\StudentPricing.
 */
class TariffController extends Controller
{
    public function store(Request $request, User $user, Tariffs $tariffs)
    {
        [$courseIds, $cents, $interval] = $this->validated($request, $user);
        $tariffs->save($user, $courseIds, $cents, null, auth()->id(), $interval);

        return back()->with('success', 'Цена для ученика сохранена.');
    }

    public function update(Request $request, User $user, StudentTariff $tariff, Tariffs $tariffs)
    {
        abort_unless($tariff->user_id === $user->id, 404);
        [$courseIds, $cents, $interval] = $this->validated($request, $user);
        $tariffs->save($user, $courseIds, $cents, $tariff, auth()->id(), $interval);

        return back()->with('success', 'Цена для ученика сохранена.');
    }

    public function destroy(User $user, StudentTariff $tariff, Tariffs $tariffs)
    {
        abort_unless($tariff->user_id === $user->id, 404);
        $tariffs->delete($tariff);

        return back()->with('success', 'Цена удалена — ученик теперь в списке «Без цены».');
    }

    /** Список «Активные ученики без цены»: все вписанные суммы одной кнопкой. */
    public function storeMany(Request $request, StudentPricing $pricing)
    {
        $data = $request->validate([
            'prices' => ['required', 'array'],
            'prices.*' => ['nullable', 'numeric', 'min:1', 'max:1000000'],
        ], [], ['prices.*' => 'Цена']);

        return back()->with('success', 'Сохранено цен: '.$pricing->saveMany($data['prices'], auth()->id()).'.');
    }

    private function validated(Request $request, User $user): array
    {
        $data = $request->validate([
            'amount_rub' => ['required', 'numeric', 'min:1', 'max:1000000'],
            // За месяц или за полмесяца: вместе с ценой меняется и период оплаты курсов.
            'interval_days' => ['nullable', Rule::in(BillingService::ALLOWED_INTERVALS)],
            'course_ids' => ['required', 'array', 'min:1', 'max:5'],
            'course_ids.*' => ['integer'],
        ], [
            'course_ids.required' => 'Отметьте хотя бы один курс.',
        ], [
            'amount_rub' => 'Сумма',
        ]);

        $courseIds = CourseUser::where('user_id', $user->id)
            ->whereIn('course_id', $data['course_ids'])
            ->pluck('course_id')
            ->map(fn ($id) => (int) $id)
            ->all();
        abort_if($courseIds === [], 422, 'Ученик не записан на эти курсы.');

        return [$courseIds, (int) round($data['amount_rub'] * 100), isset($data['interval_days']) ? (int) $data['interval_days'] : null];
    }
}
