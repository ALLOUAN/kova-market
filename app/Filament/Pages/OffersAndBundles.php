<?php

namespace App\Filament\Pages;

use App\Enums\Permission;
use App\Filament\Resources\Bundles\BundleResource;
use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use App\Models\Product;
use App\Models\QuantityOffer;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * "Offres et bundles" (Catalogue › Produits): the two ways to raise the average basket, as in Easy Sell COD Form —
 * quantity offers ("2 achetés : −10 % sur chacun") and bundles (several products sold together at a reduced price,
 * the store's packs).
 */
class OffersAndBundles extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Catalogue';

    protected static ?string $navigationParentItem = 'Produits';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Offres et bundles';

    protected static ?string $title = 'Offres et bundles de quantité';

    protected static ?string $slug = 'offres-et-bundles';

    protected string $view = 'filament.pages.offers-and-bundles';

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->canAny([Permission::ManageCatalog->value, Permission::ManagePromotions->value]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $user = auth()->user();

        return [
            'offers' => [
                'count' => QuantityOffer::query()->running()->count(),
                'url' => $user->can(Permission::ManageCatalog->value) ? QuantityOfferResource::getUrl('index') : null,
                'create' => $user->can(Permission::ManageCatalog->value) ? QuantityOfferResource::getUrl('create') : null,
            ],
            'bundles' => [
                'count' => Product::query()->where('is_bundle', true)->where('is_active', true)->count(),
                'url' => $user->can(Permission::ManagePromotions->value) ? BundleResource::getUrl('index') : null,
                'create' => $user->can(Permission::ManagePromotions->value) ? BundleResource::getUrl('create') : null,
            ],
        ];
    }
}
