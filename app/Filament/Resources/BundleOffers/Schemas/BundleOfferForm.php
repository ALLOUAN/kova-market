<?php

namespace App\Filament\Resources\BundleOffers\Schemas;

use App\Enums\SaleUnit;
use App\Models\BundleOffer;
use App\Models\BundleOfferItem;
use App\Models\Product;
use App\Services\Catalog\BundleOffers;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Slider;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * The bundle editor, as in EasySell: name, products and quantities, discount, texts, options and design on the left,
 * a live preview of what the shopper sees on the right.
 */
class BundleOfferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(['default' => 1, 'lg' => 5])
            ->components([
                Group::make([
                    Section::make()
                        ->columns(['default' => 1, 'sm' => 3])
                        ->schema([
                            TextInput::make('name')->label('Nom (interne)')->required()->maxLength(120)->columnSpan(['sm' => 2]),
                            Toggle::make('is_active')->label('Actif')->default(true)->onColor('success')->inline(false),
                        ]),
                    Section::make('Produits de ce bundle')
                        ->description('Au moins 2 produits vendus à la pièce. Le bundle s’affiche sur la page de chacun d’eux.')
                        ->schema([
                            Repeater::make('items')
                                ->relationship()
                                ->hiddenLabel()
                                ->schema([
                                    Select::make('product_id')
                                        ->label('Produit')
                                        ->options(fn () => Product::query()->where('sale_unit', SaleUnit::Piece)->orderBy('name')->pluck('name', 'id'))
                                        // Every product of the catalogue in the list, not Filament's first 50.
                                        ->optionsLimit(1000)
                                        ->searchable()
                                        ->required()
                                        ->distinct()
                                        ->live()
                                        // A product chosen: its normal price ready to be changed.
                                        ->afterStateUpdated(fn ($state, Set $set) => $set('price', self::normalPrice($state)))
                                        ->columnSpan(fn (Get $get) => $get('../../discount_type') === BundleOffer::ITEM_PRICES ? 3 : 5),
                                    TextInput::make('quantity')->label('Quantité')->integer()->minValue(1)->maxValue(20)->default(1)->required()->live(debounce: 400),
                                    // "Prix par produit": the price of one unit of this product in the bundle, at most its normal
                                    // price (a bundle never costs more than the products bought alone).
                                    TextInput::make('price')
                                        ->label('Prix dans le bundle')
                                        ->integer()
                                        // "39 999", "39.999" or "39,999" typed: the digits are kept.
                                        ->stripCharacters([' ', "\u{00A0}", "\u{202F}", '.', ','])
                                        ->minValue(0)
                                        ->maxValue(fn (Get $get) => self::normalPrice($get('product_id')) ?? BundleOffer::MAX_PRICE)
                                        ->validationMessages(['max' => 'Pas plus que le prix normal du produit (:max FCFA).'])
                                        ->suffix('FCFA')
                                        ->helperText(function (Get $get): string {
                                            $normal = self::normalPrice($get('product_id'));
                                            $typed = (int) preg_replace('/\D/', '', (string) $get('price'));

                                            return match (true) {
                                                $normal === null => 'Par article.',
                                                $typed > $normal => '⚠ Plus cher que le prix normal ('.number_format($normal, 0, ',', ' ').' FCFA) : baissez ce prix.',
                                                default => 'Prix normal : '.number_format($normal, 0, ',', ' ').' FCFA, par article.',
                                            };
                                        })
                                        ->required(fn (Get $get) => $get('../../discount_type') === BundleOffer::ITEM_PRICES)
                                        ->visible(fn (Get $get) => $get('../../discount_type') === BundleOffer::ITEM_PRICES)
                                        ->columnSpan(2)
                                        ->live(debounce: 400),
                                ])
                                ->columns(6)
                                ->orderColumn('position')
                                ->minItems(2)
                                ->maxItems(5)
                                ->defaultItems(2)
                                ->addActionLabel('Ajouter un produit')
                                ->live(),
                        ]),
                    Section::make('Remise')
                        ->columns(2)
                        ->schema([
                            Select::make('discount_type')
                                ->label('Type de remise')
                                ->options(BundleOffer::DISCOUNT_TYPES)
                                ->default(BundleOffer::PERCENT)
                                ->selectablePlaceholder(false)
                                ->helperText(fn (Get $get) => match ($get('discount_type')) {
                                    BundleOffer::FIXED_PRICE => 'Le prix de l’ensemble ; la remise est calculée sur le prix normal des produits.',
                                    BundleOffer::ITEM_PRICES => 'Modifiez le prix de chaque produit dans « Produits de ce bundle » : l’aperçu suit.',
                                    default => null,
                                })
                                ->live()
                                // "Prix par produit" chosen: each product starts at its normal price, ready to be lowered.
                                ->afterStateUpdated(function (?string $state, Get $get, Set $set): void {
                                    if ($state !== BundleOffer::ITEM_PRICES) {
                                        return;
                                    }

                                    foreach ($get('items') ?? [] as $key => $row) {
                                        if (blank($row['price'] ?? null) && filled($row['product_id'] ?? null)) {
                                            $set("items.{$key}.price", self::normalPrice($row['product_id']));
                                        }
                                    }
                                }),
                            TextInput::make('discount_value')
                                ->label(fn (Get $get) => match ($get('discount_type')) {
                                    BundleOffer::FIXED_PRICE => 'Prix total du bundle',
                                    BundleOffer::AMOUNT => 'Montant de la remise',
                                    default => 'Valeur de la remise',
                                })
                                ->integer()
                                ->minValue(1)
                                ->maxValue(fn (Get $get) => $get('discount_type') === BundleOffer::PERCENT ? 90 : BundleOffer::MAX_PRICE)
                                ->suffix(fn (Get $get) => $get('discount_type') === BundleOffer::PERCENT ? '%' : 'FCFA')
                                ->default(25)
                                ->required(fn (Get $get) => $get('discount_type') !== BundleOffer::ITEM_PRICES)
                                ->visible(fn (Get $get) => $get('discount_type') !== BundleOffer::ITEM_PRICES)
                                ->dehydrateStateUsing(fn ($state) => (int) $state)
                                ->live(debounce: 400),
                        ]),
                    Section::make('Textes')
                        ->columns(2)
                        ->schema([
                            TextInput::make('title')->label('Titre')->default('Le bundle complet')->required()->maxLength(60)->live(debounce: 400),
                            TextInput::make('subtitle')->label('Sous-titre')->default('Économisez {discount}')->helperText('{discount} affiche la remise.')->maxLength(80)->live(debounce: 400),
                            TextInput::make('tag')->label('Tag')->default('LE PLUS POPULAIRE')->maxLength(30)->live(debounce: 400),
                            TextInput::make('standard_label')->label('Libellé du produit seul')->default('Prix normal')->maxLength(40)->live(debounce: 400),
                        ]),
                    Section::make('Options')
                        ->schema([
                            Checkbox::make('hide_compare_price')->label('Masquer le prix barré.')->live(),
                            Checkbox::make('selected_by_default')->label('Sélectionner ce bundle par défaut.')->default(true)->live(),
                            Checkbox::make('split_discount')->label('Répartir la remise sur le prix de chaque produit.')->default(true)->live(),
                            Checkbox::make('disable_variants')->label('Désactiver le choix des variantes (si le produit en a).')->live(),
                        ]),
                    Section::make('Design')
                        ->columns(2)
                        ->schema([
                            ToggleButtons::make('layout')
                                ->label('Disposition')
                                ->options(['cards' => 'Cartes côte à côte', 'rows' => 'Lignes'])
                                ->icons(['cards' => Heroicon::OutlinedViewColumns, 'rows' => Heroicon::OutlinedBars3])
                                ->default('cards')
                                ->inline()
                                ->live(),
                            ToggleButtons::make('color')
                                ->label('Couleur')
                                ->options(collect(BundleOffer::COLORS)->map(fn (array $color) => $color['label'])->all())
                                ->default('orange')
                                ->inline()
                                ->live(),
                            Slider::make('radius')
                                ->label('Coins arrondis (px)')
                                ->range(0, 24)
                                ->step(1)
                                ->default(14)
                                ->tooltips()
                                ->fillTrack()
                                ->live(),
                            CheckboxList::make('placements')
                                ->label('Où afficher le bundle')
                                ->options([
                                    BundleOffer::PLACEMENT_PRODUCT => 'Sur la page de chacun de ses produits',
                                    BundleOffer::PLACEMENT_HOME => 'Dans le carrousel « Offres et bundles » de l’accueil',
                                ])
                                ->default([BundleOffer::PLACEMENT_PRODUCT])
                                ->required(),
                        ]),
                ])->columnSpan(['lg' => 3]),
                Section::make('Aperçu en direct')
                    ->schema([
                        View::make('filament.bundles.preview')->viewData(fn (Get $get) => self::preview($get)),
                    ])
                    ->columnSpan(['lg' => 2]),
            ]);
    }

    /**
     * The normal price of a product (its default variant, as in the bundle), or null.
     */
    private static function normalPrice(mixed $productId): ?int
    {
        return filled($productId) ? Product::with('defaultVariant')->find($productId)?->defaultVariant?->currentPrice() : null;
    }

    /**
     * The bundle as typed so far, priced as on the storefront, for the live preview.
     *
     * @return array<string, mixed>
     */
    private static function preview(Get $get): array
    {
        $rows = collect($get('items') ?? [])->filter(fn ($row) => filled($row['product_id'] ?? null))->values();
        $products = Product::query()->with(['defaultVariant', 'variants'])->whereKey($rows->pluck('product_id'))->get()->keyBy('id');

        $bundle = new BundleOffer([
            'discount_type' => $get('discount_type') ?: BundleOffer::PERCENT,
            'discount_value' => (int) $get('discount_value'),
            'title' => $get('title') ?: 'Le bundle complet',
            'subtitle' => $get('subtitle'),
            'tag' => $get('tag'),
            'standard_label' => $get('standard_label'),
            'hide_compare_price' => (bool) $get('hide_compare_price'),
            'split_discount' => (bool) $get('split_discount'),
            'layout' => $get('layout') ?: 'cards',
            'color' => $get('color') ?: 'orange',
            'radius' => (int) ($get('radius') ?? 14),
        ]);

        $items = $rows->filter(fn ($row) => $products->has((int) $row['product_id']) && $products[(int) $row['product_id']]->variants->isNotEmpty())
            ->values()
            ->map(function ($row, int $i) use ($products): BundleOfferItem {
                $item = new BundleOfferItem(['product_id' => (int) $row['product_id'], 'quantity' => max(1, (int) ($row['quantity'] ?? 1)), 'price' => filled($row['price'] ?? null) ? (int) $row['price'] : null]);
                $item->id = $i + 1;
                $item->setRelation('product', $products[(int) $row['product_id']]);

                return $item;
            });
        $bundle->setRelation('items', $items);

        return [
            'bundle' => $bundle,
            'prices' => $items->count() >= 2 ? app(BundleOffers::class)->prices($bundle) : null,
        ];
    }
}
