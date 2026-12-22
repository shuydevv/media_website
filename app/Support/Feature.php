<?php

namespace App\Support;

use App\Service\Payments\OnlinePayments;

/** Включён ли раздел (config/features.php; payments — YOOKASSA_ENABLED). */
final class Feature
{
    public const MAPS = 'maps';

    public const LIBRARY = 'library';

    public const PARENT_PAGE = 'parent_page';

    public const PAYMENTS = 'payments';

    public static function on(string $name): bool
    {
        return $name === self::PAYMENTS ? OnlinePayments::enabled() : (bool) config('features.'.$name, false);
    }
}
