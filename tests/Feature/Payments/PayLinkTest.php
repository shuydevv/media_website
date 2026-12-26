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
            ->assertSee('Обществознание')->assertSee('4 800,00')->assertSee('доступ откроется сразу после оплаты')->assertDontSee('оплачено до')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Http::fake([
            'api.yookassa.ru/v3/payments' => Http::response(['id' => 'p1', 'status' => 'pending', 'paid' => false,
                'confirmation' => ['type' => 'redirect', 'confirmation_url' => 'https://yoomoney.ru/p1']]),
            'api.yookassa.ru/v3/payments/p1' => Http::response(['id' => 'p1', 'status' => 'succeeded', 'paid' => true,
                'amount' => ['value' => '4800.00', 'currency' => 'RUB'], 'captured_at' => now()->toIso8601String()]),
        ]);
        $this->post($url.'/t'.CourseUser::where('user_id', $user->id)->sole()->tariff_id)->assertRedirect('https://yoomoney.ru/p1');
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
}
