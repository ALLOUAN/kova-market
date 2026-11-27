<?php

namespace App\Models;

use App\Models\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A variant and its quantity in a cart. Prices are never stored here: they are read from the variant
 * each time the cart is displayed (F-040).
 */
#[Fillable(['cart_id', 'product_variant_id', 'bundle_offer_id', 'bundle_group', 'quantity'])]
class CartItem extends Model
{
    use HasPublicId;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
        ];
    }

    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    /**
     * The bundle this line was bought in (lines of one purchase share their "bundle_group").
     */
    public function bundleOffer(): BelongsTo
    {
        return $this->belongsTo(BundleOffer::class);
    }
}
