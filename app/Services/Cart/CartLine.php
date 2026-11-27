<?php

namespace App\Services\Cart;

use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Catalog\BundleOffers;
use App\Services\Catalog\QuantityOffers;
use App\Support\SaleQuantity;

/**
 * One cart line as displayed: current price, quantity that can really be ordered and why it may differ.
 */
class CartLine
{
    public readonly ProductVariant $variant;

    public readonly Product $product;

    /** Quantity counted in the total: never more than the stock, 0 when unavailable. */
    public readonly int $quantity;

    public readonly bool $available;

    public readonly ?string $notice;

    public function __construct(public readonly CartItem $item)
    {
        $this->variant = $item->variant;
        $this->product = $item->variant->product;
        $rules = $this->saleQuantity();
        // What the stock still allows in whole steps (0 below the minimum: 200 g left of a product sold by 250 g).
        $orderable = $rules->normalize($item->quantity, $this->variant->stock);
        $this->available = $this->product->isOnSite() && $orderable > 0;
        $this->quantity = $this->available ? $orderable : 0;

        $this->notice = match (true) {
            ! $this->product->isOnSite() => 'Ce produit n’est plus en vente : il ne sera pas commandé.',
            $this->variant->stock === 0 => 'Épuisé : cet article ne sera pas commandé.',
            $orderable === 0 => 'Plus que '.$rules->format($this->variant->stock).' en stock, moins que le minimum : cet article ne sera pas commandé.',
            $item->quantity > $this->variant->stock => 'Plus que '.$rules->format($this->variant->stock).' en stock : la quantité sera ramenée à '.$rules->format($orderable).'.',
            default => null,
        };
    }

    public function saleQuantity(): SaleQuantity
    {
        return $this->product->saleQuantity();
    }

    /**
     * The bundle price of a line bought in a bundle (while the bundle is whole), else the variant's price lowered by
     * the product's quantity offer when the line reaches one of its tiers.
     */
    public function unitPrice(): int
    {
        return $this->bundlePrice() ?? app(QuantityOffers::class)->unitPrice($this->variant, $this->quantity);
    }

    /**
     * The discounted price of this line in its bundle, or null.
     */
    public function bundlePrice(): ?int
    {
        if ($this->item->bundle_group === null || ! $this->available) {
            return null;
        }

        return app(BundleOffers::class)->unitPriceInCart($this->item, $this->item->cart->items);
    }

    /**
     * "Bundle : Le bundle complet · Économisez 25 %" for a line priced in its bundle.
     */
    public function bundleLabel(): ?string
    {
        return $this->bundlePrice() !== null ? 'Bundle : '.app(BundleOffers::class)->label($this->item->bundleOffer) : null;
    }

    /**
     * "−10 % (offre 2 articles)" when a quantity offer lowers this line, else null.
     */
    public function offerLabel(): ?string
    {
        if ($this->item->bundle_group !== null) {
            return null;
        }

        $tier = app(QuantityOffers::class)->tierFor($this->product, $this->quantity);

        return $tier ? QuantityOffers::discountText($tier).' (offre dès '.$tier['quantity'].')' : null;
    }

    /**
     * The line's amount: its bundle price, else its quantity offer (a discount on the whole line counted once).
     */
    public function total(): int
    {
        $bundlePrice = $this->bundlePrice();

        return $bundlePrice !== null
            ? $this->saleQuantity()->lineTotal($bundlePrice, $this->quantity)
            : app(QuantityOffers::class)->lineTotal($this->variant, $this->quantity);
    }

    /** Articles in the cart count: the pieces, or one for a line sold by weight or volume. */
    public function countedItems(): int
    {
        return $this->saleQuantity()->unit->isMeasured() ? min(1, $this->quantity) : $this->quantity;
    }

    /** "1,75 kg", "3 tas", "2": the quantity counted in the total. */
    public function quantityLabel(): string
    {
        return $this->saleQuantity()->format($this->quantity);
    }
}
