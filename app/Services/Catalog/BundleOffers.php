<?php

namespace App\Services\Catalog;

use App\Enums\SaleUnit;
use App\Models\BundleOffer;
use App\Models\BundleOfferItem;
use App\Models\CartItem;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Bundles in prices (back-office "Offres et bundles › Bundles"): the bundles offered on a product's page, their
 * prices (the discount shared over the products in proportion to their price) and the discounted price of the cart
 * lines bought in a bundle, while the bundle is whole in the cart. Read once per request.
 */
class BundleOffers
{
    /** @var Collection<int, BundleOffer>|null */
    private ?Collection $active = null;

    /**
     * Active bundles, with their products on sale, from the most recent.
     *
     * @return Collection<int, BundleOffer>
     */
    public function active(): Collection
    {
        return $this->active ??= BundleOffer::query()->active()
            ->with(['items.product.variants.attributeValues.attribute', 'items.product.defaultVariant'])
            ->latest('id')
            ->get()
            ->filter(fn (BundleOffer $bundle) => $this->sellable($bundle))
            ->values();
    }

    /**
     * The bundles shown on this product's page.
     *
     * @return Collection<int, BundleOffer>
     */
    public function forProduct(Product $product, string $placement = BundleOffer::PLACEMENT_PRODUCT): Collection
    {
        return $this->active()
            ->filter(fn (BundleOffer $bundle) => $bundle->shows($placement) && $bundle->items->contains('product_id', $product->id))
            ->values();
    }

    /**
     * The prices of a bundle for these variants (one per item, default variants when not given).
     *
     * @param  array<int, ProductVariant>  $variants  by item id
     * @return array{regular: int, total: int, saving: int, items: list<array{item: BundleOfferItem, variant: ProductVariant, regular: int, unit: int}>}
     */
    public function prices(BundleOffer $bundle, array $variants = []): array
    {
        $lines = $bundle->items->map(fn (BundleOfferItem $item) => [
            'item' => $item,
            'variant' => $variant = $variants[$item->id] ?? $item->product->defaultVariant ?? $item->product->variants->first(),
            'regular' => $variant->currentPrice(),
        ]);

        $regular = (int) $lines->sum(fn (array $line) => $line['regular'] * $line['item']->quantity);

        if ($bundle->discount_type === BundleOffer::ITEM_PRICES) {
            // Each product at the price typed for it (never above its normal price), the others at their normal one.
            $lines = $lines->map(fn (array $line) => [...$line, 'unit' => min($line['regular'], $line['item']->price ?? $line['regular'])]);
        } else {
            $saving = match ($bundle->discount_type) {
                BundleOffer::AMOUNT => min($regular, $bundle->discount_value),
                BundleOffer::FIXED_PRICE => max(0, $regular - $bundle->discount_value),
                default => (int) round($regular * min(100, $bundle->discount_value) / 100),
            };
            $rate = $regular > 0 ? ($regular - $saving) / $regular : 1;
            $lines = $lines->map(fn (array $line) => [...$line, 'unit' => (int) round($line['regular'] * $rate)]);
        }

        $lines = $lines->values()->all();
        $total = (int) collect($lines)->sum(fn (array $line) => $line['unit'] * $line['item']->quantity);

        return [
            'regular' => $regular,
            // The sum of the lines as they will be billed (each unit price rounded to the franc).
            'total' => $total,
            'saving' => $regular - $total,
            'items' => $lines,
        ];
    }

    /**
     * The discounted unit price of a cart line bought in a bundle, or null when it is not (or no longer: a product
     * of the bundle was removed, the bundle was switched off) priced as a bundle.
     *
     * @param  SupportCollection<int, CartItem>  $cartItems  the lines of the cart
     */
    public function unitPriceInCart(CartItem $item, SupportCollection $cartItems): ?int
    {
        if ($item->bundle_offer_id === null || $item->bundle_group === null) {
            return null;
        }

        $bundle = $this->active()->firstWhere('id', $item->bundle_offer_id);
        $group = $cartItems->where('bundle_group', $item->bundle_group);

        if ($bundle === null || $group->count() !== $bundle->items->count()) {
            return null;
        }

        $variants = [];
        foreach ($bundle->items as $bundleItem) {
            $line = $group->first(fn (CartItem $line) => $line->variant?->product_id === $bundleItem->product_id);

            if ($line === null || $line->quantity !== $bundleItem->quantity) {
                return null;
            }

            $variants[$bundleItem->id] = $line->variant;
        }

        $priced = collect($this->prices($bundle, $variants)['items'])->first(fn (array $line) => $line['variant']->is($item->variant));

        return $priced['unit'] ?? null;
    }

    public function label(BundleOffer $bundle): string
    {
        return trim($bundle->title.' · '.$bundle->subtitleText($this->prices($bundle)), ' ·');
    }

    /**
     * One more view of this bundle today (statistics of the back-office list).
     */
    public function recordView(BundleOffer $bundle): void
    {
        DB::table('bundle_offer_views')->upsert(
            [['bundle_offer_id' => $bundle->id, 'day' => today()->toDateString(), 'views' => 1]],
            ['bundle_offer_id', 'day'],
            ['views' => DB::raw('views + 1')],
        );
    }

    /**
     * Views, orders, conversion and revenue of a bundle over the last 30 days.
     *
     * @return array{views: int, orders: int, conversion: float, revenue: int}
     */
    public function stats(BundleOffer $bundle): array
    {
        $since = today()->subDays(29);
        $views = (int) DB::table('bundle_offer_views')->where('bundle_offer_id', $bundle->id)->where('day', '>=', $since->toDateString())->sum('views');
        $sales = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->where('order_items.bundle_offer_id', $bundle->id)
            ->where('orders.created_at', '>=', $since)
            ->where('orders.status', '!=', 'annulee')
            ->selectRaw('COUNT(DISTINCT order_items.order_id) as orders, COALESCE(SUM(order_items.line_total), 0) as revenue')
            ->first();

        return [
            'views' => $views,
            'orders' => (int) $sales->orders,
            'conversion' => $views > 0 ? round($sales->orders / $views * 100, 2) : 0.0,
            'revenue' => (int) $sales->revenue,
        ];
    }

    /**
     * A bundle can be sold while all its products are on the site, sold by the piece, with a variant in stock.
     */
    private function sellable(BundleOffer $bundle): bool
    {
        return $bundle->items->count() >= 2 && $bundle->items->every(fn (BundleOfferItem $item) => $item->product
            && $item->product->isOnSite()
            && $item->product->saleQuantity()->unit === SaleUnit::Piece
            && $item->product->variants->contains(fn (ProductVariant $variant) => $variant->stock >= $item->quantity));
    }
}
