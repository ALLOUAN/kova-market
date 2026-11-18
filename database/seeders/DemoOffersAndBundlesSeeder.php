<?php

namespace Database\Seeders;

use App\Enums\SaleUnit;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Catalog\StockManager;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Local demo of "Offres et bundles": quantity offers on the best sellers and on the whole shop, and a few bundles made
 * of products of the same category at a reduced price. Built from the products already in the catalogue; run again,
 * it updates what it made instead of adding more.
 */
class DemoOffersAndBundlesSeeder extends Seeder
{
    /** A bundle costs this share of its products bought one by one. */
    private const BUNDLE_PRICE_RATE = 0.85;

    public function run(): void
    {
        $products = Product::query()
            ->where('is_active', true)
            ->where('is_bundle', false)
            ->where('sale_unit', SaleUnit::Piece)
            ->where('stock', '>', 0)
            ->whereNotNull('category_id')
            ->with('defaultVariant')
            ->orderByDesc('sold_count')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $product) => $product->defaultVariant !== null)
            ->values();

        if ($products->count() < 2) {
            $this->command?->warn('Pas assez de produits en ligne : lancez d’abord le catalogue (CatalogSeeder).');

            return;
        }

        $this->quantityOffers($products);
        $bundles = $this->bundles($products);

        $this->command?->info('Offres et bundles : 3 offres de quantité, '.$bundles.' bundle(s).');
    }

    /**
     * @param  Collection<int, Product>  $products
     */
    private function quantityOffers(Collection $products): void
    {
        // The best sellers: the classic "2 = −10 %, 3 = −15 %".
        $this->offer('Achetez plus, payez moins', false, [
            ['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 10, 'badge' => 'Le plus populaire'],
            ['quantity' => 3, 'type' => QuantityOffer::PERCENT, 'value' => 15, 'badge' => 'Meilleure offre'],
        ])->products()->sync($products->take(6)->modelKeys());

        // Cheaper articles: an amount off each one, from 2.
        $cheap = $products->sortBy('price')->take(4);
        $this->offer('Lot malin', false, [
            ['quantity' => 2, 'type' => QuantityOffer::AMOUNT, 'value' => $this->amountOff((int) $cheap->min('price')), 'badge' => null],
            ['quantity' => 4, 'type' => QuantityOffer::AMOUNT, 'value' => $this->amountOff((int) $cheap->min('price')) * 2, 'badge' => 'Le meilleur prix'],
        ])->products()->sync($cheap->modelKeys());

        // Every other product sold by the piece.
        $this->offer('Offre famille', true, [
            ['quantity' => 3, 'type' => QuantityOffer::PERCENT, 'value' => 5, 'badge' => null],
            ['quantity' => 5, 'type' => QuantityOffer::PERCENT, 'value' => 8, 'badge' => 'Spécial famille'],
        ]);
    }

    /**
     * @param  list<array{quantity: int, type: string, value: int, badge: ?string}>  $tiers
     */
    private function offer(string $name, bool $forAll, array $tiers): QuantityOffer
    {
        return QuantityOffer::updateOrCreate(['name' => $name], ['is_active' => true, 'applies_to_all' => $forAll, 'tiers' => $tiers, 'starts_at' => null, 'ends_at' => null]);
    }

    /** About 10 % of the cheapest price, rounded to 100 FCFA, at least 100. */
    private function amountOff(int $price): int
    {
        return max(100, (int) (round($price * 0.10 / 100) * 100));
    }

    /**
     * Up to 3 bundles of 2 or 3 products taken from the same category.
     *
     * @param  Collection<int, Product>  $products
     */
    private function bundles(Collection $products): int
    {
        $stock = app(StockManager::class);
        $made = 0;

        foreach ($products->groupBy('category_id')->filter(fn ($group) => $group->count() >= 2)->take(3) as $group) {
            $components = $group->take(3)->values();
            $regular = (int) $components->sum(fn (Product $product) => $product->defaultVariant->currentPrice());
            $name = 'Pack '.$components->pluck('name')->map(fn (string $name) => Str::limit($name, 22, ''))->join(' + ');
            $slug = 'pack-'.Str::slug($components->pluck('id')->join('-').'-'.$components->first()->name);

            $pack = Product::updateOrCreate(['slug' => $slug], [
                'name' => Str::limit($name, 120, ''),
                'category_id' => $components->first()->category_id,
                'description' => '<p>Ces produits achetés ensemble, à prix réduit : '.e($components->pluck('name')->join(', ')).'.</p>',
                'image' => $components->first()->image,
                'hover_image' => $components->get(1)?->image,
                'price' => (int) (round($regular * self::BUNDLE_PRICE_RATE / 100) * 100),
                'compare_at_price' => $regular,
                'is_active' => true,
                'is_bundle' => true,
                'stock' => 0,
            ]);

            $pack->bundleItems()->delete();
            $components->each(fn (Product $product, int $position) => $pack->bundleItems()->create([
                'product_variant_id' => $product->defaultVariant->id,
                'quantity' => 1,
                'position' => $position,
            ]));

            if ($pack->variants()->doesntExist()) {
                $stock->createDefaultVariant($pack, 'PACK-'.str_pad((string) $pack->getKey(), 6, '0', STR_PAD_LEFT));
            } else {
                $pack->variants()->first()->update(['price' => $pack->price, 'compare_at_price' => $pack->compare_at_price]);
            }

            $stock->refreshPack($pack->fresh());
            $made++;
        }

        return $made;
    }
}
