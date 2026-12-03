<?php

namespace Tests\Feature\Student;

use App\Models\User;
use Tests\TestCase;

/**
 * Профессия акулы после «Акулы-выпускника» (config('fish.career_level')):
 * первый выбор бесплатный, смена — за config('fish.career_change_price'),
 * до выпускника выбрать нельзя. С 6 уровня название идёт от профессии.
 */
class FishCareerTest extends TestCase
{
    private function student(int $balance, int $level): User
    {
        $levels = config('fish.levels');

        return User::factory()->create([
            'role' => User::ROLE_READER,
            'fish_corm_balance' => $balance,
            'fish_total_fed' => $level > 1 ? $levels[$level - 2] : 0,
        ]);
    }

    public function test_career_cannot_be_chosen_before_graduation(): void
    {
        $user = $this->student(100, 4);

        $this->actingAs($user)->post(route('student.fish.career'), ['career' => 'law'])
            ->assertSessionHasErrors('career');

        $this->assertNull($user->fresh()->fish_career);
    }

    public function test_first_choice_is_free(): void
    {
        $user = $this->student(10, 5);

        $this->actingAs($user)->post(route('student.fish.career'), ['career' => 'business'])
            ->assertSessionHasNoErrors();

        $this->assertSame('business', $user->fresh()->fish_career);
        $this->assertSame(10, (int) $user->fresh()->fish_corm_balance);
    }

    public function test_change_costs_corm_and_keeps_level(): void
    {
        $price = (int) config('fish.career_change_price');
        $user = $this->student($price + 5, 6);
        $user->forceFill(['fish_career' => 'business'])->save();
        $fed = (int) $user->fish_total_fed;

        $this->actingAs($user)->post(route('student.fish.career'), ['career' => 'law'])
            ->assertSessionHasNoErrors();

        $fresh = $user->fresh();
        $this->assertSame('law', $fresh->fish_career);
        $this->assertSame(5, (int) $fresh->fish_corm_balance);
        $this->assertSame($fed, (int) $fresh->fish_total_fed);
        $this->assertSame('Акула-полицейский', app(\App\Service\FishFoodService::class)->levelName(6, $fresh->fish_career));
    }

    public function test_graduate_sees_choice_on_dashboard_and_in_profile(): void
    {
        $user = $this->student(0, 5);

        $this->actingAs($user)->get(route('student.dashboard'))
            ->assertOk()
            ->assertSee('id="fish-career-modal"', false)
            ->assertSee('Выбрать профессию');

        $this->actingAs($user)->get(route('student.profile.show'))
            ->assertOk()
            ->assertSee('Профессия');
    }

    public function test_change_without_enough_corm_is_refused(): void
    {
        $user = $this->student(1, 6);
        $user->forceFill(['fish_career' => 'power'])->save();

        $this->actingAs($user)->post(route('student.fish.career'), ['career' => 'law'])
            ->assertSessionHasErrors('career');

        $this->assertSame('power', $user->fresh()->fish_career);
        $this->assertSame(1, (int) $user->fresh()->fish_corm_balance);
    }
}
