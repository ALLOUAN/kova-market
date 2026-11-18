<?php

namespace App\Filament\Resources\QuantityOffers;

use App\Enums\Permission;
use App\Filament\Concerns\AuthorizesWithPermission;
use App\Filament\Resources\QuantityOffers\Pages\CreateQuantityOffer;
use App\Filament\Resources\QuantityOffers\Pages\EditQuantityOffer;
use App\Filament\Resources\QuantityOffers\Pages\ListQuantityOffers;
use App\Filament\Resources\QuantityOffers\Schemas\QuantityOfferForm;
use App\Filament\Resources\QuantityOffers\Tables\QuantityOffersTable;
use App\Models\QuantityOffer;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * "Offres de quantité" (Catalogue › Produits › Offres et bundles): the more of a product the customer buys, the less
 * each one costs. Reached from the "Offres et bundles" page, not from the menu.
 */
class QuantityOfferResource extends Resource
{
    use AuthorizesWithPermission;

    protected static ?string $model = QuantityOffer::class;

    protected static ?string $slug = 'offres-de-quantite';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $modelLabel = 'offre de quantité';

    protected static ?string $pluralModelLabel = 'offres de quantité';

    protected static ?string $recordTitleAttribute = 'name';

    protected static function managePermission(): Permission
    {
        return Permission::ManageCatalog;
    }

    public static function getBreadcrumb(): string
    {
        return 'Offres de quantité';
    }

    public static function form(Schema $schema): Schema
    {
        return QuantityOfferForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return QuantityOffersTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListQuantityOffers::route('/'),
            'create' => CreateQuantityOffer::route('/creer'),
            'edit' => EditQuantityOffer::route('/{record}/modifier'),
        ];
    }
}
