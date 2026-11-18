<?php

namespace App\Services\Catalog;

use App\Models\BundleItem;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;

/**
 * The bundles (packs) a product belongs to, offered on its page under its quantity offer: on sale, in stock, with
 * their price against the products bought one by one.
 */
class ProductBundles
{
    public const LIMIT = 3;

    /**
     * @return list<array{product: Product, variant_id: int, price: int, regular: int, saving: ?int, contents: string}>
     */
    public function containing(Product $product): array
    {
        if ($product->is_bundle) {
            return [];
        }

        return Product::query()->active()
            ->where('is_bundle', true)
            ->whereHas('bundleItems', fn (Builder $query) => $query->whereIn('product_variant_id', $product->variants()->select('id')))
            ->whereHas('defaultVariant', fn (Builder $query) => $query->where('stock', '>', 0))
            ->with(['defaultVariant', 'bundleItems.variant.product'])
            ->latest('id')
            ->limit(self::LIMIT)
            ->get()
            ->map(function (Product $pack): array {
                $price = $pack->defaultVariant->currentPrice();
                $regular = (int) $pack->bundleItems->sum(fn (BundleItem $item) => ($item->variant?->currentPrice() ?? 0) * $item->quantity);

                return [
                    'product' => $pack,
                    'variant_id' => $pack->defaultVariant->id,
                    'price' => $price,
                    'regular' => max($regular, $price),
                    'saving' => $regular > $price ? (int) round(($regular - $price) / $regular * 100) : null,
                    'contents' => $pack->bundleItems->map(fn (BundleItem $item) => ($item->quantity > 1 ? $item->quantity.' × ' : '').$item->variant?->product?->name)->filter()->join(' + '),
                ];
            })
            ->all();
    }
}
