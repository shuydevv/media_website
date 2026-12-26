<?php

namespace App\Http\Controllers\Parent;

use App\Http\Controllers\Controller;
use App\Models\OnlinePayment;
use App\Models\User;
use App\Service\ParentReport;
use App\Service\Payments\OnlinePayments;
use Illuminate\Http\Request;

/**
 * Страница родителя — /p/<токен>, без входа и пароля. Ссылку выдаёт админ на
 * странице ученика (Admin\User\ParentLinkController); новая ссылка отключает
 * старую. Кто знает ссылку — видит успехи ученика и может оплатить обучение,
 * больше ничего: ни входа в кабинет, ни личных данных кроме имени.
 */
class ParentPageController extends Controller
{
    public function show(string $token, ParentReport $report, OnlinePayments $payments)
    {
        $user = $this->student($token);

        // Видел ли родитель страницу — для админа; раз в час, без записи на каждый заход.
        if (! $user->parent_seen_at || $user->parent_seen_at->lt(now()->subHour())) {
            $user->forceFill(['parent_seen_at' => now()])->saveQuietly();
        }

        return response()
            ->view('parent.show', [
                'student' => $user,
                'token' => $token,
                'data' => $report->build($user),
                'offers' => OnlinePayments::enabled() ? $payments->offers($user) : collect(),
            ])
            ->withHeaders(self::privateHeaders());
    }

    public function pay(Request $request, string $token, string $offer, OnlinePayments $payments)
    {
        $user = $this->student($token);

        try {
            $payment = $payments->start($user, $offer, OnlinePayment::PAYER_PARENT, $request->string('method')->toString());
        } catch (\DomainException $e) {
            return redirect()->route('parent.show', $token)->withErrors(['pay' => $e->getMessage()]);
        }

        return redirect()->away($payment->confirmation_url);
    }

    private function student(string $token): User
    {
        // Токен — 48 символов [A-Za-z0-9] (ParentLinkController); всё прочее
        // даже не ищем в базе.
        abort_unless(preg_match('/^[A-Za-z0-9]{48}$/', $token) === 1, 404);

        $user = User::where('parent_token', $token)->first();
        abort_unless($user && $user->isStudent() && ! $user->is_demo, 404);

        return $user;
    }

    /** Ссылка — пароль: не в поиск, не в Referer, не в общий кэш. */
    public static function privateHeaders(): array
    {
        return [
            'X-Robots-Tag' => 'noindex, nofollow',
            'Referrer-Policy' => 'no-referrer',
            'Cache-Control' => 'private, no-store',
        ];
    }
}
