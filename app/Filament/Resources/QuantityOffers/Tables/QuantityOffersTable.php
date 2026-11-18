<?php

namespace App\Filament\Resources\QuantityOffers\Tables;

use App\Models\QuantityOffer;
use App\Services\Catalog\QuantityOffers;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class QuantityOffersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount('products'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('name')->label('Offre')->weight('bold')->searchable(),
                TextColumn::make('tiers')
                    ->label('Paliers')
                    ->state(fn (QuantityOffer $record) => collect($record->sortedTiers())->map(fn (array $tier) => $tier['quantity'].' articles : '.QuantityOffers::discountLabel($tier))->all())
                    ->listWithLineBreaks()
                    ->bulleted(),
                TextColumn::make('products_count')
                    ->label('Produits')
                    ->formatStateUsing(fn (int $state, QuantityOffer $record) => $record->applies_to_all ? 'Tous (à la pièce)' : $state)
                    ->badge()
                    ->color('gray'),
                TextColumn::make('ends_at')
                    ->label('Période')
                    ->state(fn (QuantityOffer $record) => match (true) {
                        $record->starts_at?->isFuture() => 'Dès le '.$record->starts_at->format('d/m/Y H:i'),
                        $record->ends_at?->isPast() => 'Terminée le '.$record->ends_at->format('d/m/Y'),
                        $record->ends_at !== null => 'Jusqu’au '.$record->ends_at->format('d/m/Y H:i'),
                        default => 'Sans fin',
                    }),
                ToggleColumn::make('is_active')->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->iconButton()->tooltip('Modifier'),
                DeleteAction::make()->iconButton()->tooltip('Supprimer'),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()->label('Supprimer la sélection')])->label('Actions sur la sélection')->button(),
            ])
            ->emptyStateIcon('heroicon-o-tag')
            ->emptyStateHeading('Aucune offre de quantité')
            ->emptyStateDescription('Créez une offre : « 2 achetés : −10 % sur chacun », « 3 achetés : −15 % »… Le client choisit sa quantité directement sur la page produit.');
    }
}
