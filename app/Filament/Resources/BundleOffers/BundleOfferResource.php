<?php

namespace App\Filament\Resources\BundleOffers;

use App\Enums\Permission;
use App\Filament\Concerns\AuthorizesWithPermission;
use App\Filament\Resources\BundleOffers\Pages\CreateBundleOffer;
use App\Filament\Resources\BundleOffers\Pages\EditBundleOffer;
use App\Filament\Resources\BundleOffers\Pages\ListBundleOffers;
use App\Filament\Resources\BundleOffers\Schemas\BundleOfferForm;
use App\Filament\Resources\BundleOffers\Tables\BundleOffersTable;
use App\Models\BundleOffer;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * "Bundles" (Catalogue › Produits › Offres et bundles), as in EasySell: several products offered together at a
 * reduced price on the page of each of them. Reached from the "Offres et bundles" page, not from the menu.
 */
class BundleOfferResource extends Resource
{
    use AuthorizesWithPermission;

    protected static ?string $model = BundleOffer::class;

    protected static ?string $slug = 'bundles';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGift;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'bundle';

    protected static ?string $pluralModelLabel = 'bundles';

    protected static ?string $recordTitleAttribute = 'name';

    protected static function managePermission(): Permission
    {
        return Permission::ManageCatalog;
    }

    public static function getBreadcrumb(): string
    {
        return 'Bundles';
    }

    public static function form(Schema $schema): Schema
    {
        return BundleOfferForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BundleOffersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBundleOffers::route('/'),
            'create' => CreateBundleOffer::route('/creer'),
            'edit' => EditBundleOffer::route('/{record}/modifier'),
        ];
    }
}
