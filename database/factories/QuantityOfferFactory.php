<?php

namespace Database\Factories;

use App\Models\QuantityOffer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<QuantityOffer>
 */
class QuantityOfferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Achetez plus, payez moins',
            'is_active' => true,
            'applies_to_all' => false,
            'tiers' => [
                ['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 10, 'badge' => 'Le plus populaire'],
                ['quantity' => 3, 'type' => QuantityOffer::PERCENT, 'value' => 15, 'badge' => 'Meilleure offre'],
            ],
        ];
    }

    /**
     * Offer on every product sold by the piece.
     */
    public function forAllProducts(): static
    {
        return $this->state(fn (array $attributes) => ['applies_to_all' => true]);
    }
}
