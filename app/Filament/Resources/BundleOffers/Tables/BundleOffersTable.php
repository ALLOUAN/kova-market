<?php

namespace App\Filament\Resources\BundleOffers\Tables;

use App\Models\BundleOffer;
use App\Services\Catalog\BundleOffers;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class BundleOffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('items'))
            ->defaultSort('id', 'desc')
            ->columns([
                ToggleColumn::make('is_active')->label('Statut'),
                TextColumn::make('name')
                    ->label('Nom')
                    ->weight('bold')
                    ->searchable()
                    ->description(fn (BundleOffer $record) => 'Appliqué à '.$record->items_count.' produit'.($record->items_count > 1 ? 's' : '')),
                TextColumn::make('stats')
                    ->label('30 derniers jours')
                    ->state(function (BundleOffer $record): string {
                        $stats = app(BundleOffers::class)->stats($record);

                        return "{$stats['views']} affichages · {$stats['orders']} commande".($stats['orders'] > 1 ? 's' : '')
                            .' · '.number_format($stats['conversion'], 2, ',', ' ').' % de conversion · '.Money::format($stats['revenue']).' de ventes';
                    })
                    ->color('gray'),
            ])
            ->recordActions([
                Action::make('duplicate')
                    ->label('Dupliquer')
                    ->icon('heroicon-o-document-duplicate')
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Dupliquer')
                    ->action(function (BundleOffer $record): void {
                        // "items_count" comes from the list's query, not from the table: left out of the copy.
                        $copy = $record->replicate(['items_count'])->fill(['name' => $record->name.' (copie)', 'is_active' => false]);
                        $copy->save();
                        $record->items->each(fn ($item) => $copy->items()->create($item->only(['product_id', 'quantity', 'position'])));
                        Notification::make()->title('Bundle dupliqué (désactivé)')->success()->send();
                    }),
                EditAction::make()->iconButton()->tooltip('Modifier'),
                DeleteAction::make()->iconButton()->tooltip('Supprimer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()->label('Supprimer la sélection')])->label('Actions sur la sélection')->button(),
            ])
            ->emptyStateIcon('heroicon-o-gift')
            ->emptyStateHeading('Aucun bundle')
            ->emptyStateDescription('Créez un bundle : plusieurs produits vendus ensemble à prix réduit, proposés sur la page de chacun d’eux.');
    }
}
