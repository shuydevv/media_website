<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Платёж через ЮKassa (App\Service\Payments\OnlinePayments). Доступ
 * продлевается один раз — при первом подтверждении (applied_at), сколько бы
 * раз ни пришли webhook, возврат со страницы оплаты и опрос.
 */
class OnlinePayment extends Model
{
    public const STATUS_NEW = 'new';           // строка есть, в ЮKassa ещё не создан

    public const STATUS_PENDING = 'pending';   // ждёт оплаты

    public const STATUS_SUCCEEDED = 'succeeded';

    public const STATUS_CANCELED = 'canceled';

    public const STATUS_ERROR = 'error';       // ЮKassa не приняла запрос

    public const PAYER_STUDENT = 'student';

    public const PAYER_PARENT = 'parent';

    public const PAYER_LINK = 'link';          // по ссылке на оплату — кто именно, неизвестно

    protected $guarded = ['id'];

    protected $casts = [
        'course_ids' => 'array',
        'payment_ids' => 'array',
        'amount_cents' => 'integer',
        'interval_days' => 'integer',
        'is_test' => 'boolean',
        'paid_at' => 'datetime',
        'applied_at' => 'datetime',
        'checked_at' => 'datetime',
        'receipt_done_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function tariff()
    {
        return $this->belongsTo(StudentTariff::class, 'tariff_id');
    }

    public function courses()
    {
        return Course::whereIn('id', $this->course_ids ?? [])->get();
    }

    /** «платил …» — для админки, Telegram и пометки в оплате. */
    public function paidBy(): string
    {
        return match ($this->payer) {
            self::PAYER_PARENT => 'родитель',
            self::PAYER_LINK => 'по ссылке',
            default => 'ученик',
        };
    }

    /** Сколько корма ученик получает за этот платёж (СБП, не тестовый). */
    public function corm(): int
    {
        return $this->payment_method === 'sbp' && ! $this->is_test ? (int) config('fish.corm.sbp_payment') : 0;
    }

    /** Способ оплаты словами; null — неизвестен. */
    public function methodLabel(): ?string
    {
        // Не только кнопки сайта: на общей странице ЮKassa могли выбрать другое.
        return [
            'sbp' => 'СБП',
            'bank_card' => 'Карта',
            'sberbank' => 'SberPay',
            'tinkoff_bank' => 'T-Pay',
            'yoo_money' => 'ЮMoney',
        ][$this->payment_method] ?? $this->payment_method;
    }

    public function isFinal(): bool
    {
        return in_array($this->status, [self::STATUS_SUCCEEDED, self::STATUS_CANCELED, self::STATUS_ERROR], true);
    }
}
