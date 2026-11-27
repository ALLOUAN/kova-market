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

    /**
     * The price of one article on a line of this quantity: shown in the cart and kept on the order line. With a
     * discount on the whole line it is the line total shared out (rounded); the line total is what is paid.
     */
    public function unitPrice(ProductVariant $variant, int $quantity): int
    {
        $price = $variant->currentPrice();
        $tier = $this->tierFor($variant->product, $quantity);

        return $tier === null ? $price : self::unitPriceFor($price, $quantity, $tier);
    }

    /**
     * What a line of this quantity costs, its offer applied: the amount the cart shows and the order records.
     */
    public function lineTotal(ProductVariant $variant, int $quantity): int
    {
        $price = $variant->currentPrice();
        $tier = $this->tierFor($variant->product, $quantity);

        return $tier === null ? $variant->product->saleQuantity()->lineTotal($price, $quantity) : self::totalFor($price, $quantity, $tier);
    }

    /**
     * The line total at a given unit price once a tier is reached:
     * - "amount_total": the amount off the whole line, once (2 × 10 000 − 2 000 = 18 000);
     * - "amount": the amount off each article (2 × (10 000 − 2 000) = 16 000);
     * - "percent": the rate off each article.
     *
     * @param  array{type: string, value: int}  $tier
     */
    public static function totalFor(int $price, int $quantity, array $tier): int
    {
        return match ($tier['type']) {
            QuantityOffer::AMOUNT_TOTAL => max(0, $price * $quantity - $tier['value']),
            QuantityOffer::AMOUNT => max(0, $price - $tier['value']) * $quantity,
            default => (int) round($price * (100 - min(100, $tier['value'])) / 100) * $quantity,
        };
    }

    /**
     * @param  array{type: string, value: int}  $tier
     */
    public static function unitPriceFor(int $price, int $quantity, array $tier): int
    {
        return (int) round(self::totalFor($price, max(1, $quantity), $tier) / max(1, $quantity));
    }

    /**
     * "−10 %" or "−1 000 FCFA": the discount of a tier, short (carousel chips, stickers).
     *
     * @param  array{type: string, value: int}  $tier
     */
    public static function discountLabel(array $tier): string
    {
        return $tier['type'] === QuantityOffer::PERCENT ? '−'.$tier['value'].' %' : '−'.Money::format($tier['value']);
    }

    /**
     * The discount of a tier in words: "Réduction totale : −2 000 FCFA", "−2 000 FCFA sur chaque article", "−10 % sur
     * chaque article".
     *
     * @param  array{type: string, value: int}  $tier
     */
    public static function discountText(array $tier): string
    {
        return $tier['type'] === QuantityOffer::AMOUNT_TOTAL
            ? 'Réduction totale : '.self::discountLabel($tier)
            : self::discountLabel($tier).' sur chaque article';
    }

    /**
     * The choices shown on the product page: one article at the normal price, then each tier, priced for this variant.
     *
     * @return list<array{quantity: int, unit_price: int, total: int, regular: int, saving: ?string, saving_text: ?string, badge: ?string}>
     */
    public function choices(Product $product, ProductVariant $variant): array
    {
        $offer = $this->offerFor($product);

        return $offer ? self::choicesFor($offer, $variant->currentPrice(), $variant->currentComparePrice()) : [];
    }

    /**
     * The choices of one offer at a given unit price: one article, then each tier.
     *
     * @return list<array{quantity: int, unit_price: int, total: int, regular: int, saving: ?string, saving_text: ?string, badge: ?string}>
     */
    public static function choicesFor(QuantityOffer $offer, int $price, ?int $comparePrice = null): array
    {
        $tiers = $offer->sortedTiers();

        if ($tiers === []) {
            return [];
        }

        // The crossed-out amount: the product's normal price (its "Prix barré" while a promotion runs, else its price)
        // times the quantity; the offer comes off the selling price.
        $normal = max($price, $comparePrice ?? 0);

        return [
            ['quantity' => 1, 'unit_price' => $price, 'total' => $price, 'regular' => $normal, 'saving' => null, 'saving_text' => null, 'badge' => null],
            ...array_map(fn (array $tier) => [
                'quantity' => $tier['quantity'],
                'unit_price' => self::unitPriceFor($price, $tier['quantity'], $tier),
                'total' => self::totalFor($price, $tier['quantity'], $tier),
                'regular' => $normal * $tier['quantity'],
                'saving' => self::discountLabel($tier),
                'saving_text' => self::discountText($tier),
                'badge' => $tier['badge'],
            ], $tiers),
        ];
    }
}
