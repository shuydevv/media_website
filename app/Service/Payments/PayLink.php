<?php

namespace App\Service\Payments;

use App\Models\User;
use Illuminate\Support\Str;

/**
 * Личная ссылка на оплату — /pay/<токен>: постоянная, открывается без входа.
 * Видно имя, курс, срок доступа и сумму — без отчёта об учёбе (он только на
 * странице родителя, /p/<токен>, у неё свой токен).
 */
class PayLink
{
    public const LENGTH = 24;

    /** Ссылка ученика; токен заводится при первом обращении. null — платить онлайн нельзя. */
    public static function url(User $user): ?string
    {
        if (! OnlinePayments::enabled() || ! $user->isStudent() || $user->is_demo) {
            return null;
        }
        if (! $user->pay_token) {
            self::renew($user);
        }

        return route('pay.link', $user->pay_token);
    }

    /** Новая ссылка — прежняя перестаёт работать. */
    public static function renew(User $user): void
    {
        // 24 символа [A-Za-z0-9] — около 143 бит: не подобрать.
        do {
            $token = Str::random(self::LENGTH);
        } while (User::where('pay_token', $token)->exists());

        $user->forceFill(['pay_token' => $token])->saveQuietly();
    }

    public static function find(string $token): ?User
    {
        $user = User::where('pay_token', $token)->first();

        return $user && $user->isStudent() && ! $user->is_demo ? $user : null;
    }
}
