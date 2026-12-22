<?php

namespace App\Http\Controllers\Payments;

use App\Http\Controllers\Controller;
use App\Service\Payments\OnlinePayments;
use App\Service\Payments\YooKassaException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * HTTP-уведомления ЮKassa (/api/yookassa/webhook, настраивается в личном
 * кабинете: «Интеграция → HTTP-уведомления», события payment.succeeded и
 * payment.canceled). Подписи у уведомлений нет: принимаем только с адресов
 * ЮKassa, а статус всё равно запрашиваем в API (OnlinePayments). Ответ не
 * 200 — ЮKassa повторяет уведомление в течение суток.
 */
class YooKassaWebhookController extends Controller
{
    public function __invoke(Request $request, OnlinePayments $payments)
    {
        if (config('yookassa.webhook_check_ip') && ! IpUtils::checkIp((string) $request->ip(), config('yookassa.webhook_ips'))) {
            Log::warning('ЮKassa webhook: чужой адрес', ['ip' => $request->ip()]);

            return response('', 403);
        }

        $body = $request->json()->all();
        if (($body['type'] ?? null) !== 'notification') {
            return response('', 200);
        }

        try {
            $payments->handleNotification($body);
        } catch (YooKassaException $e) {
            Log::warning('ЮKassa webhook: не удалось проверить платёж', ['error' => $e->getMessage()]);

            return response('', 503);
        }

        return response('', 200);
    }
}
