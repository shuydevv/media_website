<?php

namespace App\Console\Commands;

use App\Models\OnlinePayment;
use App\Service\Payments\OnlinePayments;
use Illuminate\Console\Command;

/**
 * Страховка к webhook-у ЮKassa: платежи «в пути» старше пары минут
 * перепроверяются запросом в API. Если уведомление потерялось (сервер
 * лежал, сбой сети), доступ всё равно продлится.
 */
class SyncPendingPayments extends Command
{
    protected $signature = 'payments:sync-pending';

    protected $description = 'Перепроверить в ЮKassa неоплаченные платежи (страховка к webhook)';

    public function handle(OnlinePayments $payments): int
    {
        // Выключено всем — платежи могут быть только у проверяющего ЮKassa.
        if (! OnlinePayments::enabled() && ! OnlinePayment::where('status', OnlinePayment::STATUS_PENDING)->exists()) {
            return self::SUCCESS;
        }

        $giveUp = now()->subHours((int) config('yookassa.pending_give_up_hours', 24));

        $pending = OnlinePayment::where('status', OnlinePayment::STATUS_PENDING)
            ->whereNotNull('provider_payment_id')
            ->where('created_at', '>=', $giveUp)
            ->where('created_at', '<=', now()->subMinutes(2))
            ->where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<=', now()->subMinutes(4)))
            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($pending as $payment) {
            $payments->refresh($payment);
        }

        // Брошенные дольше суток: ЮKassa их давно отменила, а webhook об отмене
        // мог не дойти — один последний запрос, дальше не опрашиваем.
        OnlinePayment::where('status', OnlinePayment::STATUS_PENDING)
            ->where('created_at', '<', $giveUp)
            ->limit(50)
            ->get()
            ->each(function (OnlinePayment $payment) use ($payments) {
                $payment = $payments->refresh($payment);
                if ($payment->status === OnlinePayment::STATUS_PENDING) {
                    $payment->forceFill(['status' => OnlinePayment::STATUS_CANCELED, 'cancel_reason' => 'abandoned'])->save();
                }
            });

        return self::SUCCESS;
    }
}
