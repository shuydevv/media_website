<?php

namespace App\Service\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Тонкий клиент API ЮKassa v3 (без SDK — нужны два запроса). Авторизация —
 * Basic shopId:секретный ключ. POST — с заголовком Idempotence-Key: тот же
 * ключ с теми же данными возвращает уже созданный платёж, а не второй, —
 * поэтому повтор после 500/обрыва связи идёт с прежним ключом (документация:
 * «500 — не значит неудача»).
 */
class YooKassaClient
{
    /** Повторы при 500 и обрыве связи — с тем же Idempotence-Key. */
    private const RETRIES = 2;

    public function isConfigured(): bool
    {
        return filled(config('yookassa.shop_id')) && filled(config('yookassa.secret_key'));
    }

    /** @return array<string, mixed> объект платежа */
    public function createPayment(array $body, string $idempotenceKey): array
    {
        return $this->send('post', '/payments', $body, $idempotenceKey);
    }

    /** @return array<string, mixed> объект платежа */
    public function getPayment(string $id): array
    {
        return $this->send('get', '/payments/'.rawurlencode($id));
    }

    private function send(string $method, string $path, array $body = [], ?string $idempotenceKey = null): array
    {
        if (! $this->isConfigured()) {
            throw new YooKassaException('ЮKassa не настроена: нет YOOKASSA_SHOP_ID / YOOKASSA_SECRET_KEY.');
        }

        $attempt = 0;
        while (true) {
            $attempt++;
            try {
                $request = Http::withBasicAuth((string) config('yookassa.shop_id'), (string) config('yookassa.secret_key'))
                    ->acceptJson()
                    ->timeout((int) config('yookassa.timeout', 35));
                if ($idempotenceKey !== null) {
                    $request = $request->withHeaders(['Idempotence-Key' => $idempotenceKey]);
                }

                /** @var Response $response */
                $response = $method === 'post'
                    ? $request->asJson()->post(config('yookassa.base_url').$path, $body)
                    : $request->get(config('yookassa.base_url').$path);
            } catch (ConnectionException $e) {
                if ($attempt <= self::RETRIES) {
                    usleep($attempt * 500_000);

                    continue;
                }
                throw new YooKassaException('ЮKassa не отвечает: '.$e->getMessage(), 0, $e);
            }

            if ($response->successful()) {
                return (array) $response->json();
            }

            $retryable = $response->status() >= 500 || $response->status() === 429;
            if ($retryable && $attempt <= self::RETRIES) {
                usleep($attempt * 700_000);

                continue;
            }

            throw new YooKassaException(sprintf(
                'ЮKassa ответила %d: %s %s',
                $response->status(),
                (string) $response->json('code'),
                (string) $response->json('description'),
            ), $response->status());
        }
    }
}
