<?php

namespace App\Models;

use App\Models\Concerns\GoesToTrash;
use Database\Factories\QuantityOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * Quantity offer ("Offres de quantité"): from a number of articles of the same product, each one costs less.
 * Tiers: [{quantity, type: "percent"|"amount_total"|"amount", value, badge}]; prices are worked out by App\Services\Catalog\QuantityOffers.
 */
#[Fillable(['name', 'is_active', 'applies_to_all', 'tiers', 'starts_at', 'ends_at'])]
class QuantityOffer extends Model
{
    use GoesToTrash;

    /** @use HasFactory<QuantityOfferFactory> */
    use HasFactory;

    public const PERCENT = 'percent';

    /** An amount off each article of the line (explicitly "par article" in the back-office). */
    public const AMOUNT = 'amount';

    /** An amount off the whole line once its tier is reached: 2 × 10 000 − 2 000 = 18 000 (the default for FCFA). */
    public const AMOUNT_TOTAL = 'amount_total';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'applies_to_all' => 'boolean',
            'tiers' => 'array',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class);
    }

    /**
     * Switched on and within its dates.
     */
    #[Scope]
    protected function running(Builder $query): Builder
    {
        return $query->where('is_active', true)
            ->where(fn (Builder $query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', now()));
    }

    /**
     * The tiers from the smallest quantity, with whole numbers.
     *
     * @return list<array{quantity: int, type: string, value: int, badge: ?string}>
     */
    public function sortedTiers(): array
    {
        return collect($this->tiers ?? [])
            ->map(fn (array $tier) => [
                'quantity' => (int) ($tier['quantity'] ?? 0),
                'type' => in_array($tier['type'] ?? null, [self::AMOUNT, self::AMOUNT_TOTAL], true) ? $tier['type'] : self::PERCENT,
                'value' => (int) ($tier['value'] ?? 0),
                'badge' => filled($tier['badge'] ?? null) ? (string) $tier['badge'] : null,
            ])
            ->filter(fn (array $tier) => $tier['quantity'] >= 2 && $tier['value'] > 0)
            ->sortBy('quantity')
            ->values()
            ->all();
    }
}
