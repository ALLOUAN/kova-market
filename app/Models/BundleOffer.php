<?php

namespace App\Models;

use App\Models\Concerns\GoesToTrash;
use Database\Factories\BundleOfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Bundle (back-office "Offres et bundles › Bundles"): several products, each with its quantity, sold together at a
 * reduced price, offered on the page of each of them next to the product alone. Prices: App\Services\Catalog\BundleOffers.
 */
#[Fillable([
    'name', 'is_active', 'discount_type', 'discount_value', 'title', 'subtitle', 'tag', 'standard_label',
    'hide_compare_price', 'selected_by_default', 'split_discount', 'disable_variants', 'layout', 'color', 'radius', 'placements',
])]
class BundleOffer extends Model
{
    use GoesToTrash;

    /** @use HasFactory<BundleOfferFactory> */
    use HasFactory;

    public const PERCENT = 'percent';

    public const AMOUNT = 'amount';

    /** The price of the whole bundle is typed ("discount_value"), the discount follows. */
    public const FIXED_PRICE = 'fixed';

    /** Each product has its own price in the bundle (bundle_offer_items.price). */
    public const ITEM_PRICES = 'items';

    /** Highest price or amount typed in a bundle (FCFA): within the columns, above any real price. */
    public const MAX_PRICE = 100_000_000;

    /** @var array<string, string> */
    public const DISCOUNT_TYPES = [
        self::PERCENT => 'Pourcentage de remise',
        self::AMOUNT => 'Montant de remise (FCFA)',
        self::FIXED_PRICE => 'Prix total du bundle',
        self::ITEM_PRICES => 'Prix par produit',
    ];

    public const PLACEMENT_PRODUCT = 'product';

    public const PLACEMENT_HOME = 'home';

    /** @var array<string, array{label: string, main: string, soft: string, ink: string}> */
    public const COLORS = [
        'orange' => ['label' => 'Orange KOVA', 'main' => '#f85000', 'soft' => '#fff4ec', 'ink' => '#a33400'],
        'navy' => ['label' => 'Bleu nuit', 'main' => '#0a2448', 'soft' => '#eef3fb', 'ink' => '#0a2448'],
        'green' => ['label' => 'Vert', 'main' => '#0e7d42', 'soft' => '#e8f6ee', 'ink' => '#0b6435'],
        'gold' => ['label' => 'Or', 'main' => '#c69e3e', 'soft' => '#fbf3dc', 'ink' => '#7a5c14'],
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'discount_value' => 'integer',
            'hide_compare_price' => 'boolean',
            'selected_by_default' => 'boolean',
            'split_discount' => 'boolean',
            'disable_variants' => 'boolean',
            'radius' => 'integer',
            'placements' => 'array',
        ];
    }

    public function items(): HasMany
    {
        return $this->hasMany(BundleOfferItem::class)->orderBy('position')->orderBy('id');
    }

    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function shows(string $placement): bool
    {
        return in_array($placement, $this->placements ?? [], true);
    }

    /**
     * "25 %" or "5 000 FCFA", the saving written in the subtitle ({discount}). A bundle priced in total or product by
     * product shows the saving it makes, from its prices.
     *
     * @param  array{regular: int, saving: int}|null  $prices
     */
    public function discountLabel(?array $prices = null): string
    {
        return match (true) {
            $this->discount_type === self::AMOUNT => self::francs($this->discount_value),
            $this->discount_type === self::PERCENT => $this->discount_value.' %',
            $prices !== null && $prices['regular'] > 0 => (int) round($prices['saving'] / $prices['regular'] * 100).' %',
            default => '',
        };
    }

    /**
     * @param  array{regular: int, saving: int}|null  $prices
     */
    public function subtitleText(?array $prices = null): string
    {
        return trim(str_replace('{discount}', $this->discountLabel($prices), (string) ($this->subtitle ?: 'Économisez {discount}')));
    }

    private static function francs(int $amount): string
    {
        return number_format($amount, 0, ',', "\u{202F}").' FCFA';
    }

    /**
     * @return array{label: string, main: string, soft: string, ink: string}
     */
    public function palette(): array
    {
        return self::COLORS[$this->color] ?? self::COLORS['orange'];
    }
}
