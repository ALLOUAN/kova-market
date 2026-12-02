<?php

namespace App\Services\Catalog;

use App\Models\Product;
use App\Models\ProductVariant;

/**
 * Whether a product comes with commercial offers to choose from: a running quantity offer ("Offre famille" tiers), a
 * bundle of "Offres et bundles", or a pack of the catalogue that holds it.
 *
 * "Acheter maintenant" (product page and cards, CartController::store) goes straight to the order form only for a
 * plain purchase: no offer and no promotion, a single product (not a pack) and no variants. Anything else goes through
 * the cart, where the customer chooses and checks before ordering.
 */
class ProductOffers
{
    public function __construct(
        private QuantityOffers $quantityOffers,
        private BundleOffers $bundleOffers,
        private ProductBundles $packs,
    ) {}

    public function has(Product $product): bool
    {
        return $this->quantityOffers->offerFor($product) !== null
            || $this->bundleOffers->forProduct($product)->isNotEmpty()
            || $this->packs->containing($product) !== [];
    }

    /**
     * Something to choose first (an offer, a formula, a bundle, an option) or to see (a promotion): "Acheter" on a
     * card or a banner opens the product page; otherwise it goes straight to the order form. From the product page,
     * "Acheter maintenant" always goes straight to the order form (CartController::store).
     */
    public function goesThroughCart(ProductVariant $variant): bool
    {
        $product = $variant->product;

        return $this->has($product)
            // A promotion: a reduced price running now (crossed-out price).
            || $variant->currentComparePrice() !== null
            // Not a single product: a pack of several.
            || $product->is_bundle
            // Variants (size, colour, model…).
            || $product->variants()->count() > 1;
    }
}
