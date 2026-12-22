<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

/**
 * Неготовые разделы (config/features.php, YOOKASSA_ENABLED) выключены — на их
 * страницы не попасть даже админу, ссылок на них нет.
 */
class FeatureFlagsTest extends TestCase
{
    public function test_switched_off_sections_are_unreachable(): void
    {
        config(['features.maps' => false, 'features.library' => false, 'features.parent_page' => false, 'yookassa.enabled' => false]);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'email_verified_at' => now()]);
        $admin->forceFill(['parent_token' => str_repeat('a', 48)])->save();

        $this->actingAs($admin);
        foreach (['/student/maps', '/student/library', '/student/pay', '/admin/payments/online', '/p/'.str_repeat('a', 48)] as $url) {
            $this->get($url)->assertNotFound();
        }
        $this->post('/api/yookassa/webhook')->assertNotFound();

        $gym = $this->get(route('student.trainers.index'))->assertOk();
        $gym->assertDontSee(route('student.library.index'))->assertDontSee('/student/maps');
        $this->get(route('admin.user.show', $admin))->assertOk()
            ->assertDontSee('Ссылка для родителя')->assertDontSee('Онлайн-оплаты');
    }
}
