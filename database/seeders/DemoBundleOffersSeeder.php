<?php

namespace Database\Seeders;

use App\Enums\SaleUnit;
use App\Models\BundleOffer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

/**
 * Local demo of "Offres et bundles › Bundles" (as in EasySell): three bundles of products of the catalogue, in
 * different designs, one of them also in the home page carousel. Built from the products on sale; run again, it
 * updates what it made instead of adding more.
 */
class DemoBundleOffersSeeder extends Seeder
{
    public function run(): void
    {
        $products = Product::query()
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->where('sale_unit', SaleUnit::Piece)
            ->where('stock', '>=', 5)
            ->whereNotNull('image')
            ->whereHas('variants')
            ->orderByDesc('sold_count')
            ->orderBy('id')
            ->get();

        if ($products->count() < 2) {
            $this->command?->warn('Pas assez de produits en stock : lancez d’abord le catalogue (CatalogSeeder).');

            return;
        }

        $bundles = [
            [
                'name' => 'Duo best-sellers',
                'products' => $this->pick($products, 0, [1, 1]),
                'attributes' => [
                    'discount_type' => BundleOffer::PERCENT, 'discount_value' => 15,
                    'title' => 'Le duo gagnant', 'subtitle' => 'Économisez {discount}', 'tag' => 'LE PLUS POPULAIRE',
                    'layout' => 'cards', 'color' => 'orange', 'radius' => 14,
                    'placements' => [BundleOffer::PLACEMENT_PRODUCT, BundleOffer::PLACEMENT_HOME],
                ],
            ],
            [
                'name' => 'Pack famille',
                'products' => $this->pick($products, 2, [2, 1]),
                'attributes' => [
                    'discount_type' => BundleOffer::PERCENT, 'discount_value' => 20,
                    'title' => 'Le pack famille', 'subtitle' => '{discount} sur l’ensemble', 'tag' => 'MEILLEURE OFFRE',
                    'layout' => 'cards', 'color' => 'navy', 'radius' => 18,
                    'placements' => [BundleOffer::PLACEMENT_PRODUCT],
                ],
            ],
            [
                'name' => 'Trio malin',
                'products' => $this->pick($products, 4, [1, 1, 1]),
                'attributes' => [
                    'discount_type' => BundleOffer::AMOUNT, 'discount_value' => $this->amountOff($products, 4, 3),
                    'title' => 'Le trio malin', 'subtitle' => 'Économisez {discount}', 'tag' => 'NOUVEAU',
                    'layout' => 'rows', 'color' => 'green', 'radius' => 10,
                    'placements' => [BundleOffer::PLACEMENT_PRODUCT],
                ],
            ],
        ];

        $made = 0;

        foreach ($bundles as $bundle) {
            if (count($bundle['products']) < 2) {
                continue;
            }

            $offer = BundleOffer::updateOrCreate(['name' => $bundle['name']], [
                'is_active' => true,
                'standard_label' => 'Prix normal',
                'hide_compare_price' => false,
                'selected_by_default' => true,
                'split_discount' => true,
                'disable_variants' => false,
                ...$bundle['attributes'],
            ]);

            $offer->items()->delete();
            foreach ($bundle['products'] as $position => [$product, $quantity]) {
                $offer->items()->create(['product_id' => $product->id, 'quantity' => $quantity, 'position' => $position]);
            }

            $made++;
        }

        $this->command?->info("Bundles : {$made} bundle(s) créé(s) ou mis à jour.");
    }

    /**
     * Products from this rank of the list (starting again at the top when the catalogue is short), with their
     * quantities in the bundle.
     *
     * @param  Collection<int, Product>  $products
     * @param  list<int>  $quantities
     * @return list<array{0: Product, 1: int}>
     */
    private function pick(Collection $products, int $from, array $quantities): array
    {
        $picked = [];

        foreach ($quantities as $i => $quantity) {
            $product = $products[($from + $i) % $products->count()];

            if (! collect($picked)->contains(fn (array $line) => $line[0]->is($product))) {
                $picked[] = [$product, $quantity];
            }
        }

        return $picked;
    }

    /**
     * About 10 % of the bundle's regular price, rounded to 500 FCFA, at least 500.
     *
     * @param  Collection<int, Product>  $products
     */
    private function amountOff(Collection $products, int $from, int $count): int
    {
        $regular = collect(range(0, $count - 1))->sum(fn (int $i) => (int) $products[($from + $i) % $products->count()]->price);

        return max(500, (int) (round($regular * 0.10 / 500) * 500));
    }
}
