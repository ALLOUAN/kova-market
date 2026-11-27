<?php

namespace App\Services\Storefront;

use App\Enums\SaleUnit;
use App\Models\BundleOffer;
use App\Models\Product;
use App\Models\QuantityOffer;
use App\Services\Catalog\BundleOffers;
use App\Services\Catalog\QuantityOffers;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * Slides of the home page "Offres et bundles" carousel, in place of the closing banner: every bundle on sale and every
 * running quantity offer, shaped like a home banner (subtitle, title, highlight, tagline, prices, picture, link), so
 * that an offer created in the back-office shows there at once.
 */
class OfferSlides
{
    public const MAX_SLIDES = 8;

    public function __construct(private QuantityOffers $offers) {}

    /**
     * @return list<array<string, mixed>>
     */
    public function slides(): array
    {
        return array_slice([...$this->bundleOffers(), ...$this->bundles(), ...$this->quantityOffers()], 0, self::MAX_SLIDES);
    }

    /**
     * Bundles of "Offres et bundles › Bundles" set to show on the home page: chosen on the page of their first product.
     *
     * @return list<array<string, mixed>>
     */
    private function bundleOffers(): array
    {
        $bundles = app(BundleOffers::class);

        return $bundles->active()
            ->filter(fn (BundleOffer $bundle) => $bundle->shows(BundleOffer::PLACEMENT_HOME) && filled($bundle->items->first()->product->image))
            ->map(function (BundleOffer $bundle) use ($bundles): array {
                $prices = $bundles->prices($bundle);
                $first = $bundle->items->first()->product;

                return [
                    'kind' => 'bundle',
                    'id' => 'bundle-'.$bundle->id,
                    'placement' => 'offers',
                    'subtitle' => 'Bundle',
                    'title' => 'Achetez ensemble',
                    'highlight' => Str::limit($bundle->title, 48),
                    'tagline' => Str::limit($bundle->items->map(fn ($item) => ($item->quantity > 1 ? $item->quantity.' × ' : '').$item->product->name)->join(' + '), 90),
                    'price' => $prices['total'],
                    'compare_at_price' => $bundle->hide_compare_price ? null : $prices['regular'],
                    'image' => $first->image,
                    'product_photo' => true,
                    'url' => $first->url(),
                    'variant_id' => null,
                    'saving_rate' => $prices['regular'] > 0 ? (int) round($prices['saving'] / $prices['regular'] * 100) : null,
                    'button' => 'Voir le bundle',
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function bundles(): array
    {
        return Product::query()->active()
            ->where('is_bundle', true)
            ->whereNotNull('image')
            ->whereHas('variants', fn (Builder $query) => $query->where('stock', '>', 0))
            ->with(['bundleItems.variant.product', 'defaultVariant'])
            ->latest('id')
            ->limit(self::MAX_SLIDES)
            ->get()
            ->map(function (Product $pack): array {
                $price = $pack->defaultVariant?->currentPrice() ?? $pack->price;
                $regular = (int) $pack->bundleItems->sum(fn ($item) => ($item->variant?->currentPrice() ?? 0) * $item->quantity);
                $saving = $regular > $price ? (int) round(($regular - $price) / $regular * 100) : null;

                return [
                    'id' => 'pack-'.$pack->id,
                    'placement' => 'offers',
                    'kind' => 'bundle',
                    'subtitle' => 'Bundle'.($saving ? ' · économisez '.$saving.' %' : ''),
                    'title' => 'Achetez ensemble',
                    'highlight' => Str::limit($pack->name, 48),
                    'tagline' => $regular > $price
                        ? 'Économisez '.Money::format($regular - $price)
                        : Str::limit($pack->bundleItems->map(fn ($item) => ($item->quantity > 1 ? $item->quantity.' × ' : '').$item->variant?->product?->name)->filter()->join(' + '), 90),
                    'price' => $price,
                    'compare_at_price' => $regular > $price ? $regular : null,
                    'image' => $pack->image,
                    // A product photo (square, often on white), not a wide banner picture: framed on the right.
                    'product_photo' => true,
                    'url' => $pack->url(),
                    'variant_id' => $pack->defaultVariant?->id,
                    'saving_rate' => $saving,
                    'button' => 'Acheter maintenant',
                ];
            })
            ->all();
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function quantityOffers(): array
    {
        return QuantityOffer::query()->running()->with('products')->latest('id')->get()
            ->map(function (QuantityOffer $offer): ?array {
                $tiers = $offer->sortedTiers();
                $best = end($tiers);
                $product = $this->showcase($offer);

                if ($best === false || $product === null) {
                    return null;
                }

                $price = $product->defaultVariant->currentPrice();
                // The normal price: the "Prix barré" of a promotion, else the price.
                $compare = $product->defaultVariant->currentComparePrice();
                $normal = max($price, $compare ?? 0);

                return [
                    'id' => 'offre-'.$offer->id,
                    'placement' => 'offers',
                    'kind' => 'quantity',
                    'subtitle' => 'Offre de quantité',
                    'title' => $offer->name,
                    'highlight' => QuantityOffers::discountLabel($best).' dès '.$best['quantity'].' articles',
                    'tagline' => $offer->applies_to_all
                        ? 'Sur tous les produits à la pièce'
                        : 'Sur '.Str::limit($product->name, 38).($offer->products->count() > 1 ? ' et '.($offer->products->count() - 1).' autre'.($offer->products->count() > 2 ? 's' : '') : ''),
                    // The showcase product bought at the best tier, against its normal price.
                    'price' => QuantityOffers::totalFor($price, $best['quantity'], $best),
                    'compare_at_price' => $normal * $best['quantity'],
                    'price_note' => $best['quantity'].' × '.$product->name,
                    // The offer's choices for this product, as on its page: 1 article, then each tier.
                    'tiers' => QuantityOffers::choicesFor($offer, $price, $compare),
                    'tiers_product' => $product->name,
                    // One variant only: a tier adds straight to the cart; else the product page asks for the variant.
                    'tiers_variant_id' => $product->variants_count > 1 ? null : $product->defaultVariant->id,
                    'image' => $product->image,
                    'product_photo' => true,
                    'url' => $product->url(),
                    'button' => 'Acheter maintenant',
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    /**
     * The product pictured on an offer's slide: its best-selling product on sale, or the shop's for an offer on all.
     */
    private function showcase(QuantityOffer $offer): ?Product
    {
        $query = Product::query()->active()
            ->where('is_bundle', false)
            ->where('sale_unit', SaleUnit::Piece)
            ->whereNotNull('image')
            ->whereHas('defaultVariant')
            ->with('defaultVariant')
            ->orderByDesc('sold_count')
            ->orderBy('id');

        // A product whose page shows this very offer (another offer of its own would win there), so that a tier
        // clicked here is found on the product page.
        $applies = fn (Product $product) => $this->offers->offerFor($product)?->is($offer) ?? false;

        $product = $offer->products->isNotEmpty()
            ? (clone $query)->whereKey($offer->products->modelKeys())->limit(20)->get()->first($applies)
            : null;

        return $product ?? ($offer->applies_to_all ? $query->limit(40)->get()->first($applies) : null);
    }
}
