<?php

namespace App\Http\Controllers\Admin\Payments;

use App\Http\Controllers\Controller;
use App\Models\OnlinePayment;
use App\Service\Payments\OnlinePayments;
use App\Service\Payments\StudentPricing;
use Illuminate\Http\Request;

/**
 * Онлайн-оплаты через ЮKassa — /admin/payments/online. Главное здесь —
 * чеки: самозанятому ЮKassa чеки в «Мой налог» не формирует, их выбивают
 * руками и отмечают галочкой «чек выбит». По умолчанию сверху — оплаты без
 * чека.
 */
class OnlinePaymentsController extends Controller
{
    public function index(Request $request, StudentPricing $pricing)
    {
        $filter = $request->query('show', 'receipts');

        $query = OnlinePayment::with('user')->latest('id');
        match ($filter) {
            'receipts' => $query->where('status', OnlinePayment::STATUS_SUCCEEDED)->whereNull('receipt_done_at')->where('is_test', false),
            'paid' => $query->where('status', OnlinePayment::STATUS_SUCCEEDED),
            default => null,
        };

        return view('admin.payments.online', [
            'payments' => $query->paginate(50)->withQueryString(),
            'filter' => $filter,
            'wrongPeriod' => $pricing->wrongPeriod(),
            'unpriced' => $pricing->unpriced(),
            'enabled' => OnlinePayments::enabled(),
            'receiptsTodo' => OnlinePayment::where('status', OnlinePayment::STATUS_SUCCEEDED)->whereNull('receipt_done_at')->where('is_test', false)->count(),
        ]);
    }

    public function receipt(Request $request, OnlinePayment $payment)
    {
        abort_unless($payment->status === OnlinePayment::STATUS_SUCCEEDED, 422);

        $done = $request->boolean('done');
        $payment->forceFill([
            'receipt_done_at' => $done ? now() : null,
            'receipt_done_by' => $done ? auth()->id() : null,
        ])->save();

        return back()->with('success', $done ? 'Отмечено: чек выбит.' : 'Отметка о чеке снята.');
    }

    /** Ручная перепроверка зависшего платежа. */
    public function check(OnlinePayment $payment, OnlinePayments $payments)
    {
        $payment = $payments->refresh($payment);

        return back()->with('success', 'Статус в ЮKassa: '.$payment->status.'.');
    }
}
