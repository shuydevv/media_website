<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Parent\ParentPageController;
use App\Models\OnlinePayment;
use App\Service\Payments\AccessSummary;
use App\Service\Payments\OnlinePayments;
use App\Service\Payments\PayLink;
use Illuminate\Http\Request;

/** Оплата по личной ссылке без входа — /pay/<токен> (см. Payments\PayLink). */
class PayLinkController extends Controller
{
    public function show(string $token, OnlinePayments $payments, AccessSummary $summary)
    {
        $user = PayLink::find($token) ?? abort(404);
        $offers = $payments->offers($user);
        $payable = $offers->flatMap(fn ($o) => $o['rows']->pluck('course.id'));

        return response()
            ->view('payments.link', [
                'student' => $user,
                'token' => $token,
                'offers' => $offers,
                'courses' => $summary->courses($user)->whereIn('course.id', $payable)->values(),
            ])
            ->withHeaders(ParentPageController::privateHeaders());
    }

    public function start(Request $request, string $token, string $offer, OnlinePayments $payments)
    {
        $user = PayLink::find($token) ?? abort(404);

        try {
            $payment = $payments->start($user, $offer, OnlinePayment::PAYER_LINK, $request->string('method')->toString());
        } catch (\DomainException $e) {
            return redirect()->route('pay.link', $token)->withErrors(['pay' => $e->getMessage()]);
        }

        return redirect()->away($payment->confirmation_url);
    }
}
