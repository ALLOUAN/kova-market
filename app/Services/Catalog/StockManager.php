<?php

namespace App\Services\Catalog;

use App\Enums\StockMovementReason;
use App\Events\BackInStock;
use App\Events\StockLow;
use App\Models\BundleItem;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The only way a variant's stock changes (F-103): every change is recorded as a stock movement,
 * inside a transaction that locks the variant row, so concurrent orders can never oversell (F-055).
 */
class StockManager
{
    /** Stock of a variant whose product is not tracked: more than any order can ask, so never sold out. */
    public const UNTRACKED_STOCK = 1_000_000;

    /**
     * Adds (positive) or removes (negative) units.
     *
     * @throws InsufficientStock when the stock would go below zero
     */
    public function adjust(ProductVariant $variant, int $quantity, StockMovementReason $reason, ?User $user = null, ?string $note = null): StockMovement
    {
        // A pack has no stock of its own: its units are taken from, or given back to, its components (F-093).
        if ($variant->loadMissing('product')->product?->is_bundle) {
            return $this->adjustPack($variant, $quantity, $reason, $user, $note);
        }

        // Stock not tracked: sales and returns leave it as it is (unsaved movement, for the callers that read it).
        if ($variant->product?->track_stock === false) {
            return new StockMovement(['quantity' => $quantity, 'stock_after' => $variant->stock, 'reason' => $reason, 'note' => $note]);
        }

        return DB::transaction(function () use ($variant, $quantity, $reason, $user, $note): StockMovement {
            /** @var ProductVariant $locked */
            $locked = ProductVariant::query()->lockForUpdate()->findOrFail($variant->getKey());

            $stockAfter = $locked->stock + $quantity;

            if ($stockAfter < 0) {
                throw new InsufficientStock($locked, abs($quantity));
            }

            $stockBefore = $locked->stock;
            $locked->forceFill(['stock' => $stockAfter])->save();
            $variant->setRawAttributes($locked->getAttributes(), true);

            // Alert once, when the stock crosses the threshold going down (not on every later sale).
            if ($stockBefore > $locked->lowStockThreshold() && $stockAfter <= $locked->lowStockThreshold()) {
                StockLow::dispatch($locked);
            }

            if ($stockBefore === 0 && $stockAfter > 0) {
                BackInStock::dispatch($locked);
            }

            $movement = $locked->stockMovements()->create([
                'quantity' => $quantity,
                'stock_after' => $stockAfter,
                'reason' => $reason,
                'note' => $note,
                'user_id' => $user?->getKey(),
            ]);

            $this->refreshPacksContaining($locked);

            return $movement;
        });
    }

    /**
     * Stock of a pack: the number of whole packs its components allow (F-093). Stored on the pack's variant so
     * the cart and the lists read it like any stock; it is derived, hence without stock movement of its own.
     */
    public function refreshPack(Product $pack): void
    {
        $variant = $pack->variants()->first();

        if (! $variant) {
            return;
        }

        $items = $pack->bundleItems()->with('variant.product')->get();
        $available = $items->isEmpty() ? 0 : $items->min(fn (BundleItem $item) => $item->packsAvailable());
        $before = $variant->stock;

        if ($available === $before) {
            return;
        }

        $variant->forceFill(['stock' => $available])->save();

        if ($before === 0 && $available > 0) {
            BackInStock::dispatch($variant);
        }
    }

    /**
     * Packs holding a variant of this product, refreshed when it goes on or off sale.
     */
    public function refreshPacksOf(Product $product): void
    {
        $this->refreshPacks(BundleItem::whereIn('product_variant_id', $product->variants()->select('id'))->select('bundle_id'));
    }

    private function refreshPacksContaining(ProductVariant $component): void
    {
        $this->refreshPacks(BundleItem::where('product_variant_id', $component->getKey())->select('bundle_id'));
    }

    /**
     * @param  Builder<BundleItem>  $bundleIds
     */
    private function refreshPacks(Builder $bundleIds): void
    {
        Product::query()->whereIn('id', $bundleIds)->each(fn (Product $pack) => $this->refreshPack($pack));
    }

    /**
     * Takes (negative) or gives back (positive) packs by moving each component's stock, all or nothing: the
     * components are locked together first, so two orders cannot both take the last pack.
     *
     * @throws InsufficientStock on the pack's variant, its stock being what the components allow
     */
    private function adjustPack(ProductVariant $variant, int $quantity, StockMovementReason $reason, ?User $user, ?string $note): StockMovement
    {
        return DB::transaction(function () use ($variant, $quantity, $reason, $user, $note): StockMovement {
            $pack = $variant->product;
            $items = $pack->bundleItems()->orderBy('product_variant_id')->get();

            if ($items->isEmpty()) {
                throw new InsufficientStock($variant->forceFill(['stock' => 0]), abs($quantity));
            }

            ProductVariant::query()->whereKey($items->pluck('product_variant_id'))->orderBy('id')->lockForUpdate()->get();
            $items->load('variant.product');
            $available = $items->min(fn (BundleItem $item) => $item->packsAvailable());

            if ($quantity < 0 && $available < abs($quantity)) {
                throw new InsufficientStock($variant->forceFill(['stock' => $available]), abs($quantity));
            }

            $note = ($note ? "{$note} — " : '')."pack « {$pack->name} »";
            $movements = $items->map(fn (BundleItem $item) => $this->adjust($item->variant, $quantity * $item->quantity, $reason, $user, $note));

            $variant->refresh();

            return $movements->first();
        });
    }

    /**
     * Sets the stock to a counted quantity (inventory), recording the difference.
     */
    public function setTo(ProductVariant $variant, int $counted, StockMovementReason $reason, ?User $user = null, ?string $note = null): ?StockMovement
    {
        $difference = $counted - $variant->fresh()->stock;

        return $difference === 0 ? null : $this->adjust($variant, $difference, $reason, $user, $note);
    }

    /**
     * Gives a product its default variant from the product's own prices and stock, with an "initial" movement.
     * The product row is left as it is (same rule as the data migration of existing products).
     */
    public function createDefaultVariant(Product $product, ?string $sku = null, ?User $user = null, ?string $barcode = null): ProductVariant
    {
        return DB::transaction(fn () => ProductVariant::withoutEvents(function () use ($product, $sku, $user, $barcode): ProductVariant {
            $variant = $product->variants()->create([
                'sku' => $sku ?: self::defaultSku($product),
                'barcode' => $barcode,
                'price' => $product->price,
                'compare_at_price' => $product->compare_at_price,
                'sale_starts_at' => $product->sale_starts_at,
                'sale_ends_at' => $product->sale_ends_at,
                'is_default' => true,
            ]);

            // No stock typed (product created without stock tracking): none counted.
            $stock = (int) $product->stock;
            $variant->forceFill(['stock' => $stock])->save();

            $variant->stockMovements()->create([
                'quantity' => $stock,
                'stock_after' => $stock,
                'reason' => StockMovementReason::Initial,
                'user_id' => $user?->getKey(),
            ]);

            return $variant;
        }));
    }

    public static function defaultSku(Product $product): string
    {
        return 'KM-'.str_pad((string) $product->getKey(), 6, '0', STR_PAD_LEFT);
    }

    /**
     * Creates a variant with its opening stock recorded as an "initial" movement.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function createVariant(Product $product, array $attributes, int $openingStock = 0, ?User $user = null): ProductVariant
    {
        return DB::transaction(function () use ($product, $attributes, $openingStock, $user): ProductVariant {
            $variant = $product->variants()->create($attributes);

            if ($product->track_stock === false) {
                $variant->forceFill(['stock_before_untracked' => $openingStock, 'stock' => self::UNTRACKED_STOCK])->save();

                return $variant;
            }

            if ($openingStock > 0) {
                $this->adjust($variant, $openingStock, StockMovementReason::Initial, $user);
            }

            return $variant;
        });
    }

    /**
     * Applies the product's "Suivre le stock" switch to its variants. Untracked, each variant gets a stock no order
     * can reach (always on sale, never "épuisé") and its counted stock is kept aside; tracked again, the counted
     * stock comes back as it was.
     */
    public function applyTracking(Product $product): void
    {
        if ($product->is_bundle) {
            return;
        }

        DB::transaction(function () use ($product): void {
            $product->variants()->lockForUpdate()->get()->each(function (ProductVariant $variant) use ($product): void {
                if ($product->track_stock && $variant->stock_before_untracked !== null) {
                    $variant->forceFill(['stock' => $variant->stock_before_untracked, 'stock_before_untracked' => null])->save();
                } elseif (! $product->track_stock && $variant->stock_before_untracked === null) {
                    $variant->forceFill(['stock_before_untracked' => $variant->stock, 'stock' => self::UNTRACKED_STOCK])->save();
                }
            });

            $this->refreshPacksOf($product);
        });
    }
}
