<?php

namespace Database\Factories;

use App\Models\BundleOffer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BundleOffer>
 */
class BundleOfferFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Bundle '.fake()->words(2, true),
            'is_active' => true,
            'discount_type' => BundleOffer::PERCENT,
            'discount_value' => 25,
            'title' => 'Le bundle complet',
            'subtitle' => 'Économisez {discount}',
            'tag' => 'LE PLUS POPULAIRE',
            'standard_label' => 'Prix normal',
            'selected_by_default' => true,
            'split_discount' => true,
            'placements' => [BundleOffer::PLACEMENT_PRODUCT],
        ];
    }

    /**
     * Its products with their quantities: [[Product, quantity], …].
     *
     * @param  list<array{0: Product, 1: int}>  $products
     */
    public function withProducts(array $products): static
    {
        return $this->afterCreating(function (BundleOffer $bundle) use ($products): void {
            foreach ($products as $position => [$product, $quantity]) {
                $bundle->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'position' => $position]);
            }
        });
    }
}
