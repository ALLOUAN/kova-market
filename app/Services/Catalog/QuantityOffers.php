<?php

namespace App\Services\Catalog;

use App\Enums\SaleUnit;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QuantityOffer;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Quantity offers in prices: the offer of a product (its own first, else one covering every product), the tier its
 * quantity reaches and the reduced unit price. Used by the cart and by the order, so that the customer pays what the
 * cart showed. Only products sold by the piece: a quantity in grams or litres has no "3 achetés".
 */
class QuantityOffers
{
    /** @var array<int, QuantityOffer|null> */
    private array $offers = [];

    /** @var Collection<int, QuantityOffer>|null */
    private ?Collection $running = null;

    public function offerFor(Product $product): ?QuantityOffer
    {
        if ($product->saleQuantity()->unit !== SaleUnit::Piece) {
            return null;
        }

        if (array_key_exists($product->id, $this->offers)) {
            return $this->offers[$product->id];
        }

        // An offer naming the product wins over a general one; then the latest.
        $offer = $this->running()->first(fn (QuantityOffer $offer) => ! $offer->applies_to_all && $offer->products->contains($product->id))
            ?? $this->running()->first(fn (QuantityOffer $offer) => $offer->applies_to_all);

        return $this->offers[$product->id] = $offer;
    }

    /**
     * The running offers with tiers, latest first, read once per page (one query for any number of products).
     *
     * @return Collection<int, QuantityOffer>
     */
    private function running(): Collection
    {
        return $this->running ??= QuantityOffer::query()->running()->with('products:id')->latest('id')->get()
            ->filter(fn (QuantityOffer $offer) => $offer->sortedTiers() !== [])
            ->values();
    }

    /**
     * The best tier this quantity reaches, or null below the first one.
     *
     * @return array{quantity: int, type: string, value: int, badge: ?string}|null
     */
    public function tierFor(Product $product, int $quantity): ?array
    {
        $tiers = $this->offerFor($product)?->sortedTiers() ?? [];

        return collect($tiers)->filter(fn (array $tier) => $quantity >= $tier['quantity'])->last();
    }

    public function unitPrice(ProductVariant $variant, int $quantity): int
    {
        $price = $variant->currentPrice();
        $tier = $this->tierFor($variant->product, $quantity);

        return $tier === null ? $price : self::apply($price, $tier);
    }

    /**
     * @param  array{type: string, value: int}  $tier
     */
    public static function apply(int $price, array $tier): int
    {
        return $tier['type'] === QuantityOffer::AMOUNT
            ? max(0, $price - $tier['value'])
            : (int) round($price * (100 - min(100, $tier['value'])) / 100);
    }

    /**
     * "−10 %" or "−1 000 FCFA" on each article.
     *
     * @param  array{type: string, value: int}  $tier
     */
    public static function discountLabel(array $tier): string
    {
        return $tier['type'] === QuantityOffer::AMOUNT ? '−'.Money::format($tier['value']) : '−'.$tier['value'].' %';
    }

    /**
     * The choices shown on the product page: one article at the normal price, then each tier, priced for this variant.
     *
     * @return list<array{quantity: int, unit_price: int, total: int, saving: ?string, badge: ?string}>
     */
    public function choices(Product $product, ProductVariant $variant): array
    {
        $offer = $this->offerFor($product);

        return $offer ? self::choicesFor($offer, $variant->currentPrice()) : [];
    }

    /**
     * The choices of one offer at a given unit price: one article, then each tier.
     *
     * @return list<array{quantity: int, unit_price: int, total: int, saving: ?string, badge: ?string}>
     */
    public static function choicesFor(QuantityOffer $offer, int $price): array
    {
        $tiers = $offer->sortedTiers();

        if ($tiers === []) {
            return [];
        }

        return [
            ['quantity' => 1, 'unit_price' => $price, 'total' => $price, 'saving' => null, 'badge' => null],
            ...array_map(fn (array $tier) => [
                'quantity' => $tier['quantity'],
                'unit_price' => $unit = self::apply($price, $tier),
                'total' => $unit * $tier['quantity'],
                'saving' => self::discountLabel($tier),
                'badge' => $tier['badge'],
            ], $tiers),
        ];
    }
}
