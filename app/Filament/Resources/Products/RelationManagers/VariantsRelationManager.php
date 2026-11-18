<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Enums\SaleUnit;
use App\Enums\StockMovementReason;
use App\Filament\Support\QuantityInput;
use App\Models\AttributeValue;
use App\Models\Product;
use App\Models\ProductAttribute;
use App\Models\ProductVariant;
use App\Services\Catalog\StockManager;
use App\Services\Catalog\VariantGenerator;
use App\Support\Money;
use App\Support\SaleQuantity;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;

/**
 * Variants of a product (F-035): attribute values, SKU, prices and stock. Stock is never typed over:
 * it changes through "Ajuster le stock", which records a stock movement (F-103).
 */
class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Variantes';

    protected static ?string $modelLabel = 'variante';

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Select::make('attributeValues')
                    ->label('Caractéristiques de la variante')
                    ->helperText('Une valeur par attribut, par exemple « Couleur : Noir » et « Capacité : 128 Go ». Vide pour un modèle unique.')
                    ->relationship('attributeValues', 'value', fn (Builder $query) => $query->with('attribute')->orderBy('attribute_id')->orderBy('position'))
                    ->getOptionLabelFromRecordUsing(fn (AttributeValue $record) => $record->label())
                    ->multiple()
                    ->preload()
                    // A value missing from the list is created here, with its option if new ("Modèle : Col V").
                    ->createOptionForm([
                        TextInput::make('option')->label('Nom de l’option')->placeholder('Taille, Couleur, Modèle…')->datalist(fn () => ProductAttribute::query()->orderBy('position')->pluck('name')->all())->required()->maxLength(60),
                        TextInput::make('value')->label('Valeur')->required()->maxLength(100),
                    ])
                    ->createOptionUsing(fn (array $data): int => app(VariantGenerator::class)->value(trim($data['option']), trim($data['value']))->getKey())
                    ->createOptionModalHeading('Nouvelle valeur d’option')
                    ->rule(fn (?ProductVariant $record): Closure => $this->uniqueCombinationRule($record))
                    ->columnSpanFull(),
                TextInput::make('sku')
                    ->label('Référence (SKU)')
                    ->required()
                    ->maxLength(64)
                    ->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->default(fn () => $this->nextSku()),
                TextInput::make('barcode')
                    ->label('Codes-barres')
                    ->placeholder('ISBN, UPC, code GTIN, etc.')
                    ->maxLength(64),
                QuantityInput::make('low_stock_threshold', 'Seuil d’alerte de stock', fn () => $this->unit())
                    ->helperText(fn () => 'Vide : '.$this->rules()->format(config('storefront.product_card.limited_stock_threshold') * $this->unit()->factor()).' (réglage général).'),
                TextInput::make('price')
                    ->label(fn () => 'Prix de vente'.$this->rules()->priceSuffix())
                    ->integer()
                    ->minValue(0)
                    ->suffix('FCFA')
                    ->required()
                    ->default(fn () => $this->getOwnerRecord()->defaultVariant?->price),
                TextInput::make('compare_at_price')
                    ->label('Prix barré')
                    ->helperText('Prix normal. Le prix de vente devient alors un prix promotionnel.')
                    ->integer()
                    ->minValue(0)
                    ->suffix('FCFA')
                    ->gt('price'),
                // F-090: outside these dates the customer pays the crossed-out (normal) price.
                DateTimePicker::make('sale_starts_at')
                    ->label('Promotion à partir du')
                    ->helperText('Vide : dès maintenant.')
                    ->seconds(false),
                DateTimePicker::make('sale_ends_at')
                    ->label('Promotion jusqu’au')
                    ->helperText('Vide : sans fin. Après cette date, le prix barré s’applique.')
                    ->seconds(false)
                    ->after('sale_starts_at'),
                QuantityInput::make('opening_stock', 'Stock initial', fn () => $this->unit())
                    ->default(0)
                    ->required()
                    ->visibleOn('create'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('attributeValues'))
            ->recordTitle(fn (ProductVariant $record) => "{$record->sku} — {$record->label()}")
            ->columns([
                TextColumn::make('sku')->label('Référence')->searchable(),
                TextColumn::make('label')->label('Variante')->state(fn (ProductVariant $record) => $record->label()),
                TextColumn::make('price')
                    ->label('Prix actuel')
                    ->state(fn (ProductVariant $record) => $record->currentPrice())
                    ->formatStateUsing(fn (int $state) => Money::format($state))
                    ->description(fn (ProductVariant $record) => match (true) {
                        ! $record->hasSale() => null,
                        $record->saleIsRunning() => 'Promo, au lieu de '.Money::format($record->compare_at_price)
                            .($record->sale_ends_at ? ' jusqu’au '.$record->sale_ends_at->format('d/m/Y H:i') : ''),
                        (bool) $record->sale_starts_at?->isFuture() => 'Promo à '.Money::format($record->price).' dès le '.$record->sale_starts_at->format('d/m/Y H:i'),
                        default => 'Promo terminée',
                    }),
                TextColumn::make('stock')
                    ->label('Stock')
                    ->formatStateUsing(fn (int $state) => $this->getOwnerRecord()->track_stock === false ? 'Non suivi' : $this->rules()->format($state))
                    ->badge()
                    ->color(fn (ProductVariant $record) => match (true) {
                        $record->stock === 0 => 'danger',
                        $record->isLowOnStock() => 'warning',
                        default => 'success',
                    }),
                IconColumn::make('is_default')->label('Par défaut')->boolean(),
            ])
            ->headerActions([
                $this->optionsAction(),
                CreateAction::make()
                    ->label('Ajouter une variante')
                    ->using(fn (array $data): Model => app(StockManager::class)->createVariant(
                        $this->getOwnerRecord(),
                        Arr::except($data, ['opening_stock', 'attributeValues']),
                        (int) $data['opening_stock'],
                        auth()->user(),
                    )),
            ])
            ->recordActions([
                Action::make('adjustStock')
                    ->label('Ajuster le stock')
                    ->icon('heroicon-o-arrows-up-down')
                    ->hidden(fn () => $this->getOwnerRecord()->track_stock === false)
                    ->modalHeading(fn (ProductVariant $record) => "Stock de {$record->sku}")
                    ->modalDescription(fn (ProductVariant $record) => 'Stock actuel : '.$this->rules()->format($record->stock).'. Indiquez la quantité réellement disponible.')
                    ->schema([
                        QuantityInput::make('counted', 'Nouvelle quantité en stock', fn () => $this->unit())
                            ->required()
                            ->default(fn (ProductVariant $record) => $record->stock),
                        Select::make('reason')
                            ->label('Motif')
                            ->options(StockMovementReason::manualOptions())
                            ->default(StockMovementReason::Adjustment->value)
                            ->required(),
                        TextInput::make('note')
                            ->label('Commentaire')
                            ->placeholder('Inventaire, casse, réception fournisseur…')
                            ->maxLength(255),
                    ])
                    ->action(function (ProductVariant $record, array $data): void {
                        $movement = app(StockManager::class)->setTo(
                            $record,
                            (int) $data['counted'],
                            StockMovementReason::from($data['reason']),
                            auth()->user(),
                            $data['note'] ?? null,
                        );

                        Notification::make()
                            ->title($movement ? 'Stock mis à jour : '.$this->rules()->format($movement->stock_after) : 'Stock inchangé')
                            ->success()
                            ->send();
                    }),
                EditAction::make(),
                // The default variant stays; a variant with sales or adjustments keeps its history.
                DeleteAction::make()
                    ->hidden(fn (ProductVariant $record) => $record->is_default
                        || $record->stockMovements()->where('reason', '!=', StockMovementReason::Initial)->exists()),
            ]);
    }

    /**
     * "Ajouter des options": free options as on Shopify (option name, then its values), any name and any value; the
     * variants of every combination are created at once (App\Services\Catalog\VariantGenerator).
     */
    private function optionsAction(): Action
    {
        $existingNames = fn () => ProductAttribute::query()->orderBy('position')->pluck('name')->all();

        return Action::make('options')
            ->label('Ajouter des options')
            ->icon('heroicon-o-plus-circle')
            ->color('primary')
            ->hidden(fn () => (bool) $this->getOwnerRecord()->is_bundle)
            ->modalHeading('Options du produit')
            ->modalDescription('Ajoutez les options comme la taille, la couleur ou le modèle, avec les valeurs que vous voulez. Une variante est créée pour chaque combinaison (2 tailles × 2 modèles = 4 variantes) ; vous réglez ensuite le prix et le stock de chacune.')
            ->modalSubmitActionLabel('Créer les variantes')
            ->modalWidth('3xl')
            ->fillForm(fn () => [
                'options' => [['name' => null, 'values' => []]],
                'price' => $this->getOwnerRecord()->defaultVariant?->price ?? $this->getOwnerRecord()->price,
                'replace_single' => true,
            ])
            ->schema([
                Repeater::make('options')
                    ->hiddenLabel()
                    ->schema([
                        TextInput::make('name')
                            ->label('Nom de l’option')
                            ->placeholder('Taille, Couleur, Modèle…')
                            ->datalist($existingNames)
                            ->live(onBlur: true)
                            ->required()
                            ->maxLength(60),
                        TagsInput::make('values')
                            ->label('Valeurs de l’option')
                            ->placeholder('Tapez une valeur puis Entrée')
                            ->suggestions(fn (Get $get) => AttributeValue::query()
                                ->whereHas('attribute', fn (Builder $query) => $query->whereRaw('LOWER(name) = ?', [mb_strtolower((string) $get('name'))]))
                                ->orderBy('position')
                                ->pluck('value')
                                ->all())
                            ->splitKeys(['Tab', ','])
                            ->required(),
                    ])
                    ->columns(1)
                    ->minItems(1)
                    ->maxItems(3)
                    ->reorderable(false)
                    ->addActionLabel('Ajouter une autre option'),
                TextInput::make('price')
                    ->label(fn () => 'Prix de chaque nouvelle variante'.$this->rules()->priceSuffix())
                    ->integer()
                    ->minValue(0)
                    ->suffix('FCFA')
                    ->required(),
                QuantityInput::make('opening_stock', 'Stock initial de chaque nouvelle variante', fn () => $this->unit())
                    ->default(0)
                    ->hidden(fn () => $this->getOwnerRecord()->track_stock === false),
                Toggle::make('replace_single')
                    ->label('Remplacer la variante unique actuelle (sans option)')
                    ->helperText('Seulement si elle n’a jamais été commandée.')
                    ->visible(fn () => $this->getOwnerRecord()->variants()->count() === 1 && $this->getOwnerRecord()->variants()->first()?->attributeValues()->doesntExist()),
            ])
            ->action(function (array $data): void {
                $count = app(VariantGenerator::class)->generate(
                    $this->getOwnerRecord(),
                    array_values($data['options'] ?? []),
                    (int) $data['price'],
                    (int) ($data['opening_stock'] ?? 0),
                    (bool) ($data['replace_single'] ?? false),
                    auth()->user(),
                );

                $count > 0
                    ? Notification::make()->title("{$count} variante(s) créée(s)")->body('Réglez maintenant le prix et le stock de chacune si besoin.')->success()->send()
                    : Notification::make()->title('Aucune nouvelle variante')->body('Ces combinaisons existent déjà pour ce produit.')->warning()->send();
            });
    }

    /**
     * One value per attribute, and no two variants of the product with the same combination.
     */
    private function uniqueCombinationRule(?ProductVariant $record): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($record): void {
            $values = AttributeValue::query()->whereKey((array) $value)->get();

            if ($values->pluck('attribute_id')->duplicates()->isNotEmpty()) {
                $fail('Choisissez une seule valeur par attribut.');

                return;
            }

            $wanted = $values->pluck('id')->sort()->values()->all();

            $taken = $this->getOwnerRecord()->variants()
                ->with('attributeValues')
                ->when($record, fn (Builder $query) => $query->whereKeyNot($record->getKey()))
                ->get()
                ->contains(fn (ProductVariant $variant) => $variant->attributeValues->pluck('id')->sort()->values()->all() === $wanted);

            if ($taken) {
                $fail('Une variante avec ces caractéristiques existe déjà pour ce produit.');
            }
        };
    }

    /** The product's sale unit: stock, thresholds and prices of its variants are in that unit. */
    private function unit(): SaleUnit
    {
        return $this->rules()->unit;
    }

    private function rules(): SaleQuantity
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();

        return $product->saleQuantity();
    }

    private function nextSku(): string
    {
        /** @var Product $product */
        $product = $this->getOwnerRecord();

        return StockManager::defaultSku($product).'-'.($product->variants()->count() + 1);
    }
}
