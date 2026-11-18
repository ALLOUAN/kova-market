@props(['product', 'compact' => false])

{{-- "Ajouter" and "Acheter" on every card. "Acheter" always opens the product page: photos, description, reviews and
     guarantees, then "Acheter maintenant" there. "Ajouter" adds a single-variant product without leaving the page
     (assets/js/cart.js) and opens the quick view to choose an option otherwise. "Notify me" when sold out. Comparing is
     the quick button over the image (x-compare-button). "compact" draws small pills for the list cards. --}}
@php
    $variantsCount = $product->variants_count ?? $product->variants()->count();
    $addClass = $compact ? 'kova-card-cart-btn' : 'rbt-btn rbt-btn-border rbt-btn-sm rbt-square-btn has-left-icon kova-card-add';
    $buyClass = $compact ? 'kova-card-cart-btn kova-card-cart-btn--buy' : 'rbt-btn rbt-btn-sm rbt-square-btn kova-card-buy';
@endphp
<div @class(['prd-btn-grp', 'kova-card-cart' => $compact, 'kova-card-buttons' => ! $product->isSoldOut()])>
    @if ($product->isSoldOut())
        <a class="{{ $compact ? 'kova-card-cart-btn kova-card-cart-btn--quiet' : 'rbt-btn rbt-btn-border rbt-btn-sm rbt-square-btn d-block has-left-icon' }}" href="#!" data-bs-toggle="modal" data-bs-target="#notifyModal" data-product-id="{{ $product->id }}" data-product-name="{{ $product->name }}"><i class="fa-regular fa-bell"></i> Me prévenir</a>
    @elseif ($variantsCount > 1)
        <button class="{{ $addClass }}" type="button" data-bs-toggle="modal" data-bs-target="#quickviewModal" data-quick-view-url="{{ route('products.quick-view', $product) }}" data-product-url="{{ $product->url() }}" aria-label="Ajouter « {{ $product->name }} » au panier (choisir une option)">
            <i class="fa-regular fa-cart-shopping"></i> Ajouter
        </button>
        <a class="{{ $buyClass }}" href="{{ $product->url() }}" aria-label="Acheter « {{ $product->name }} » (choisir une option)">Acheter</a>
    @else
        {{-- The single (default) variant goes to the cart; storefront.product_card.cart_action decides what opens next. --}}
        <form method="POST" action="{{ route('cart.items.store') }}" data-cart-form>
            @csrf
            <input type="hidden" name="product_id" value="{{ $product->id }}">
            <input type="hidden" name="open" value="{{ config('storefront.product_card.cart_action') }}">
            <button class="{{ $addClass }}" type="submit" aria-label="Ajouter « {{ $product->name }} » au panier"><i class="fa-regular fa-cart-shopping"></i> Ajouter</button>
        </form>
        <a class="{{ $buyClass }}" href="{{ $product->url() }}" aria-label="Acheter « {{ $product->name }} »">Acheter</a>
    @endif
</div>
