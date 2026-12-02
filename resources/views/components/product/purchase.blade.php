@props(['product', 'variants', 'options', 'prefix' => 'product', 'open' => null])

@php
    $default = $product->variants->first();
    $rules = $product->saleQuantity();
@endphp

{{-- Price, stock, variant selector and cart form of a product (F-035, F-036); storefront.js keeps them in step
     with the selected variant. Used by the product page and the quick view, hence the id prefix. --}}
<div data-purchase data-variants='@json($variants)' data-limited-stock="{{ config('storefront.product_card.limited_stock_threshold') }}">
    <div class="pricing-part mb--16" data-product-price>
        <del class="price-text" data-compare @if (! $default?->currentComparePrice()) hidden @endif>{{ $default?->currentComparePrice() ? \App\Support\Money::format($default->currentComparePrice()) : '' }}</del>
        <span class="price-text h4" data-price>{{ \App\Support\Money::format($default?->currentPrice() ?? $product->price) }}</span>
        @if ($rules->priceSuffix())
            <span class="kova-price-unit">{{ $rules->priceSuffix() }}</span>
        @endif
    </div>
    @if ($rules->unit->isMeasured())
        <p class="b4 mb--8"><i class="fa-regular fa-scale-balanced mr--4"></i> Vendu {{ $rules->unit === \App\Enums\SaleUnit::Kilogram ? 'au poids' : 'au volume' }}, par {{ $rules->format($rules->step()) }} à partir de {{ $rules->format($rules->minimum()) }}.</p>
    @endif
    <p class="b3 mb--8" data-stock></p>
    <p class="b4 mb--24">Réf. : <span data-sku>{{ $default?->sku }}</span></p>

    @foreach ($options as $attribute => $values)
        <fieldset class="mb--16">
            <legend class="b2 rbt-text-bold mb--8">{{ $attribute }}</legend>
            <div class="d-flex flex-wrap gap-2">
                @foreach ($values as $value)
                    <input type="radio" class="btn-check" name="{{ $prefix }}-attribute-{{ $value->attribute_id }}" id="{{ $prefix }}-value-{{ $value->id }}" value="{{ $value->id }}" data-variant-option @checked($default?->attributeValues->contains($value))>
                    <label class="rbt-btn rbt-btn-border rbt-btn-sm" for="{{ $prefix }}-value-{{ $value->id }}">
                        @if ($value->color_hex)
                            <span class="d-inline-block rounded-circle border align-middle mr--4" style="width: 14px; height: 14px; background: {{ $value->color_hex }}"></span>
                        @endif
                        {{ $value->value }}
                    </label>
                @endforeach
            </div>
        </fieldset>
    @endforeach

    {{-- Quantity offer ("Offres et bundles"): one choice per tier, picking one sets the quantity below. Prices of the
         selected variant, worked out again in the page when another variant is chosen. --}}
    @php
        $offers = app(\App\Services\Catalog\QuantityOffers::class);
        $offerChoices = $default ? $offers->choices($product, $default) : [];
        // A tier chosen on the home page carousel arrives as ?quantite=3: that tier is picked, its quantity set.
        $chosenQuantity = collect($offerChoices)->pluck('quantity')->contains($asked = request()->integer('quantite')) ? $asked : null;
    @endphp
    @if ($offerChoices !== [])
        <fieldset class="kova-offer mt--24" data-quantity-offer data-tiers='@json($offers->offerFor($product)->sortedTiers())'>
            <legend class="kova-offer__title"><i class="fa-solid fa-gift" aria-hidden="true"></i> {{ $offers->offerFor($product)->name }}</legend>
            @foreach ($offerChoices as $choice)
                <label class="kova-offer__choice">
                    <input type="radio" name="{{ $prefix }}-offer" value="{{ $choice['quantity'] }}" data-offer-quantity @checked($chosenQuantity ? $choice['quantity'] === $chosenQuantity : $loop->first)>
                    <span class="kova-offer__radio" aria-hidden="true"></span>
                    <span class="kova-offer__text">
                        <strong>{{ $choice['quantity'] }} article{{ $choice['quantity'] > 1 ? 's' : '' }}</strong>
                        @if ($choice['saving'])
                            <span class="kova-offer__saving" data-offer-saving>{{ $choice['saving_text'] }}</span>
                        @endif
                    </span>
                    @if ($choice['badge'])
                        <span class="kova-offer__badge">{{ $choice['badge'] }}</span>
                    @endif
                    <span class="kova-offer__price">
                        <strong data-offer-total>@money($choice['total'])</strong>
                        {{-- The normal price (the "Prix barré" of a promotion, else the price) times the quantity. --}}
                        <del data-offer-regular @if ($choice['regular'] <= $choice['total']) hidden @endif>@money($choice['regular'])</del>
                    </span>
                </label>
            @endforeach
        </fieldset>
    @endif

    {{-- "Acheter maintenant": the choice made here, straight to the order form (this product alone); "Ajouter au panier": the cart. --}}
    <form method="POST" action="{{ route('cart.items.store') }}" data-cart-form class="d-flex flex-wrap align-items-center gap-3 mt--24">
        @csrf
        <input type="hidden" name="variant_id" value="{{ $default?->id }}" data-variant-id>
        @if ($open)
            <input type="hidden" name="open" value="{{ $open }}">
        @endif
        {{-- Bundles holding this product (Offres et bundles › Bundles): the product alone or a bundle, chosen here;
             a bundle chosen, the buttons below add all its products at the bundle price. --}}
        @php
            $bundleOffers = app(\App\Services\Catalog\BundleOffers::class);
            $productBundles = $default ? $bundleOffers->forProduct($product) : collect();
        @endphp
        @if ($productBundles->isNotEmpty())
            @include('components.product.bundle-choice', ['bundles' => $productBundles, 'bundleOffers' => $bundleOffers, 'default' => $default, 'prefix' => $prefix])
        @endif
        <label class="visually-hidden" for="{{ $prefix }}-quantity">Quantité</label>
        <x-product.quantity-field :rules="$rules" :id="$prefix.'-quantity'" :stock="$default?->stock" :value="$chosenQuantity"
            :price="$product->variants->count() === 1 ? $default?->currentPrice() : null"
            :style="$rules->unit->isMeasured() ? 'width: auto; min-width: 190px' : 'width: 90px'" data-quantity />
        @if ($rules->unit !== \App\Enums\SaleUnit::Piece && ! $rules->unit->isMeasured())
            <span class="b3">{{ $rules->unit->symbol($rules->localLabel) }}</span>
        @endif
        {{-- "Acheter maintenant" first, then "Ajouter au panier". --}}
        <button type="submit" name="buy_now" value="1" class="rbt-btn" data-buy @disabled(! $default || $default->stock === 0)>Acheter maintenant</button>
        <button type="submit" class="rbt-btn rbt-btn-border" data-buy @disabled(! $default || $default->stock === 0)>Ajouter au panier</button>
    </form>

    {{-- Why pay online, right under the buy buttons, where the shopper decides. --}}
    <x-pay-perks class="mt--20" />

    {{-- The bundles this product belongs to ("Offres et bundles"): bought together for less, added to the cart in one
         click (the pack's own variant). --}}
    @php($productBundles = app(\App\Services\Catalog\ProductBundles::class)->containing($product))
    @if ($productBundles !== [])
        <div class="kova-bundle-offers mt--24">
            <p class="kova-offer__title"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> Achetez-le en bundle</p>
            @foreach ($productBundles as $bundle)
                <div class="kova-bundle-offer">
                    <a class="kova-bundle-offer__img" href="{{ $bundle['product']->url() }}">
                        <img src="{{ asset($bundle['product']->image) }}" alt="{{ $bundle['product']->name }}" loading="lazy" decoding="async">
                    </a>
                    <div class="kova-bundle-offer__text">
                        <a class="kova-bundle-offer__name" href="{{ $bundle['product']->url() }}">{{ $bundle['product']->name }}</a>
                        <span class="kova-bundle-offer__contents">{{ $bundle['contents'] }}</span>
                        <span class="kova-bundle-offer__prices">
                            <strong>@money($bundle['price'])</strong>
                            @if ($bundle['regular'] > $bundle['price'])
                                <del>@money($bundle['regular'])</del>
                            @endif
                        </span>
                    </div>
                    @if ($bundle['saving'])
                        <span class="kova-offer__badge">−{{ $bundle['saving'] }} %</span>
                    @endif
                    <form method="POST" action="{{ route('cart.items.store') }}">
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $bundle['variant_id'] }}">
                        <input type="hidden" name="quantity" value="1">
                        <button type="submit" class="kova-bundle-offer__btn" aria-label="Ajouter le bundle {{ $bundle['product']->name }} au panier"><i class="fa-solid fa-cart-plus" aria-hidden="true"></i> Ajouter</button>
                    </form>
                </div>
            @endforeach
        </div>
    @endif


    {{-- Shown while the selected variant is sold out (EX-17). --}}
    <div class="rbt-bg-color-gray-light rbt-radius p-3 mt--16" data-stock-alert @if (! $default || $default->stock > 0) hidden @endif>
        <p class="b2 rbt-text-bold mb--8"><i class="fa-regular fa-bell mr--4"></i> Épuisé : soyez prévenu de son retour</p>
        <x-product.stock-alert-form :product="$product" :variant-id="$default?->id" :prefix="$prefix.'-stock-alert'" />
    </div>
</div>
