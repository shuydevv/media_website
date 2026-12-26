<?php

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\SendVerifyWithQueueNotification;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;
    // SoftDeletes;

    const ROLE_ADMIN = 1;

    const ROLE_READER = 2;

    const ROLE_MENTOR = 3;

    public static function getRoles()
    {
        return [
            self::ROLE_ADMIN => 'Админ',
            self::ROLE_READER => 'Пользователь',
            self::ROLE_MENTOR => 'Куратор',
        ];
    }

    public function courses()
    {
        return $this->belongsToMany(\App\Models\Course::class, 'course_user')
            ->withPivot([
                'status', 'enrolled_at', 'expires_at', 'source', 'payment_id', 'promo_code',
                'billing_interval_days', 'billing_anchor_day', 'next_payment_due_at', 'autopay_enabled',
                'promised_payment_expires_at', 'promised_payment_used_at', 'reminder_sent_at',
                'target_score', 'entry_score', 'admin_reminded_at', 'admin_reminded_by', 'tariff_id',
            ])
            ->withTimestamps();
    }

    public function hasActiveEnrollment($course): bool
    {
        $courseId = is_object($course) ? $course->id : (int) $course;

        return $this->courses()
            ->wherePivot('status', 'active')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>=', now());
            })
            ->where('courses.id', $courseId)
            ->exists();
    }

    public function submissions()
    {
        return $this->hasMany(\App\Models\Submission::class);
    }

    /**
     * Статус для /admin/crm — 'key' машинный (для фильтров/JS), 'label'/'color'
     * для отображения. Намеренно НЕ отдельное хранимое поле — "активный"/
     * "просрочен"/"заморожен"/"завершил" считаются из уже загруженной
     * pivot-коллекции courses() (без доп. запросов, в отличие от
     * BillingService::hasAccess(), который бьёт в БД по одному курсу за раз —
     * на списке из многих учеников это была бы N+1), остальное — из ручного
     * crm_stage. Приоритет (сверху вниз, первое совпадение побеждает):
     * Отказался → Активный → Просрочена оплата → Заморожен → Завершил курс →
     * Внес предоплату/Записался (crm_stage) → Новый. Активный стоит выше просрочки/
     * заморозки специально: если у ученика два курса и один из них исправно
     * оплачивается, это не тот случай, который надо показывать как проблемный.
     */
    public function crmStatus(): array
    {
        if ($this->crm_stage === 'lost') {
            return ['key' => 'lost', 'label' => 'Отказался', 'color' => 'rose'];
        }

        $hasActive = false;
        $hasPastDue = false;
        $hasFrozen = false;
        $hasCompleted = false;

        foreach ($this->courses as $course) {
            $pivot = $course->pivot;

            if ($pivot->status === 'completed') {
                $hasCompleted = true;

                continue;
            }

            if ($pivot->status === 'suspended') {
                $hasFrozen = true;

                continue;
            }

            if ($pivot->status !== 'active') {
                continue;
            }

            // courses() не объявляет ->using(CourseUser::class), поэтому $pivot —
            // обычный Illuminate\...\Pivot без кастов CourseUser::$casts: даты
            // приходят сырыми строками из БД, парсим вручную вместо ->isPast().
            if ($pivot->billing_interval_days === null) {
                // Ручное/промо: между истечением expires_at и ночным прогоном
                // enrollments:expire (переведёт в suspended) есть короткое
                // окно, когда status ещё 'active', но доступа уже нет — это не
                // "просрочка" в смысле биллинга, отдельного флага не заводим,
                // просто не считаем активным.
                if ($pivot->expires_at === null || ! \Carbon\Carbon::parse($pivot->expires_at)->isPast()) {
                    $hasActive = true;
                }

                continue;
            }

            $dueOk = $pivot->next_payment_due_at && ! \Carbon\Carbon::parse($pivot->next_payment_due_at)->isPast();
            $promiseOk = $pivot->promised_payment_expires_at && ! \Carbon\Carbon::parse($pivot->promised_payment_expires_at)->isPast();

            if ($dueOk || $promiseOk) {
                $hasActive = true;
            } else {
                $hasPastDue = true;
            }
        }

        if ($hasActive) {
            return ['key' => 'active', 'label' => 'Активный ученик', 'color' => 'emerald'];
        }

        if ($hasPastDue) {
            return ['key' => 'past_due', 'label' => 'Просрочена оплата', 'color' => 'rose'];
        }

        if ($hasFrozen) {
            return ['key' => 'frozen', 'label' => 'Заморожен', 'color' => 'amber'];
        }

        if ($hasCompleted) {
            return ['key' => 'completed', 'label' => 'Завершил курс', 'color' => 'blue'];
        }

        if ($this->crm_stage === 'trial_done') {
            return ['key' => 'trial_done', 'label' => 'Внес предоплату', 'color' => 'gray'];
        }

        if ($this->crm_stage === 'contacted') {
            return ['key' => 'contacted', 'label' => 'Записался', 'color' => 'gray'];
        }

        return ['key' => 'new', 'label' => 'Новый', 'color' => 'gray'];
    }

    /**
     * Ушёл из основного списка /admin/crm на отдельную "архивную" страницу
     * (Admin\Crm\ArchiveController) — цикл с этим учеником для менеджера
     * закрыт, держать его среди тех, с кем ещё работают, только мешает.
     */
    public function isClosedInCrm(): bool
    {
        return in_array($this->crmStatus()['key'], ['completed', 'lost'], true);
    }

    /**
     * Порог для быстрого фильтра "Скоро истекает" на /admin/crm — общий,
     * чтобы бейдж-фильтр в списке и подсветка даты внутри карточки ученика
     * (student-card.blade.php) не разъезжались.
     */
    public const CRM_SOON_THRESHOLD_DAYS = 3;

    /**
     * "Скоро истекает" — хотя бы один курс сейчас реально активен (не
     * просрочен, не через "обещанный платёж"), но его "до" дата
     * (next_payment_due_at для биллинга, expires_at для разового/промо)
     * наступает в ближайшие CRM_SOON_THRESHOLD_DAYS дней. Не пересекается
     * с past_due — там дата уже прошла, здесь ещё нет. Промис-платежи
     * (promised_payment_expires_at) намеренно не считаем "скоро истекает" —
     * это уже отдельная история просрочки с отсрочкой, а не спокойный
     * апкоминг-платёж.
     */
    public function crmExpiresSoon(): bool
    {
        foreach ($this->courses as $course) {
            $pivot = $course->pivot;

            if ($pivot->status !== 'active') {
                continue;
            }

            $rawUntil = $pivot->billing_interval_days === null ? $pivot->expires_at : $pivot->next_payment_due_at;
            if ($rawUntil === null) {
                continue;
            }

            $until = \Carbon\Carbon::parse($rawUntil);
            if (! $until->isPast() && now()->diffInDays($until) <= self::CRM_SOON_THRESHOLD_DAYS) {
                return true;
            }
        }

        return false;
    }

    /**
     * Причины отказа (окно при выборе «Отказался» в CRM) — для сводки в
     * архиве: через пару месяцев видно, из-за чего уходят.
     */
    public const CRM_LOST_REASONS = [
        'expensive' => 'Дорого',
        'no_time' => 'Нет времени',
        'other_school' => 'Ушёл к репетитору / в другую школу',
        'format' => 'Не подошёл формат',
        'exam_passed' => 'Сдал экзамен',
        'ghosted' => 'Пропал, не отвечает',
        'other' => 'Другое',
    ];

    /**
     * Сколько дней без захода на платформу — уже «не занимается» (значок в
     * карточке CRM, чип-фильтр, утренняя сводка). Только для тех, у кого
     * есть доступ (активный или просроченная оплата).
     */
    public const CRM_INACTIVE_DAYS = 7;

    /**
     * Последний день на платформе — проставляет App\Service\Crm\CrmBoard::attachLastActivity()
     * одним запросом на весь список (не relation, чтобы не было N+1).
     */
    public ?\Illuminate\Support\Carbon $crmLastActiveDate = null;

    public function crmIsInactive(): bool
    {
        if (! in_array($this->crmStatus()['key'], ['active', 'past_due'], true)) {
            return false;
        }

        return $this->crmLastActiveDate === null
            || $this->crmLastActiveDate->lt(now()->startOfDay()->subDays(self::CRM_INACTIVE_DAYS));
    }

    public function crmEvents()
    {
        return $this->hasMany(\App\Models\CrmEvent::class)->latest('created_at');
    }

    public function crmReminders()
    {
        return $this->hasMany(\App\Models\CrmReminder::class)->orderBy('due_at');
    }

    /**
     * Наступило ли хотя бы одно напоминание — работает на уже загруженной
     * relation (см. IndexController/ArchiveController, крутят её в цикле по
     * всем ученикам списка), отдельного запроса не делает.
     */
    /**
     * Админ отметил «Напомнил» хотя бы по одному курсу, а оплаты с тех пор
     * не было (пометка снимается при оплате — BillingService::recordPayment()).
     */
    public function crmRemindedUnpaid(): bool
    {
        return $this->courses->contains(fn ($course) => $course->pivot->admin_reminded_at !== null
            && in_array($course->pivot->status, ['active', 'suspended'], true));
    }

    public function hasActiveCrmReminder(): bool
    {
        return $this->crmReminders->contains(fn (CrmReminder $r) => $r->isActive());
    }

    /**
     * Порядок сортировки /admin/crm — не по алфавиту/дате, а по срочности:
     * кому просрочили оплату или кто заморожен, нужно увидеть раньше, чем
     * тех, у кого и так всё в порядке (активные). Меньше число — выше в
     * списке. new/contacted/trial_done в одной группе — все ждут действия
     * менеджера примерно одинаково, порядок между ними отдельно не важен.
     */
    public function crmSortPriority(): int
    {
        if ($this->hasActiveCrmReminder()) {
            return -1;
        }

        return match ($this->crmStatus()['key']) {
            'past_due' => 0,
            'frozen' => 1,
            'new', 'contacted', 'trial_done' => 2,
            'active' => 3,
            default => 4,
        };
    }

    /**
     * Полный словарь статусов для селекта в /admin/crm (порядок = порядок
     * в выпадающем списке). 'selectable' => false — вычисляется системой,
     * руками через селект не выставляется (можно увидеть текущим значением,
     * но не выбрать) — иначе можно было бы "назначить" ученику активный
     * доступ, которого у него на самом деле нет.
     */
    public static function crmStatusOptions(): array
    {
        return [
            'new' => ['label' => 'Новый', 'color' => 'gray', 'selectable' => true],
            'contacted' => ['label' => 'Записался', 'color' => 'gray', 'selectable' => true],
            'trial_done' => ['label' => 'Внес предоплату', 'color' => 'gray', 'selectable' => true],
            'active' => ['label' => 'Активный ученик', 'color' => 'emerald', 'selectable' => false],
            'past_due' => ['label' => 'Просрочена оплата', 'color' => 'rose', 'selectable' => false],
            'frozen' => ['label' => 'Заморожен', 'color' => 'amber', 'selectable' => false],
            'completed' => ['label' => 'Завершил курс', 'color' => 'blue', 'selectable' => false],
            'lost' => ['label' => 'Отказался', 'color' => 'rose', 'selectable' => true],
        ];
    }

    /**
     * Какие опции реально показать в селекте — зависит от текущего статуса,
     * не всегда все восемь сразу. Пока ученик в ручной "домашней" воронке
     * (new/contacted/trial_done/lost — ни одна не завязана на реальные
     * курс/оплату) — видны все четыре, можно свободно переключаться между
     * ними. Как только статус определяется реальными данными (active/
     * past_due/frozen/completed) — единственный осмысленный ручной вариант
     * это "отказался"; показывать остальные три "домашних" не нужно, они
     * всё равно ничего не изменят (crmStatus() пересчитает по реальным
     * данным заново, см. её приоритет).
     */
    public static function crmStatusOptionsFor(string $currentKey): array
    {
        $all = self::crmStatusOptions();
        $manualPipeline = ['new', 'contacted', 'trial_done', 'lost'];

        $keys = in_array($currentKey, $manualPipeline, true)
            ? $manualPipeline
            : [$currentKey, 'lost'];

        $result = [];
        foreach ($keys as $key) {
            $result[$key] = $all[$key];
        }

        return $result;
    }

    /**
     * crmStatus() + готовый набор опций селекта для текущего статуса — для
     * JSON-ответов ChecklistController/AccessController. Опции нужны в
     * ответе, а не только цвет/лейбл: набор пунктов в селекте зависит от
     * статуса (crmStatusOptionsFor()), и после сохранения фронт должен
     * перестроить сам список <option>, а не только перекрасить — иначе,
     * например, после перехода в "Активный ученик" в селекте так и
     * останутся "Новый"/"Записался"/"Внес предоплату", которых там
     * уже не должно быть.
     */
    public function crmStatusPayload(): array
    {
        $status = $this->crmStatus();

        $options = [];
        foreach (self::crmStatusOptionsFor($status['key']) as $key => $opt) {
            $options[] = [
                'value' => $key === 'new' ? '' : $key,
                'label' => $opt['label'],
                'disabled' => ! $opt['selectable'],
                'selected' => $key === $status['key'],
            ];
        }
        $status['options'] = $options;

        return $status;
    }

    public function payments()
    {
        return $this->hasMany(\App\Models\Payment::class);
    }

    public function taskAttempts()
    {
        return $this->hasMany(\App\Models\TaskAttempt::class);
    }

    public function lessonViews()
    {
        return $this->hasMany(\App\Models\LessonView::class);
    }

    public function activityDays()
    {
        return $this->hasMany(\App\Models\UserActivityDay::class);
    }

    public function feedback()
    {
        return $this->hasMany(\App\Models\StudentFeedback::class)->latest();
    }

    /**
     * Кандидаты на чистку от ботов: ни email, ни телефон не подтверждены и
     * нигде не оставили реального следа (курс, оплата, домашка, попытка
     * задания) — см. Admin/User/BotsPreviewController. Намеренно не опираемся
     * на "последний вход", такого поля в схеме нет, а сессии в БД сами
     * протухают по session.lifetime, так что это не надёжная история входов.
     */
    public function scopeBotCandidates($query)
    {
        return $query->where('role', self::ROLE_READER)
            ->where('is_demo', false)
            ->whereNull('email_verified_at')
            ->whereNull('phone_verified_at')
            ->doesntHave('courses')
            ->doesntHave('submissions')
            ->doesntHave('payments')
            ->doesntHave('taskAttempts');
    }

    /**
     * Скрывает из /admin/crm самозарегистрировавшихся, но так и не
     * подтвердивших почту/телефон — это боты или бросившие регистрацию на
     * середине, а не реальные лиды (created_by_admin_id проставляется
     * только в Admin\User\StoreController — см. её комментарий). Ученика,
     * приглашённого админом, видно всегда, даже пока он не перешёл по
     * ссылке — это реальный лид, а не мусор, скрывать его нельзя.
     */
    public function scopeVisibleInCrm($query)
    {
        return $query->crmCandidates()->where('crm_excluded', false);
    }

    /**
     * Свои/тестовые аккаунты, отмеченные «Не учитывать» (crm_excluded): доступ
     * у них настоящий, но в статусы, счётчики и доход они не идут — только
     * на вкладку CRM «Не учитываются» (Admin\Crm\ExcludedListController).
     */
    public function scopeExcludedFromCrm($query)
    {
        return $query->crmCandidates()->where('crm_excluded', true);
    }

    /** Общая база CRM: без демо-ученика и без неподтверждённых регистраций. */
    public function scopeCrmCandidates($query)
    {
        // Демо-ученик (DemoMode) — не лид и не ученик, в CRM ему не место.
        return $query->where('is_demo', false)->where(function ($q) {
            $q->whereNotNull('created_by_admin_id')
                ->orWhereNotNull('email_verified_at')
                ->orWhereNotNull('phone_verified_at');
        });
    }

    /**
     * Момент зачисления на конкретный курс (для "домашка выложена раньше,
     * чем ученик подключился" — см. Homework::isOverdueFor()). Приоритет:
     * course_user.enrolled_at → course_user.created_at (может быть пусто у
     * старых/тестовых записей) → users.created_at как крайний фоллбек.
     * Мемоизируем по course_id, чтобы не дёргать запрос на каждую домашку
     * курса при переборе списка.
     *
     * Самоисцеление от бага в EnrollmentService::enrollUser() (был исправлен,
     * но мог успеть затереть enrolled_at до фикса): повторный вызов
     * enrollUser() на уже существующем зачислении — например, ручная
     * реактивация доступа админом после истечения промокода —
     * перезаписывал course_user.enrolled_at на now(), из-за чего все
     * домашки от уроков до этой даты (включая уже сделанные) пропадали
     * из списков и по прямой ссылке. promo_redemptions.enrolled_at
     * баг не трогал (пишется один раз в RedeemController::redeem() и
     * больше не обновляется) — если там есть более ранняя дата для той
     * же пары user+course, значит текущий pivot испорчен, берём её.
     */
    private array $courseEnrolledAtCache = [];

    public function courseEnrolledAt(int $courseId): ?\Illuminate\Support\Carbon
    {
        if (array_key_exists($courseId, $this->courseEnrolledAtCache)) {
            return $this->courseEnrolledAtCache[$courseId];
        }

        $pivot = $this->courses()->where('courses.id', $courseId)->first()?->pivot;
        $value = $pivot?->enrolled_at ?? $pivot?->created_at;

        $promoEnrolledAt = PromoRedemption::where('user_id', $this->id)
            ->where('course_id', $courseId)
            ->value('enrolled_at');

        if ($promoEnrolledAt !== null && ($value === null || \Illuminate\Support\Carbon::parse($promoEnrolledAt)->lt($value))) {
            $value = $promoEnrolledAt;
        }

        return $this->courseEnrolledAtCache[$courseId]
            = ($value ? \Illuminate\Support\Carbon::parse($value) : $this->created_at);
    }

    /**
     * Проверка: админ.
     */
    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    /**
     * Проверка: куратор.
     */
    public function isMentor(): bool
    {
        return $this->role === self::ROLE_MENTOR;
    }

    /**
     * Проверка: студент/обычный пользователь.
     */
    public function isStudent(): bool
    {
        return $this->role === self::ROLE_READER;
    }

    /**
     * Постоянная ссылка для входа без пароля (Auth\LoginLinkController) —
     * только для учеников: аккаунты админов и кураторов слишком ценны,
     * чтобы держать к ним вход в одной ссылке.
     */
    public function canUseLoginLink(): bool
    {
        return $this->isStudent();
    }

    /**
     * Выпускает новую ссылку; старая сразу перестаёт работать (хэш
     * перезаписан). Возвращает сам токен.
     */
    public function issueLoginToken(): string
    {
        $token = Str::random(48);

        $this->forceFill([
            'login_token' => $token,
            'login_token_hash' => hash('sha256', $token),
            'login_token_used_at' => null,
            'login_token_used_agent' => null,
        ])->save();

        return $token;
    }

    public function revokeLoginToken(): void
    {
        $this->forceFill([
            'login_token' => null,
            'login_token_hash' => null,
            'login_token_used_at' => null,
            'login_token_used_agent' => null,
        ])->save();
    }

    public static function findByLoginToken(string $token): ?self
    {
        return static::where('login_token_hash', hash('sha256', $token))->first();
    }

    public function getLoginLinkUrlAttribute(): ?string
    {
        return $this->login_token ? route('auth.login-link', ['token' => $this->login_token]) : null;
    }

    /**
     * Грубое «с какого устройства» для строки «последний вход по ссылке» —
     * ученику достаточно отличить свой телефон от чужого компьютера.
     */
    public function getLoginTokenUsedDeviceAttribute(): ?string
    {
        $agent = (string) $this->login_token_used_agent;
        if ($agent === '') {
            return null;
        }

        $os = match (true) {
            str_contains($agent, 'iPhone') => 'iPhone',
            str_contains($agent, 'iPad') => 'iPad',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'Mac',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };
        $browser = match (true) {
            str_contains($agent, 'YaBrowser') => 'Яндекс Браузер',
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') => 'Opera',
            str_contains($agent, 'Firefox') => 'Firefox',
            str_contains($agent, 'Chrome') => 'Chrome',
            str_contains($agent, 'Safari') => 'Safari',
            default => null,
        };

        return implode(', ', array_filter([$os, $browser])) ?: 'неизвестное устройство';
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'first_name', 'last_name',
        'password',
        'role',
        'phone', 'phone_verified_at', 'timezone', 'theme', 'locale', 'created_by_admin_id', 'invite_sent_at',
        'crm_stage', 'crm_note', 'crm_lost_reason',
        'fish_corm_balance', 'fish_total_fed', 'fish_last_active_date', 'fish_milestones',
        'fish_name', 'fish_background', 'fish_unlocked_backgrounds',
        'fish_accessory', 'fish_unlocked_accessories',
        'fish_food', 'fish_unlocked_foods', 'fish_career', 'trainer_daily_minutes',
        'fish_satiety', 'fish_satiety_at', 'fish_joy', 'fish_joy_at',
        'chat_name', 'chat_badge',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'login_token',
        'login_token_hash',
        'parent_token',
        'pay_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'phone_verified_at' => 'datetime',
        'profile_completed_at' => 'datetime',
        'timezone_confirmed_at' => 'datetime',
        'invite_sent_at' => 'datetime',
        'notification_preferences' => 'array',
        'is_demo' => 'boolean',
        'crm_excluded' => 'boolean',
        'fish_last_active_date' => 'date',
        'fish_milestones' => 'array',
        'fish_unlocked_backgrounds' => 'array',
        'fish_unlocked_accessories' => 'array',
        'fish_unlocked_foods' => 'array',
        'fish_satiety' => 'float',
        'fish_satiety_at' => 'datetime',
        'fish_joy' => 'float',
        'fish_joy_at' => 'datetime',
        'login_token' => 'encrypted',
        'login_token_used_at' => 'datetime',
        'parent_token_at' => 'datetime',
        'parent_seen_at' => 'datetime',
    ];

    public function sendEmailVerificationNotification()
    {
        $this->notify(new SendVerifyWithQueueNotification());
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Хочет ли пользователь получать уведомление данного типа (слаг —
     * см. App\Notifications\NotificationPreferenceRegistry). Отсутствие
     * ключа = включено по умолчанию (opt-out, а не opt-in) — так
     * существующим пользователям ничего не нужно мигрировать.
     */
    public function wantsNotification(string $slug): bool
    {
        return (bool) ($this->notification_preferences[$slug] ?? true);
    }

    /**
     * Тот же паттерн, что и Lesson::getImageUrlAttribute() — 'avatar'
     * хранит путь на диске public, отдаём готовый URL.
     */
    public function getAvatarUrlAttribute(): ?string
    {
        if (! $this->avatar) {
            return null;
        }

        if (Str::startsWith($this->avatar, ['http://', 'https://', '/storage/', 'data:'])) {
            return $this->avatar;
        }

        return Storage::url($this->avatar);
    }

    /**
     * Иконка выбранной еды для акулы — ею рисуется корм во всех местах UI
     * (см. config('fish.foods'), FishFoodService::foodImageUrl()).
     */
    public function getFishFoodIconUrlAttribute(): string
    {
        return app(\App\Service\FishFoodService::class)->foodImageUrl($this->fish_food);
    }

    /**
     * Картинка падающих на маскота кусочков выбранной еды (у снюса — своя,
     * у остальных — сама иконка), см. FishFoodService::foodCrumbUrl().
     */
    public function getFishFoodCrumbUrlAttribute(): string
    {
        return app(\App\Service\FishFoodService::class)->foodCrumbUrl($this->fish_food);
    }

    /**
     * «Имя Фамилия» из профиля; если ученик их не заполнил — name (логин),
     * затем «Ученик #id». Тот же порядок, что в admin/users и CRM.
     */
    public function getFullNameAttribute(): string
    {
        return trim(($this->first_name ?? '') . ' ' . ($this->last_name ?? ''))
            ?: ($this->name ?: 'Ученик #' . $this->id);
    }
}
