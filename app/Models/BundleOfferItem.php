<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A product of a bundle, with its quantity in it ("× 2").
 */
#[Fillable(['bundle_offer_id', 'product_id', 'quantity', 'price', 'position'])]
class BundleOfferItem extends Model
{
    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'price' => 'integer',
            'position' => 'integer',
        ];
    }

    public function bundleOffer(): BelongsTo
    {
        return $this->belongsTo(BundleOffer::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
