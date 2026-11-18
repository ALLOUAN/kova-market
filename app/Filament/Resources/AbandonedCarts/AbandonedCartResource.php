<?php

namespace App\Filament\Resources\AbandonedCarts;

use App\Enums\Permission;
use App\Filament\Concerns\AuthorizesWithPermission;
use App\Filament\Resources\AbandonedCarts\Pages\ListAbandonedCarts;
use App\Filament\Resources\AbandonedCarts\Tables\AbandonedCartsTable;
use App\Models\Cart;
use App\Services\Cart\AbandonedCarts;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * "Paniers abandonnés" (Ventes): carts left with articles and no order (App\Services\Cart\AbandonedCarts). Each one
 * can be reminded on WhatsApp with the message written here, and the people behind them exported as a Meta
 * advertising audience for retargeting.
 */
class AbandonedCartResource extends Resource
{
    use AuthorizesWithPermission;

    protected static ?string $model = Cart::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Ventes';

    protected static ?string $navigationLabel = 'Paniers abandonnés';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'paniers-abandonnes';

    protected static ?string $modelLabel = 'panier abandonné';

    protected static ?string $pluralModelLabel = 'paniers abandonnés';

    public static function getBreadcrumb(): string
    {
        return 'Paniers abandonnés';
    }

    protected static function managePermission(): Permission
    {
        return Permission::ManageOrders;
    }

    protected static function viewPermission(): Permission
    {
        return Permission::ViewOrders;
    }

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * @return Builder<Cart>
     */
    public static function getEloquentQuery(): Builder
    {
        return app(AbandonedCarts::class)->query();
    }

    /**
     * Abandoned carts with a phone number, not reminded yet.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = app(AbandonedCarts::class)->query()
            ->whereNull('reminded_at')
            ->where(fn (Builder $query) => $query->whereNotNull('contact_phone')->orWhereHas('user', fn (Builder $query) => $query->whereNotNull('phone')))
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Paniers à relancer';
    }

    public static function table(Table $table): Table
    {
        return AbandonedCartsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAbandonedCarts::route('/'),
        ];
    }
}
