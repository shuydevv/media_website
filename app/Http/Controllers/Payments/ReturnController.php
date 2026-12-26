<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Parent\ParentPageController;
use App\Models\OnlinePayment;
use App\Service\Payments\OnlinePayments;

/**
 * Сюда ЮKassa возвращает плательщика (return_url): /pay/return/<uuid>. Без
 * входа — родитель на сайте не авторизован. Страница сама спрашивает API о
 * статусе (webhook может прийти позже) и, пока платёж в пути, обновляется.
 * По uuid видно только сумму, курсы и статус.
 */
class ReturnController extends Controller
{
    public function __invoke(string $uuid, OnlinePayments $payments)
    {
        $payment = OnlinePayment::where('uuid', $uuid)->with('user')->firstOrFail();
        $payment = $payments->refresh($payment);

        $user = $payment->user;
        $back = match ($payment->payer) {
            OnlinePayment::PAYER_PARENT => $user?->parent_token ? route('parent.show', $user->parent_token) : null,
            OnlinePayment::PAYER_LINK => $user?->pay_token ? route('pay.link', $user->pay_token) : null,
            default => route('student.pay.show'),
        };

        return response()
            ->view('payments.return', [
                'payment' => $payment,
                'courses' => $payment->courses(),
                'back' => $back,
                // Ждём не дольше 10 минут, дальше — «проверим и сообщим».
                'waiting' => ! $payment->isFinal() && $payment->created_at->gt(now()->subMinutes(10)),
            ])
            ->withHeaders(ParentPageController::privateHeaders());
    }
}
