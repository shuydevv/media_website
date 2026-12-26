<?php

namespace Tests\Feature\Payments;

use App\Jobs\Payments\AnnounceOnlinePayment;
use App\Models\Course;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Личная ссылка на оплату без входа: от создания ученика до продления. */
class PayLinkTest extends TestCase
{
    private User $admin;

    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Bus::fake([AnnounceOnlinePayment::class]);
        config(['yookassa.enabled' => true, 'yookassa.shop_id' => '1', 'yookassa.secret_key' => 'x', 'yookassa.webhook_check_ip' => false, 'features.parent_page' => false]);
        $this->admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $this->course = Course::create(['title' => 'Обществознание', 'description' => 'т', 'price_cents' => 480000]);
    }

    private function newStudent(): User
    {
        $this->actingAs($this->admin)->post(route('admin.user.store'), [
            'first_name' => 'Маша', 'last_name' => 'Секретова', 'name' => '', 'email' => 'masha@example.com', 'role' => User::ROLE_READER,
            'course_ids' => [$this->course->id], 'access_until' => [$this->course->id => now()->toDateString()], 'skip_invite' => 1,
        ])->assertSessionHasNoErrors();

        return User::where('email', 'masha@example.com')->sole();
    }

    /** @test */
    public function new_student_pays_by_link_without_login_and_gets_one_month()
    {
        $this->travelTo('2026-12-26 12:00:00');
        $user = $this->newStudent();
        $this->get(route('admin.user.edit', $user))->assertOk()->assertSee('Ссылка на оплату')->assertSee(route('pay.link', $user->fresh()->pay_token));
        $url = route('pay.link', $user->fresh()->pay_token);
        auth()->logout();

        // На следующий день доступ уже заморожен — платить всё равно можно.
        $this->travelTo('2026-12-27 12:00:00');
        $this->artisan('enrollments:expire');
        $this->assertSame('suspended', CourseUser::where('user_id', $user->id)->sole()->status);
        $this->get($url)->assertOk()->assertSee('Маша')->assertDontSee('Секретова')->assertDontSee('masha@example.com')
            ->assertSee('Обществознание')->assertSee('4 800,00')->assertSee('доступ откроется сразу после оплаты')->assertDontSee('оплачено до')->assertSee('через СБП')->assertSee('банковской картой')->assertDontSee('T-Pay')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Http::fake([
            'api.yookassa.ru/v3/payments' => Http::response(['id' => 'p1', 'status' => 'pending', 'paid' => false,
                'confirmation' => ['type' => 'redirect', 'confirmation_url' => 'https://yoomoney.ru/p1']]),
            'api.yookassa.ru/v3/payments/p1' => Http::response(['id' => 'p1', 'status' => 'succeeded', 'paid' => true, 'payment_method' => ['type' => 'sbp'],
                'amount' => ['value' => '4800.00', 'currency' => 'RUB'], 'captured_at' => now()->toIso8601String()]),
        ]);
        $this->post($url.'/t'.CourseUser::where('user_id', $user->id)->sole()->tariff_id, ['method' => 'sbp'])->assertRedirect('https://yoomoney.ru/p1');
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r['payment_method_data'] === ['type' => 'sbp']);
        $this->get('/pay/return/'.OnlinePayment::sole()->uuid)->assertOk()->assertSee('Оплата прошла')->assertSee($url);

        $pivot = CourseUser::where('user_id', $user->id)->sole();
        $this->assertSame(['active', '2027-01-26'], [$pivot->status, $pivot->next_payment_due_at->toDateString()]);
        $this->assertStringContainsString('платил по ссылке', Payment::sole()->note);
    }

    /** @test */
    public function link_can_be_replaced_and_is_closed_when_payments_are_off()
    {
        $user = $this->newStudent();
        $this->get(route('admin.user.show', $user))->assertOk()->assertSee('Ссылка на оплату')->assertDontSee('Ссылка для родителя');
        $old = $user->fresh()->pay_token;
        $this->get(route('admin.user.show', $user));
        $this->assertSame($old, $user->fresh()->pay_token);

        $this->post(route('admin.user.pay-link.store', $user))->assertRedirect();
        $this->get(route('pay.link', $old))->assertNotFound();
        $this->get(route('pay.link', $user->fresh()->pay_token))->assertOk();

        config(['yookassa.enabled' => false]);
        $this->get(route('pay.link', $user->fresh()->pay_token))->assertNotFound();
        $this->get(route('admin.user.show', $user))->assertOk()->assertDontSee('Ссылка на оплату');
        $this->get(route('admin.user.edit', $user))->assertOk()->assertDontSee('Ссылка на оплату');
    }

    /** @test */
    public function sbp_payment_gives_corm_once()
    {
        $user = $this->newStudent();
        $url = \App\Service\Payments\PayLink::url($user->fresh());
        $this->get($url)->assertOk()->assertDontSee('за оплату');
        Http::fake([
            'api.yookassa.ru/v3/payments/p1' => Http::response(['id' => 'p1', 'status' => 'succeeded', 'paid' => true, 'payment_method' => ['type' => 'sbp'],
                'amount' => ['value' => '4800.00', 'currency' => 'RUB']]),
            'api.yookassa.ru/v3/payments' => Http::response(['id' => 'p1', 'status' => 'pending', 'confirmation' => ['confirmation_url' => 'https://yoomoney.ru/p1']]),
        ]);

        // Нажали «картой», а на странице ЮKassa заплатили через СБП — корм есть.
        $this->post($url.'/t'.CourseUser::where('user_id', $user->id)->sole()->tariff_id, ['method' => 'bank_card']);
        $payment = OnlinePayment::where('provider_payment_id', 'p1')->sole();
        $this->get('/pay/return/'.$payment->uuid)->assertOk()->assertSee('Оплата прошла')->assertDontSee('корма');
        $this->get('/pay/return/'.$payment->uuid)->assertOk();
        app(\App\Service\Payments\OnlinePayments::class)->apply($payment->fresh(), now());
        $this->assertSame(5, (int) $user->fresh()->fish_corm_balance);
    }

    /** @test */
    public function actual_method_wins_and_a_rejected_method_opens_the_common_page()
    {
        $user = $this->newStudent();
        $url = \App\Service\Payments\PayLink::url($user->fresh()).'/t'.CourseUser::where('user_id', $user->id)->sole()->tariff_id;
        Http::fake([
            'api.yookassa.ru/v3/payments/p2' => Http::response(['id' => 'p2', 'status' => 'succeeded', 'paid' => true, 'payment_method' => ['type' => 'bank_card'],
                'amount' => ['value' => '4800.00', 'currency' => 'RUB']]),
            'api.yookassa.ru/v3/payments' => Http::sequence()
                ->push(['type' => 'error', 'code' => 'invalid_request', 'description' => 'Payment method is not available'], 400)
                ->push(['id' => 'p2', 'status' => 'pending', 'confirmation' => ['confirmation_url' => 'https://yoomoney.ru/p2']])
                ->push(['id' => 'p3', 'status' => 'pending', 'confirmation' => ['confirmation_url' => 'https://yoomoney.ru/p3']]),
        ]);

        $this->post($url, ['method' => 'bank_card'])->assertRedirect('https://yoomoney.ru/p2');
        [$first, $second] = Http::recorded()->map(fn ($pair) => $pair[0])->all();
        $this->assertSame('bank_card', $first['payment_method_data']['type']);
        $this->assertArrayNotHasKey('payment_method_data', $second->data());
        $this->assertNotSame($first->header('Idempotence-Key'), $second->header('Idempotence-Key'));

        // Чужое значение из формы не уходит в API; другой способ — новый платёж.
        $this->post($url, ['method' => 'evil'])->assertRedirect('https://yoomoney.ru/p2');
        $this->post($url, ['method' => 'sbp'])->assertRedirect('https://yoomoney.ru/p3');

        $payment = OnlinePayment::where('provider_payment_id', 'p2')->sole();
        $this->get('/pay/return/'.$payment->uuid)->assertOk();
        $this->assertSame('Карта', $payment->fresh()->methodLabel());
        $this->assertSame(0, (int) $user->fresh()->fish_corm_balance);
        $this->actingAs($this->admin)->get(route('admin.payments.online'))->assertOk()->assertSee('Карта');
    }
}
