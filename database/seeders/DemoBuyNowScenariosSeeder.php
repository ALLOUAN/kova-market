<?php

namespace Database\Seeders;

use App\Models\BundleOffer;
use App\Models\Category;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Catalog\StockManager;
use App\Services\Catalog\VariantGenerator;
use Illuminate\Database\Seeder;

/**
 * One product per case of « Acheter maintenant » (ProductOffers::goesThroughCart), in the category « Démo : parcours
 * d’achat », to try every path by hand or in the browser tests:
 *  - « Acheter » on a card goes straight to the order form: a plain product (no offer, no promotion, no variant), and one
 *    with free delivery;
 *  - it opens the product page first, to choose: a product on promotion, one with sizes, a pack, one with a quantity
 *    offer, one in a bundle. From the product page, « Acheter maintenant » always goes straight to the order form.
 * Run again, it updates what it made instead of adding more. Demo data: not for the live shop.
 */
class DemoBuyNowScenariosSeeder extends Seeder
{
    public const CATEGORY = 'demo-parcours-achat';

    /** Slug => where « Acheter » on its card leads: the order form, or the product page (to choose first). */
    public const EXPECTED = [
        'demo-achat-produit-simple' => 'commande',
        'demo-achat-livraison-gratuite' => 'commande',
        'demo-achat-en-promotion' => 'produit',
        'demo-achat-t-shirt-tailles' => 'produit',
        'demo-achat-pack-duo' => 'produit',
        'demo-achat-offre-quantite' => 'produit',
        'demo-achat-bundle-casque' => 'produit',
    ];

    private const IMAGE = 'assets/images/product-img/electronics/electronics-bg-trans-10-a-1.webp';

    public function run(): void
    {
        $category = Category::updateOrCreate(
            ['slug' => self::CATEGORY],
            ['name' => 'Démo : parcours d’achat', 'is_visible' => true, 'position' => 99],
        );
        $stock = app(StockManager::class);

        // Straight to the order form.
        $this->product($category, 'demo-achat-produit-simple', 'Démo · Produit simple', 10000);
        $this->product($category, 'demo-achat-livraison-gratuite', 'Démo · Livraison gratuite', 12000, ['free_shipping' => true]);

        // Through the cart: a promotion (crossed-out price running).
        $onSale = $this->product($category, 'demo-achat-en-promotion', 'Démo · En promotion', 8000);
        $onSale->defaultVariant->update(['compare_at_price' => 10000, 'sale_starts_at' => null, 'sale_ends_at' => null]);
        $onSale->refresh()->syncFromVariants();

        // Through the cart: sizes.
        $shirt = $this->product($category, 'demo-achat-t-shirt-tailles', 'Démo · T-shirt (tailles)', 7000);
        if ($shirt->variants()->count() < 2) {
            app(VariantGenerator::class)->generate($shirt, [['name' => 'Taille', 'values' => ['S', 'M', 'L']]], 7000, 20, replaceSingle: true);
        }

        // Through the cart: a pack of two products (sold as one).
        $partA = $this->product($category, 'demo-achat-pack-piece-a', 'Démo · Pièce A du pack', 6000);
        $partB = $this->product($category, 'demo-achat-pack-piece-b', 'Démo · Pièce B du pack', 4000);
        $pack = $this->product($category, 'demo-achat-pack-duo', 'Démo · Pack duo (A + B)', 9000, ['is_bundle' => true, 'stock' => 0]);
        $pack->bundleItems()->delete();
        $pack->bundleItems()->createMany([
            ['product_variant_id' => $partA->defaultVariant->id, 'quantity' => 1, 'position' => 1],
            ['product_variant_id' => $partB->defaultVariant->id, 'quantity' => 1, 'position' => 2],
        ]);
        $stock->refreshPack($pack);

        // Through the cart: a quantity offer, a discount on the whole line (2 = 20 000 − 2 000 = 18 000,
        // 3 = 30 000 − 3 000 = 27 000).
        $tiered = $this->product($category, 'demo-achat-offre-quantite', 'Démo · Offre de quantité', 10000);
        QuantityOffer::updateOrCreate(['name' => 'Démo : 2 ou 3 achetés'], [
            'is_active' => true, 'applies_to_all' => false, 'starts_at' => null, 'ends_at' => null,
            'tiers' => [
                ['quantity' => 2, 'type' => QuantityOffer::AMOUNT_TOTAL, 'value' => 2000, 'badge' => 'Le plus populaire'],
                ['quantity' => 3, 'type' => QuantityOffer::AMOUNT_TOTAL, 'value' => 3000, 'badge' => 'Meilleure offre'],
            ],
        ])->products()->sync([$tiered->id]);

        // Through the cart: a bundle (headset + case, −20 %).
        $headset = $this->product($category, 'demo-achat-bundle-casque', 'Démo · Casque (en bundle)', 15000);
        $case = $this->product($category, 'demo-achat-bundle-etui', 'Démo · Étui (en bundle)', 5000);
        $bundle = BundleOffer::updateOrCreate(['name' => 'Démo : casque + étui'], [
            'is_active' => true, 'discount_type' => BundleOffer::PERCENT, 'discount_value' => 20,
            'title' => 'Casque + étui', 'subtitle' => 'Économisez {discount}', 'tag' => 'Démo',
            'standard_label' => 'Produit seul', 'selected_by_default' => false, 'placements' => [BundleOffer::PLACEMENT_PRODUCT],
        ]);
        $bundle->items()->delete();
        $bundle->items()->createMany([
            ['product_id' => $headset->id, 'quantity' => 1, 'position' => 1],
            ['product_id' => $case->id, 'quantity' => 1, 'position' => 2],
        ]);

        $this->command?->info('Parcours d’achat : '.count(self::EXPECTED).' produits de démonstration dans « Démo : parcours d’achat ».');

        // An offer on every product sends even the plain ones to their page first.
        if (QuantityOffer::query()->running()->where('applies_to_all', true)->exists()) {
            $this->command?->warn('Une offre de quantité s’applique à tous les produits : le produit simple ouvrira aussi sa page d’abord tant qu’elle est active.');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function product(Category $category, string $slug, string $name, int $price, array $attributes = []): Product
    {
        $product = Product::updateOrCreate(['slug' => $slug], [
            'category_id' => $category->id,
            'name' => $name,
            'description' => 'Produit de démonstration des parcours d’achat (« Acheter maintenant »).',
            'price' => $price,
            'compare_at_price' => null,
            'stock' => 50,
            'image' => self::IMAGE,
            'is_active' => true,
            'is_bundle' => false,
            'free_shipping' => false,
            ...$attributes,
        ]);

        if (! $product->variants()->exists()) {
            app(StockManager::class)->createDefaultVariant($product);
        }

        return $product->refresh();
    }
}
