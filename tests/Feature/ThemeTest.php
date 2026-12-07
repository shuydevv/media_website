<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Theme;
use Tests\TestCase;

class ThemeTest extends TestCase
{
    public function test_choice_is_saved_and_auto_stored_as_null(): void
    {
        config(['theme.rollout' => 'all']);
        $user = User::factory()->create(['role' => User::ROLE_READER]);

        $this->actingAs($user)->postJson(route('theme.update'), ['theme' => 'dark'])->assertNoContent();
        $this->assertSame('dark', $user->fresh()->theme);

        $this->actingAs($user)->postJson(route('theme.update'), ['theme' => 'auto'])->assertNoContent();
        $this->assertNull($user->fresh()->theme);
        $this->assertSame('auto', Theme::for($user->fresh()));
    }

    public function test_rollout_limits_who_gets_the_theme(): void
    {
        $student = User::factory()->create(['role' => User::ROLE_READER, 'theme' => 'dark']);
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN, 'theme' => 'dark']);

        config(['theme.rollout' => 'off']);
        $this->assertSame('light', Theme::for($admin));

        config(['theme.rollout' => 'admins']);
        $this->assertSame('dark', Theme::for($admin));
        $this->assertSame('light', Theme::for($student));
        $this->actingAs($student)->postJson(route('theme.update'), ['theme' => 'dark'])->assertForbidden();

        $this->actingAs($admin)->postJson(route('theme.update'), ['theme' => 'neon'])->assertUnprocessable();
    }

    public function test_admin_impersonating_student_sees_theme_without_changing_student_choice(): void
    {
        config(['theme.rollout' => 'admins']);
        $student = User::factory()->create(['role' => User::ROLE_READER, 'theme' => null]);

        $this->actingAs($student)->withSession(['impersonator_id' => 1])
            ->postJson(route('theme.update'), ['theme' => 'dark'])->assertNoContent();

        $this->assertNull($student->fresh()->theme);
        $this->assertSame('dark', Theme::for($student->fresh()));
    }
}
