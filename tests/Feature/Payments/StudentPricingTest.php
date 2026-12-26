<?php

namespace Tests\Feature\Payments;

use App\Models\Course;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\StudentTariff;
use App\Models\User;
use App\Service\BillingService;
use App\Service\EnrollmentService;
use App\Service\Payments\OnlinePayments;
use App\Service\Payments\StudentPricing;
use App\Service\Payments\Tariffs;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Цена закрепляется за учеником сама; кого не удалось — в списке «Без цены». */
class StudentPricingTest extends TestCase
{
    private User $admin;

    private Course $social;

    private Course $history;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['yookassa.enabled' => false, 'legal.prices' => [1 => 4800, 2 => 6800]]);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $this->social = Course::create(['title' => 'Обществознание', 'description' => 'т', 'price_cents' => 480000]);
        $this->history = Course::create(['title' => 'История', 'description' => 'т', 'price_cents' => 480000]);
        $this->actingAs($this->admin);
    }

    private function student(array $courses = [], string $name = 'Маша'): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER, 'first_name' => $name, 'email_verified_at' => now()]);
        foreach ($courses as $course) {
            app(EnrollmentService::class)->enrollUser($user, $course, ['source' => 'manual', 'expires_at' => now()->addMonth()]);
        }

        return $user;
    }

    private function form(array $courses, array $extra = []): array
    {
        $ids = array_map(fn ($c) => $c->id, $courses);

        return $extra + [
            'first_name' => 'Маша', 'last_name' => '', 'name' => '', 'email' => 'masha@example.com', 'role' => User::ROLE_READER,
            'course_ids' => $ids, 'access_until' => array_fill_keys($ids, now()->addMonth()->toDateString()), 'skip_invite' => 1,
        ];
    }

    private function edit(User $user, array $courses, array $extra = []): void
    {
        $this->patch(route('admin.user.update', $user), $this->form($courses, $extra + ['user_id' => $user->id, 'email' => $user->email]))
            ->assertSessionHasNoErrors()->assertRedirect();
    }

    /** @return array<string, int> «id+id» => сумма */
    private function prices(User $user): array
    {
        return StudentTariff::where('user_id', $user->id)->with('enrollments')->get()
            ->mapWithKeys(fn ($t) => [$t->enrollments->pluck('course_id')->sort()->implode('+') => $t->amount_cents])->all();
    }

    private function both(): string
    {
        return $this->social->id.'+'.$this->history->id;
    }

    /** @test */
    public function new_student_gets_the_standard_price_and_it_stays_when_the_course_price_changes()
    {
        $this->post(route('admin.user.store'), $this->form([$this->social]))->assertSessionHasNoErrors();
        $user = User::where('email', 'masha@example.com')->firstOrFail();
        $this->assertSame([(string) $this->social->id => 480000], $this->normalize($user));

        $this->social->update(['price_cents' => 550000]);
        $this->edit($user, [$this->social]);
        $this->assertSame([(string) $this->social->id => 480000], $this->normalize($user));
    }

    private function normalize(User $user): array
    {
        return collect($this->prices($user))->mapWithKeys(fn ($v, $k) => [(string) $k => $v])->all();
    }

    /** @test */
    public function two_courses_are_a_package_and_a_typed_price_wins()
    {
        $this->post(route('admin.user.store'), $this->form([$this->social, $this->history]));
        $this->assertSame([$this->both() => 680000], $this->prices(User::where('email', 'masha@example.com')->first()));

        $this->post(route('admin.user.store'), $this->form([$this->social, $this->history], ['email' => 'b@example.com', 'price_rub' => 6400]));
        $this->assertSame([$this->both() => 640000], $this->prices(User::where('email', 'b@example.com')->first()));
    }

    /** @test */
    public function adding_and_removing_a_course_recalculates_only_the_standard_price()
    {
        $user = $this->student([$this->social]);
        app(Tariffs::class)->save($user, [$this->social->id], 480000);
        $this->edit($user, [$this->social, $this->history]);
        $this->assertSame([$this->both() => 680000], $this->prices($user));

        $this->patch(route('admin.crm.course.remove', [$user, $this->history]))->assertOk();
        $this->assertSame([$this->social->id => 480000], $this->prices($user));

        // Своя цена: новую не угадываем, ученик виден в списке без суммы.
        $old = $this->student([$this->social], 'Петя');
        app(Tariffs::class)->save($old, [$this->social->id], 440000);
        $this->edit($old, [$this->social, $this->history]);
        $this->assertSame([$this->social->id => 440000], $this->prices($old));
        $rows = app(StudentPricing::class)->unpriced();
        $this->assertCount(1, $rows);
        $this->assertNull($rows[0]['amountCents']);
        $this->assertEqualsCanonicalizing([$this->social->id, $this->history->id], $rows[0]['courseIds']);
    }

    /** @test */
    public function an_old_package_price_is_not_kept_for_one_course()
    {
        $user = $this->student([$this->social, $this->history]);
        $this->pay($user, 6400, [$this->history->id]);
        $this->assertSame([$this->both() => 640000], $this->prices($user));

        $this->edit($user, [$this->social]);
        $this->assertSame([], $this->prices($user));
        $this->assertNull(app(StudentPricing::class)->unpriced()->sole()['amountCents']);
    }

    private function pay(User $user, int $rub, array $also = [])
    {
        return $this->postJson(route('admin.crm.payments.store', [$user, $this->social]), [
            'amount_rub' => $rub, 'paid_at' => now()->toDateString(), 'billing_interval_days' => 30, 'also_course_ids' => $also,
        ])->assertOk();
    }

    /** @test */
    public function first_recorded_payment_pins_the_price_and_undo_unpins_it()
    {
        $user = $this->student([$this->social]);
        $this->pay($user, 44000);
        $this->assertSame([$this->social->id => 4400000], $this->prices($user));
        $this->delete(route('admin.crm.payments.destroy', $user->payments()->latest('id')->first()))->assertOk();
        $this->assertSame([], $this->prices($user));

        $this->pay($user, 4400);
        $this->travel(5)->minutes();
        $this->pay($user, 4800); // закреплённую цену оплата не поднимает
        $this->assertSame([$this->social->id => 440000], $this->prices($user));
    }

    /** @test */
    public function pages_show_students_without_a_price_even_while_online_payment_is_off()
    {
        $priced = $this->student([$this->social], 'Света');
        app(Tariffs::class)->save($priced, [$this->social->id], 480000);
        $none = $this->student([$this->social], 'Незаметный');
        $paid = $this->student([$this->social], 'Старичок');
        app(BillingService::class)->recordPayment($paid, $this->social, 440000, 'manual');
        $second = $this->student([$this->social], 'Старичок2');
        app(BillingService::class)->recordPayment($second, $this->social, 430000, 'manual');
        // Бессрочный доступ цены не требует.
        CourseUser::where('user_id', $this->student([$this->social], 'Бессрочный')->id)->update(['expires_at' => null]);

        $this->get(route('admin.user.show', $priced))->assertOk()
            ->assertSee('Родителям и оплата')->assertSee('ученики без цены')->assertSee('Незаметный')
            ->assertSee('Сохранить все')->assertDontSee('Бессрочный')->assertDontSee('нет цены');
        $this->get(route('admin.user.show', $none))->assertOk()->assertSee('нет цены')->assertSee('value="4800"', false);
        $this->get(route('admin.user.create'))->assertOk()->assertSee('price_rub')->assertSee('data-price="480000"', false);
        $this->get(route('admin.user.edit', $priced))->assertOk()->assertSee('value="4800"', false);

        // Все суммы одной кнопкой: пустая пропускается, закреплённая не перетирается.
        $key = fn (User $u) => $u->id.'-'.$this->social->id;
        $this->post(route('admin.user.prices.store'), ['prices' => [
            $key($paid) => '4400', $key($second) => '4350', $key($none) => '', $key($priced) => '1',
        ]])->assertSessionHas('success', 'Сохранено цен: 2.');
        $this->assertSame([$this->social->id => 440000], $this->prices($paid));
        $this->assertSame([$this->social->id => 435000], $this->prices($second));
        $this->assertSame([$this->social->id => 480000], $this->prices($priced));
        $this->assertSame([], $this->prices($none));
        $this->post(route('admin.user.prices.store'), ['prices' => [$key($none) => '-5']])->assertSessionHasErrors();

        $this->post(route('admin.user.tariffs.store', $none), ['amount_rub' => 4800, 'course_ids' => [$this->social->id]])->assertRedirect();
        $this->assertCount(0, app(StudentPricing::class)->unpriced());

        config(['yookassa.enabled' => true]);
        $this->get(route('admin.payments.online'))->assertOk()->assertDontSee('ученики без цены');
    }

    /** @test */
    public function inactive_students_are_not_listed()
    {
        $this->student([$this->social], 'Активная');
        $expired = $this->student([$this->social], 'Истёкший');
        CourseUser::where('user_id', $expired->id)->update(['expires_at' => now()->subDay()]);
        $pastDue = $this->student([$this->social], 'Просроченный');
        app(BillingService::class)->recordPayment($pastDue, $this->social, 440000, 'manual', ['paid_at' => now()->subMonths(3)]);
        CourseUser::where('user_id', $pastDue->id)->update(['next_payment_due_at' => now()->subDays(2)]);
        $this->student([$this->social], 'Отказавшийся')->forceFill(['crm_stage' => 'lost'])->save();
        $frozen = $this->student([$this->social], 'Замороженный');
        CourseUser::where('user_id', $frozen->id)->update(['status' => 'suspended']);

        $this->assertSame(['Активная'], app(StudentPricing::class)->unpriced()->pluck('user.first_name')->all());
        // На своей странице цена просроченного всё равно видна и задаётся.
        $this->get(route('admin.user.show', $pastDue))->assertOk()->assertSee('value="4400"', false);
    }

    private function billing(User $user, int $interval, string $due = '2027-01-05 23:59:59', int $anchor = 5): void
    {
        CourseUser::where('user_id', $user->id)->update(['billing_interval_days' => $interval, 'expires_at' => null,
            'next_payment_due_at' => $due, 'billing_anchor_day' => $anchor]);
    }

    private function dues(User $user): array
    {
        return CourseUser::where('user_id', $user->id)->orderBy('id')->get()
            ->map(fn ($p) => $p->billing_interval_days.' '.$p->next_payment_due_at?->toDateString())->all();
    }

    /** @test */
    public function admin_switches_a_package_to_half_months_and_online_payment_extends_half_a_month()
    {
        $this->travelTo('2026-12-26 12:00:00');
        $user = $this->student([$this->social, $this->history]);
        $this->billing($user, 30);
        $ids = [$this->social->id, $this->history->id];
        $this->post(route('admin.user.tariffs.store', $user), ['amount_rub' => 3400, 'course_ids' => $ids, 'interval_days' => 14])->assertSessionHasNoErrors();
        $this->assertSame(['14 2027-01-05', '14 2027-01-05'], $this->dues($user));

        $offer = app(OnlinePayments::class)->offers($user)->sole();
        $this->assertSame(340000, $offer['amountCents']);
        $this->assertSame('2027-01-20', $offer['rows']->first()['newDueAt']->toDateString());
        $payment = OnlinePayment::create(['uuid' => (string) \Str::uuid(), 'user_id' => $user->id, 'tariff_id' => $offer['tariff_id'], 'course_ids' => $ids,
            'amount_cents' => 340000, 'interval_days' => 14, 'payer' => 'student', 'idempotence_key' => 'k', 'status' => 'pending']);
        app(OnlinePayments::class)->apply($payment, now());
        $this->assertSame(['14 2027-01-20', '14 2027-01-20'], $this->dues($user));

        // Обратно на месяц — от той же оплаченной даты.
        $this->patch(route('admin.user.tariffs.update', [$user, StudentTariff::sole()]), ['amount_rub' => 6800, 'course_ids' => $ids, 'interval_days' => 30]);
        $this->assertSame(['30 2027-01-20', '30 2027-01-20'], $this->dues($user));
        $this->assertSame('2027-02-20', app(OnlinePayments::class)->offers($user)->sole()['rows']->first()['newDueAt']->toDateString());
    }

    /** @test */
    public function monthly_price_never_buys_half_a_month_and_the_mismatch_is_listed()
    {
        $this->travelTo('2026-12-26 12:00:00');
        $user = $this->student([$this->social], 'Двухнедельный');
        app(Tariffs::class)->save($user, [$this->social->id], 480000);
        $this->billing($user, 14);
        $noPrice = $this->student([$this->social], 'Бесценный');
        $this->billing($noPrice, 14);

        foreach ([$user, $noPrice] as $u) {
            $offer = app(OnlinePayments::class)->offers($u)->sole();
            $this->assertSame(480000, $offer['amountCents']);
            $this->assertSame('2027-02-05', $offer['rows']->first()['newDueAt']->toDateString());
        }

        $this->get(route('admin.user.show', $noPrice))->assertOk()->assertSee('Проверьте цену')->assertSee('Двухнедельный')->assertSee('value="2400"', false);
        $key = $user->id.'-'.$this->social->id;
        $this->post(route('admin.user.prices.store'), ['prices' => [$key => '2400']])->assertSessionHas('success', 'Сохранено цен: 1.');
        $this->assertCount(0, app(StudentPricing::class)->wrongPeriod());
        $this->assertSame(14, StudentTariff::where('user_id', $user->id)->sole()->interval_days);
    }

    /** @test */
    public function crm_payment_for_half_a_month_pins_the_half_price()
    {
        $user = $this->student([$this->social]);
        $this->postJson(route('admin.crm.payments.store', [$user, $this->social]), [
            'amount_rub' => 2400, 'paid_at' => now()->toDateString(), 'billing_interval_days' => 14,
        ])->assertOk();
        $t = StudentTariff::where('user_id', $user->id)->sole();
        $this->assertSame([240000, 14], [$t->amount_cents, $t->interval_days]);
    }

    /** @test */
    public function student_sees_the_period_but_cannot_change_it()
    {
        $user = $this->student([$this->social]);
        $this->billing($user, 14, now()->addDays(9)->toDateTimeString());
        app(Tariffs::class)->save($user, [$this->social->id], 240000, null, null, 14);
        config(['yookassa.enabled' => true]);
        $this->actingAs($user)->get(route('student.billing.show'))->assertOk()->assertSee('за 2 недели')->assertDontSee('interval_days');
        $this->get(route('student.pay.show'))->assertOk()->assertSee('Оплата за 2 недели');
        $this->post('/student/billing/'.$this->social->id, ['interval_days' => 30])->assertStatus(404);
        $this->assertSame(14, CourseUser::where('user_id', $user->id)->sole()->billing_interval_days);
    }
}
