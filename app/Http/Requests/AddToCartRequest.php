<?php

namespace App\Http\Requests;

use App\Models\BundleOffer;
use App\Models\ProductVariant;
use App\Services\Cart\CartManager;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Adding to the cart (F-036), from the storefront and the API: product pages send the chosen variant,
 * product cards send the product (its single, default variant).
 */
class AddToCartRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // A bundle chosen on a product page: its products go to the cart together (variants per item).
            'bundle_offer_id' => ['nullable', 'integer', 'exists:bundle_offers,id'],
            'bundle_variants' => ['nullable', 'array'],
            'bundle_variants.*' => ['nullable', 'integer'],
            'variant_id' => ['required_without_all:product_id,bundle_offer_id', 'nullable', 'integer', 'exists:product_variants,id'],
            'product_id' => ['required_without_all:variant_id,bundle_offer_id', 'nullable', 'integer', 'exists:products,id'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:'.CartManager::MAX_QUANTITY],
        ];
    }

    public function variant(): ProductVariant
    {
        return $this->filled('variant_id')
            ? ProductVariant::with('product')->findOrFail($this->validated('variant_id'))
            : ProductVariant::with('product')->where('product_id', $this->validated('product_id'))->where('is_default', true)->firstOrFail();
    }

    public function bundle(): ?BundleOffer
    {
        return $this->filled('bundle_offer_id') ? BundleOffer::find($this->validated('bundle_offer_id')) : null;
    }

    public function quantity(): int
    {
        return (int) ($this->validated('quantity') ?? 1);
    }
}
