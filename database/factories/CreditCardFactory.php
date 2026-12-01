<?php

namespace Database\Factories;

use App\Models\CreditCard;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CreditCard>
 */
class CreditCardFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => \App\Models\User::factory(),
            'institution_id' => fn (array $attrs) => \App\Models\Institution::factory()->create(['user_id' => $attrs['user_id']])->id,
            'name' => fake()->words(2, true),
            'payment_account_id' => null,
            'credit_limit' => fake()->randomFloat(2, 1000, 10000),
            'closing_day' => fake()->numberBetween(1, 28),
            'due_day' => fake()->numberBetween(1, 28),
        ];
    }
}
