@props(['product', 'compact' => false])

{{-- "Ajouter" and "Acheter" on every card. "Acheter" leads straight to the order form for a plain product (no offer,
     no promotion, no variants, not a pack); otherwise to the product page, to read about it and choose its options
     before adding it (ProductOffers::goesThroughCart). "Ajouter" adds a single-variant product without leaving the page
     (assets/js/cart.js) and opens the quick view to choose an option otherwise. "Notify me" when sold out. Comparing is
     the quick button over the image (x-compare-button). "compact" draws small pills for the list cards. --}}
@php
    $variantsCount = $product->variants_count ?? $product->variants()->count();
    $addClass = $compact ? 'kova-card-cart-btn' : 'rbt-btn rbt-btn-border rbt-btn-sm rbt-square-btn has-left-icon kova-card-add';
    $buyClass = $compact ? 'kova-card-cart-btn kova-card-cart-btn--buy' : 'rbt-btn rbt-btn-sm rbt-square-btn kova-card-buy';
    // A product may show on several cards of one page (carousels): each card's form has its own id.
    $formId = 'card-buy-'.$product->id.'-'.\Illuminate\Support\Str::random(6);
    // Straight to the order form only for a plain product; anything else opens its page.
    $cardVariant = $product->relationLoaded('defaultVariant') ? $product->defaultVariant : $product->defaultVariant()->first();
    $buyDirect = $variantsCount <= 1 && $cardVariant && ! app(\App\Services\Catalog\ProductOffers::class)->goesThroughCart($cardVariant);
@endphp
<div @class(['prd-btn-grp', 'kova-card-cart' => $compact, 'kova-card-buttons' => ! $product->isSoldOut()])>
    @if ($product->isSoldOut())
        <a class="{{ $compact ? 'kova-card-cart-btn kova-card-cart-btn--quiet' : 'rbt-btn rbt-btn-border rbt-btn-sm rbt-square-btn d-block has-left-icon' }}" href="#!" data-bs-toggle="modal" data-bs-target="#notifyModal" data-product-id="{{ $product->id }}" data-product-name="{{ $product->name }}"><i class="fa-regular fa-bell"></i> Me prévenir</a>
    @elseif ($variantsCount > 1)
        {{-- "Acheter" first, then "Ajouter". Options to choose: the product page. --}}
        <a class="{{ $buyClass }}" href="{{ $product->url() }}" aria-label="Acheter « {{ $product->name }} » (choisir une option)">Acheter</a>
        <button class="{{ $addClass }}" type="button" data-bs-toggle="modal" data-bs-target="#quickviewModal" data-quick-view-url="{{ route('products.quick-view', $product) }}" data-product-url="{{ $product->url() }}" aria-label="Ajouter « {{ $product->name }} » au panier (choisir une option)">
            <i class="fa-regular fa-cart-shopping"></i> Ajouter
        </button>
    @else
        {{-- "Acheter" first, then "Ajouter". --}}
        @if ($buyDirect)
            {{-- A plain product: sent with the form below as "Acheter maintenant" (buy_now), straight to the order form (a full
                 page, never the background add of cart.js). --}}
            <button class="{{ $buyClass }}" type="submit" form="{{ $formId }}" name="buy_now" value="1" aria-label="Acheter « {{ $product->name }} »">Acheter</button>
        @else
            {{-- An offer, a promotion or a pack: its page first, to see it and choose. --}}
            <a class="{{ $buyClass }}" href="{{ $product->url() }}" aria-label="Acheter « {{ $product->name }} » (voir l’offre)">Acheter</a>
        @endif
        {{-- The single (default) variant goes to the cart; storefront.product_card.cart_action decides what opens next. --}}
        <form method="POST" action="{{ route('cart.items.store') }}" data-cart-form id="{{ $formId }}">
            @csrf
            <input type="hidden" name="product_id" value="{{ $product->id }}">
            <input type="hidden" name="open" value="{{ config('storefront.product_card.cart_action') }}">
            <button class="{{ $addClass }}" type="submit" aria-label="Ajouter « {{ $product->name }} » au panier"><i class="fa-regular fa-cart-shopping"></i> Ajouter</button>
        </form>
    @endif
</div>
