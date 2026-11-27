<?php

namespace App\Filament\Resources\QuantityOffers\Schemas;

use App\Enums\SaleUnit;
use App\Models\QuantityOffer;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Builder;

class QuantityOfferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Offre')
                    ->columnSpan(2)
                    ->schema([
                        TextInput::make('name')
                            ->label('Titre affiché au client')
                            ->placeholder('Achetez plus, payez moins')
                            ->helperText('Il s’affiche au-dessus des choix sur la page produit.')
                            ->required()
                            ->maxLength(80),
                        Repeater::make('tiers')
                            ->label('Paliers')
                            ->helperText('À partir de quelle quantité, et quelle remise. « En FCFA sur le total » : une remise unique sur le montant du palier (2 × 10 000 − 2 000 = 18 000 FCFA). « En FCFA par article » : retirée de chaque article (2 × 8 000 = 16 000 FCFA). « 1 article » au prix normal est toujours proposé en premier.')
                            ->schema([
                                TextInput::make('quantity')->label('À partir de')->integer()->minValue(2)->maxValue(99)->suffix('articles')->required(),
                                Select::make('type')->label('Remise')->options([
                                    QuantityOffer::PERCENT => 'En %',
                                    QuantityOffer::AMOUNT_TOTAL => 'En FCFA sur le total',
                                    QuantityOffer::AMOUNT => 'En FCFA par article',
                                ])->default(QuantityOffer::PERCENT)->selectablePlaceholder(false)->required()->live(),
                                TextInput::make('value')
                                    ->label('Valeur')
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(fn (Get $get) => $get('type') === QuantityOffer::PERCENT ? 90 : 10_000_000)
                                    ->suffix(fn (Get $get) => $get('type') === QuantityOffer::PERCENT ? '%' : 'FCFA')
                                    ->required(),
                                TextInput::make('badge')->label('Badge (facultatif)')->placeholder('Le plus populaire')->maxLength(30),
                            ])
                            ->table([
                                TableColumn::make('À partir de')->markAsRequired(),
                                TableColumn::make('Remise')->markAsRequired(),
                                TableColumn::make('Valeur')->markAsRequired(),
                                TableColumn::make('Badge'),
                            ])
                            ->default([
                                ['quantity' => 2, 'type' => QuantityOffer::PERCENT, 'value' => 10, 'badge' => 'Le plus populaire'],
                                ['quantity' => 3, 'type' => QuantityOffer::PERCENT, 'value' => 15, 'badge' => 'Meilleure offre'],
                            ])
                            ->minItems(1)
                            ->maxItems(5)
                            ->reorderable(false)
                            ->addActionLabel('Ajouter un palier')
                            ->rule(fn () => function (string $attribute, mixed $value, \Closure $fail): void {
                                $quantities = collect($value)->pluck('quantity')->map(fn ($quantity) => (int) $quantity);

                                if ($quantities->duplicates()->isNotEmpty()) {
                                    $fail('Deux paliers ne peuvent pas commencer à la même quantité.');
                                }
                            }),
                    ]),
                Section::make('Produits et dates')
                    ->schema([
                        Toggle::make('is_active')->label('Offre active')->default(true),
                        Toggle::make('applies_to_all')
                            ->label('Tous les produits vendus à la pièce')
                            ->helperText('Sinon, choisissez les produits ci-dessous. Une offre propre à un produit passe avant une offre sur tous les produits.')
                            ->live(),
                        Select::make('products')
                            ->label('Produits concernés')
                            ->relationship('products', 'name', fn (Builder $query) => $query->where('sale_unit', SaleUnit::Piece)->orderBy('name'))
                            ->multiple()
                            ->searchable()
                            ->preload()
                            ->required(fn (Get $get) => ! $get('applies_to_all'))
                            ->hidden(fn (Get $get) => (bool) $get('applies_to_all')),
                        DateTimePicker::make('starts_at')->label('Début')->helperText('Vide : dès maintenant.')->seconds(false),
                        DateTimePicker::make('ends_at')->label('Fin')->helperText('Vide : sans fin.')->seconds(false)->after('starts_at'),
                    ]),
            ]);
    }
}
