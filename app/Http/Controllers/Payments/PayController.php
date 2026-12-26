<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Models\OnlinePayment;
use App\Service\Payments\AccessSummary;
use App\Service\Payments\OnlinePayments;
use Illuminate\Http\Request;

/**
 * Оплата из кабинета ученика: /student/pay — тот же блок «Оплата и доступ»,
 * что у родителя (payments/partials/billing): доступ по курсам, оплата
 * (тариф или курс) и история оплат. Кнопка ведёт на страницу оплаты ЮKassa.
 * Без billing.current: платить нужно как раз тогда, когда доступ закрыт.
 */
class PayController extends Controller
{
    public function show(Request $request, OnlinePayments $payments, AccessSummary $summary)
    {
        $user = $request->user();

        return view('payments.pay', [
            'enabled' => OnlinePayments::enabledFor($user),
            'courses' => $summary->courses($user),
            'history' => $summary->payments($user),
            'offers' => OnlinePayments::enabledFor($user) ? $payments->offers($user) : collect(),
        ]);
    }

    public function start(Request $request, string $offer, OnlinePayments $payments)
    {
        try {
            $payment = $payments->start($request->user(), $offer, OnlinePayment::PAYER_STUDENT, $request->string('method')->toString());
        } catch (\DomainException $e) {
            return redirect()->route('student.pay.show')->withErrors(['pay' => $e->getMessage()]);
        }

        return redirect()->away($payment->confirmation_url);
    }
}
