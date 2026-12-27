<?php

namespace Database\Factories;

use App\Models\Promo;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Promo>
 */
class PromoFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->bothify('PROMO###??')),
            'title' => fake()->sentence(3),
            'description' => fake()->sentence(10),
            'discount_type' => 'fixed',
            'discount_value' => 20000,
            'max_discount' => null,
            'min_transaction' => 100000,
            'applicable_route' => null,
            'source' => 'claim_promo',
            'show_on_home' => false,
            'usage_limit' => null,
            'used_count' => 0,
            'valid_days' => 30,
            'valid_from' => now()->subDay(),
            'valid_until' => now()->addMonths(3),
            'is_active' => true,
        ];
    }

    public function percent(float $percent = 25, ?float $maxDiscount = 50000): static
    {
        return $this->state(fn (): array => [
            'discount_type' => 'percent',
            'discount_value' => $percent,
            'max_discount' => $maxDiscount,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }

    public function onHome(): static
    {
        return $this->state(fn (): array => [
            'show_on_home' => true,
        ]);
    }
}
