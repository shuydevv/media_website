<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Часовой пояс ученика: список поясов РФ для выбора и перевод времени из
 * московского (config app.timezone — в нём хранится и считается всё в БД)
 * в пояс пользователя — только для ПОКАЗА ученику (сайт, письма, колокольчик).
 *
 * Хранение не трогаем: course_sessions.date + start_time, due_at и пр. —
 * по-прежнему по Москве. Границы «дня» для геймификации (план на сегодня,
 * серии, дни активности) тоже остаются московскими — сознательно.
 */
class UserTimezone
{
    /**
     * Пояса РФ — по одному представителю на каждое смещение (в России нет
     * перехода на летнее время, смещения постоянные). Ключ — IANA-id, его и
     * пишем в users.timezone.
     */
    public const OPTIONS = [
        'Europe/Kaliningrad' => ['label' => 'Калининград', 'msk' => -1],
        'Europe/Moscow'      => ['label' => 'Москва, Санкт-Петербург', 'msk' => 0],
        'Europe/Samara'      => ['label' => 'Самара, Саратов, Ульяновск', 'msk' => 1],
        'Asia/Yekaterinburg' => ['label' => 'Екатеринбург, Челябинск, Пермь, Уфа', 'msk' => 2],
        'Asia/Omsk'          => ['label' => 'Омск', 'msk' => 3],
        'Asia/Novosibirsk'   => ['label' => 'Новосибирск, Красноярск, Томск, Барнаул', 'msk' => 4],
        'Asia/Irkutsk'       => ['label' => 'Иркутск, Улан-Удэ', 'msk' => 5],
        'Asia/Yakutsk'       => ['label' => 'Якутск, Чита, Благовещенск', 'msk' => 6],
        'Asia/Vladivostok'   => ['label' => 'Владивосток, Хабаровск', 'msk' => 7],
        'Asia/Magadan'       => ['label' => 'Магадан, Южно-Сахалинск', 'msk' => 8],
        'Asia/Kamchatka'     => ['label' => 'Петропавловск-Камчатский, Анадырь', 'msk' => 9],
    ];

    public const DEFAULT = 'Europe/Moscow';

    /** IANA-id поясов, допустимых к выбору (для валидации). */
    public static function ids(): array
    {
        return array_keys(self::OPTIONS);
    }

    /** «МСК», «МСК+2», «МСК−1». */
    public static function mskLabel(string $tz): string
    {
        $d = self::OPTIONS[$tz]['msk'] ?? null;
        if ($d === null) {
            return $tz;
        }

        return $d === 0 ? 'МСК' : 'МСК' . ($d > 0 ? '+' . $d : '−' . abs($d));
    }

    /** «Екатеринбург, Челябинск, Пермь, Уфа (МСК+2)» — для селекта и админки. */
    public static function label(?string $tz): string
    {
        $tz = $tz ?: self::DEFAULT;
        $name = self::OPTIONS[$tz]['label'] ?? $tz;

        return $name . ' (' . self::mskLabel($tz) . ')';
    }

    /** Короткая подпись для админки: «Екатеринбург (МСК+2)». */
    public static function shortLabel(?string $tz): string
    {
        $tz = $tz ?: self::DEFAULT;
        $name = self::OPTIONS[$tz]['label'] ?? $tz;

        return explode(',', $name)[0] . ' (' . self::mskLabel($tz) . ')';
    }

    /**
     * Для JS: смещение от UTC в минутах → IANA-id. По нему браузерный пояс
     * (любой: Asia/Krasnoyarsk, Asia/Barnaul…) сводится к одному из наших.
     */
    public static function offsetMap(): array
    {
        $map = [];
        foreach (self::ids() as $id) {
            $map[(string) intdiv((new \DateTimeZone($id))->getOffset(new \DateTimeImmutable('now')), 60)] = $id;
        }

        return $map;
    }

    /**
     * Пояс пользователя — только из нашего списка, всё остальное (null, 'UTC'
     * от старой регистрации, чужие пояса) считаем московским: по умолчанию
     * платформа живёт по МСК, а не по UTC. Принимает и $notifiable из
     * уведомлений — у анонимного получателя пояса нет.
     */
    public static function for(mixed $user): string
    {
        $tz = $user instanceof User ? $user->timezone : null;

        return $tz && isset(self::OPTIONS[$tz]) ? $tz : self::DEFAULT;
    }

    /**
     * Свести любое сохранённое значение к нашему списку: пояс РФ — по
     * смещению (Asia/Krasnoyarsk → Asia/Novosibirsk), прочее — Москва.
     */
    public static function normalize(?string $tz): string
    {
        if ($tz && isset(self::OPTIONS[$tz])) {
            return $tz;
        }
        if ($tz && in_array($tz, \DateTimeZone::listIdentifiers(\DateTimeZone::PER_COUNTRY, 'RU'), true)) {
            $offset = (string) intdiv((new \DateTimeZone($tz))->getOffset(new \DateTimeImmutable('now')), 60);

            return self::offsetMap()[$offset] ?? self::DEFAULT;
        }

        return self::DEFAULT;
    }

    /**
     * Момент времени — в поясе пользователя. Строки без пояса трактуются как
     * московские (как они и лежат в БД).
     */
    public static function local(CarbonInterface|string|null $at, mixed $user): ?Carbon
    {
        if ($at === null || $at === '') {
            return null;
        }

        try {
            $c = $at instanceof CarbonInterface
                ? Carbon::instance($at)
                : Carbon::parse($at, config('app.timezone'));
        } catch (\Throwable $e) {
            return null;
        }

        return $c->copy()->setTimezone(self::for($user));
    }
}
