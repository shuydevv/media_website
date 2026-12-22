<?php

namespace Tests\Feature\Payments;

use App\Jobs\Payments\AnnounceOnlinePayment;
use App\Models\Course;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\Payment;
use App\Models\User;
use App\Service\BillingService;
use App\Service\Payments\OnlinePayments;
use App\Service\Payments\Tariffs;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Онлайн-оплата ЮKassa и страница родителя. API ЮKassa подменён Http::fake.
 */
class OnlinePaymentsTest extends TestCase
{
    private User $student;

    private Course $social;

    private Course $history;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Bus::fake([AnnounceOnlinePayment::class]);
        config([
            'yookassa.enabled' => true,
            'yookassa.shop_id' => '123',
            'yookassa.secret_key' => 'test_secret',
            'yookassa.webhook_check_ip' => false,
        ]);

        $this->student = User::factory()->create(['role' => User::ROLE_READER, 'first_name' => 'Маша']);
        $this->social = Course::create(['title' => 'Обществознание', 'description' => 'т', 'price_cents' => 440000]);
        $this->history = Course::create(['title' => 'История', 'description' => 'т', 'price_cents' => 440000]);

        // Пакетная оплата в CRM: оба курса — одним моментом (Crm\Payment\StoreController).
        $billing = app(BillingService::class);
        $paidAt = now()->subDays(20)->setTime(12, 0);
        $billing->recordPayment($this->student, $this->social, 640000, 'manual', ['paid_at' => $paidAt, 'note' => 'CRM: «Оплатил» — пакет']);
        $billing->recordPayment($this->student, $this->history, 0, 'manual', ['paid_at' => $paidAt, 'note' => 'CRM: пакет — оплата за оба курса записана на «Обществознание»']);
    }

    private function fakeApi(string $status = 'succeeded', string $value = '6400.00'): void
    {
        Http::fake([
            'api.yookassa.ru/v3/payments' => Http::response([
                'id' => 'pay-1', 'status' => 'pending', 'paid' => false, 'test' => true,
                'amount' => ['value' => $value, 'currency' => 'RUB'],
                'confirmation' => ['type' => 'redirect', 'confirmation_url' => 'https://yoomoney.ru/checkout/pay-1'],
            ]),
            'api.yookassa.ru/v3/payments/pay-1' => Http::response([
                'id' => 'pay-1', 'status' => $status, 'paid' => $status === 'succeeded', 'test' => true,
                'amount' => ['value' => $value, 'currency' => 'RUB'],
                'captured_at' => now()->toIso8601String(),
            ]),
        ]);
    }

    private function packageTariff(): void
    {
        app(Tariffs::class)->save($this->student, [$this->social->id, $this->history->id], 640000);
    }

    /** @test */
    public function suggestion_from_last_payment_recognises_the_package()
    {
        $s = app(Tariffs::class)->suggestions($this->student);

        $this->assertCount(1, $s);
        $this->assertSame(640000, $s[0]['amountCents']);
        $this->assertEqualsCanonicalizing([$this->social->id, $this->history->id], $s[0]['course_ids']);
    }

    /** @test */
    public function parent_pays_package_and_both_courses_are_extended_once()
    {
        $this->packageTariff();
        $this->fakeApi();
        $dueBefore = CourseUser::where('course_id', $this->history->id)->first()->next_payment_due_at;
        $key = app(OnlinePayments::class)->offers($this->student)->first()['key'];

        $this->student->forceFill(['parent_token' => str_repeat('a', 48)])->save();
        $this->post('/p/'.str_repeat('a', 48).'/pay/'.$key)
            ->assertRedirect('https://yoomoney.ru/checkout/pay-1');

        $payment = OnlinePayment::firstOrFail();
        $this->assertSame(OnlinePayment::PAYER_PARENT, $payment->payer);
        $this->assertSame(640000, $payment->amount_cents);

        // webhook дважды + возврат со страницы оплаты — доступ продлевается один раз
        $body = ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => 'pay-1']];
        $this->postJson('/api/yookassa/webhook', $body)->assertOk();
        $this->postJson('/api/yookassa/webhook', $body)->assertOk();
        $this->get('/pay/return/'.$payment->uuid)->assertOk()->assertSee('Оплата прошла');

        $online = Payment::where('method', 'yookassa')->get();
        $this->assertCount(2, $online);
        $this->assertSame(640000, (int) $online->sum('amount_cents'));
        $this->assertTrue(CourseUser::where('course_id', $this->history->id)->first()->next_payment_due_at->gt($dueBefore));
        $this->assertNotNull($payment->fresh()->applied_at);
        Bus::assertDispatchedTimes(AnnounceOnlinePayment::class, 1);
    }

    /** @test */
    public function amount_mismatch_does_not_extend_access()
    {
        $this->packageTariff();
        $this->fakeApi('succeeded', '1.00');
        $key = app(OnlinePayments::class)->offers($this->student)->first()['key'];

        $this->actingAs($this->student)->post('/student/pay/'.$key)->assertRedirect();
        $this->postJson('/api/yookassa/webhook', ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => 'pay-1']])->assertOk();

        $this->assertSame(0, Payment::where('method', 'yookassa')->count());
        $this->assertSame(OnlinePayment::STATUS_ERROR, OnlinePayment::first()->status);
    }

    /** @test */
    public function canceled_payment_is_marked_and_nothing_is_recorded()
    {
        $this->fakeApi('canceled');
        $key = app(OnlinePayments::class)->offers($this->student)->first()['key'];

        $this->actingAs($this->student)->post('/student/pay/'.$key);
        $payment = OnlinePayment::firstOrFail();
        $this->get('/pay/return/'.$payment->uuid)->assertOk()->assertSee('Оплата не прошла');

        $this->assertSame(OnlinePayment::STATUS_CANCELED, $payment->fresh()->status);
        $this->assertSame(0, Payment::where('method', 'yookassa')->count());
    }

    /** @test */
    public function amount_comes_from_the_server_not_from_the_form()
    {
        $this->fakeApi();
        // без тарифа — каждый курс по своей цене
        $this->actingAs($this->student)->post('/student/pay/c'.$this->social->id, ['amount' => 1]);

        $this->assertSame(440000, OnlinePayment::firstOrFail()->amount_cents);
        Http::assertSent(fn ($r) => $r->url() === 'https://api.yookassa.ru/v3/payments'
            && $r['amount']['value'] === '4400.00'
            && $r->hasHeader('Idempotence-Key'));
    }

    /** @test */
    public function parent_page_opens_by_token_only()
    {
        $this->get('/p/'.str_repeat('b', 48))->assertNotFound();

        $this->student->forceFill(['parent_token' => str_repeat('b', 48)])->save();
        $this->get('/p/'.str_repeat('b', 48))
            ->assertOk()
            ->assertSee('Маша')
            ->assertSee('Доступ открыт')
            ->assertSee('Обществознание')
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        // новая ссылка от админа отключает старую
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
        $this->actingAs($admin)->post(route('admin.user.parent-link.store', $this->student))->assertRedirect();
        auth()->logout();
        $this->get('/p/'.str_repeat('b', 48))->assertNotFound();
        $this->get('/p/'.$this->student->fresh()->parent_token)->assertOk();
    }

    /** @test */
    public function webhook_from_foreign_ip_is_rejected()
    {
        config(['yookassa.webhook_check_ip' => true]);

        $this->postJson('/api/yookassa/webhook', ['type' => 'notification', 'event' => 'payment.succeeded', 'object' => ['id' => 'x']])
            ->assertForbidden();
    }
}
