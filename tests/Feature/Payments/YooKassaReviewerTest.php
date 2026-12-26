<?php

namespace Tests\Feature\Payments;

use App\Models\Course;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Тестовый профиль для проверяющих ЮKassa (yookassa:reviewer). */
class YooKassaReviewerTest extends TestCase
{
    private Course $course;

    protected function setUp(): void
    {
        parent::setUp();
        config(['yookassa.enabled' => false, 'yookassa.shop_id' => null, 'yookassa.secret_key' => null]);
        $this->course = Course::create(['title' => 'Обществознание', 'description' => 'т', 'price_cents' => 100000]);
    }

    private function reviewer(): User
    {
        $this->artisan('yookassa:reviewer', ['--course' => [$this->course->id], '--password' => 'secret123'])->assertSuccessful();

        return User::where('email', config('yookassa.reviewer_login'))->firstOrFail();
    }

    private function payUrl(User $user): string
    {
        return route('student.pay.start', 't'.CourseUser::where('user_id', $user->id)->value('tariff_id'));
    }

    /** @test */
    public function reviewer_logs_in_and_sees_price_requisites_and_offer()
    {
        $this->reviewer();

        $this->post('/login', ['email' => config('yookassa.reviewer_login'), 'password' => 'secret123'])->assertRedirect('/home');
        $this->get('/home')->assertRedirect(route('student.pay.show'));
        $this->get('/student/pay')->assertOk()
            ->assertSee('Обществознание')
            ->assertSee('Оплатить 4 800')
            ->assertSee('Два курса — 6 800 ₽')
            ->assertSee('ИНН '.config('legal.inn'))
            ->assertSee(config('legal.phone'))
            ->assertSee(config('legal.email'))
            ->assertSee(route('rep.offer').'#refund')
            ->assertSee('записи уроков, конспекты')
            ->assertDontSee('пока не подключена');
    }

    /** @test */
    public function other_students_and_the_sales_demo_still_get_404()
    {
        $this->reviewer();
        $this->actingAs(User::factory()->create(['role' => User::ROLE_READER]))->get('/student/pay')->assertNotFound();

        $demo = User::factory()->create(['role' => User::ROLE_READER]);
        $demo->forceFill(['is_demo' => true])->save();
        $this->actingAs($demo)->get('/student/pay')->assertNotFound();
    }

    /** @test */
    public function pay_button_explains_itself_without_keys_and_opens_yookassa_with_them()
    {
        $user = $this->reviewer();
        $this->actingAs($user)->post($this->payUrl($user))->assertRedirect(route('student.pay.show'))->assertSessionHasErrors('pay');
        $this->assertSame(0, OnlinePayment::count());

        config(['yookassa.shop_id' => '1', 'yookassa.secret_key' => 'test_x']);
        Http::fake(['api.yookassa.ru/*' => Http::response([
            'id' => 'p1', 'status' => 'pending', 'paid' => false, 'test' => true,
            'confirmation' => ['confirmation_url' => 'https://yoomoney.ru/checkout/p1'],
        ])]);
        $this->actingAs($user)->post($this->payUrl($user))->assertRedirect('https://yoomoney.ru/checkout/p1');
    }

    /** @test */
    public function command_refuses_real_accounts_and_bad_prices_and_can_be_repeated()
    {
        $this->artisan('yookassa:reviewer', ['--course' => ['999']])->assertFailed();
        $this->artisan('yookassa:reviewer')->assertFailed();
        $this->assertSame(0, User::where('email', config('yookassa.reviewer_login'))->count());

        $user = $this->reviewer();
        $this->assertTrue($this->reviewer()->is($user));
        $this->assertSame(1, CourseUser::where('user_id', $user->id)->count());

        $user->forceFill(['is_demo' => false])->save();
        $this->artisan('yookassa:reviewer', ['--course' => [$this->course->id]])->assertFailed();
    }

    /** @test */
    public function two_courses_are_one_package_for_6800()
    {
        $second = Course::create(['title' => 'История', 'description' => 'т', 'price_cents' => 100000]);
        $this->reviewer(); // повторный запуск с другим набором меняет цену
        $this->artisan('yookassa:reviewer', ['--course' => [$this->course->id, $second->id]])->assertSuccessful();
        $user = User::where('email', config('yookassa.reviewer_login'))->firstOrFail();

        $offers = app(\App\Service\Payments\OnlinePayments::class)->offers($user);
        $this->assertCount(1, $offers);
        $this->assertSame(680000, $offers[0]['amountCents']);
        $this->assertCount(2, $offers[0]['rows']);
    }

    /** @test */
    public function ordinary_student_sees_documents_but_not_the_reviewer_price_list()
    {
        config(['yookassa.enabled' => true]);

        $this->actingAs(User::factory()->create(['role' => User::ROLE_READER]))->get('/student/pay')->assertOk()
            ->assertSee('Условия возврата')
            ->assertSee('ИНН '.config('legal.inn'))
            ->assertDontSee('Стоимость за месяц')
            ->assertDontSee('записи уроков, конспекты');
    }
}
