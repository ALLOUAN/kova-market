@props(['banner'])

{{-- Round button of a home banner: its text from the back-office ("Acheter maintenant" by default), on two lines.
     A banner promoting a plain product (no offer, promotion or variant: Banner::toStorefront, buy_product_id) buys it at
     once, straight to the order form, as the cards' "Acheter"; otherwise the button opens its link (the product page). --}}
@php
    $words = preg_split('/\s+/', trim($banner['button'] ?? \App\Models\Banner::DEFAULT_BUTTON)) ?: [];
    $half = (int) ceil(count($words) / 2);
    $buyProduct = $banner['buy_product_id'] ?? null;
    $formId = $buyProduct ? 'banner-buy-'.$buyProduct.'-'.\Illuminate\Support\Str::random(6) : null;
@endphp
@if ($buyProduct)
    <form method="POST" action="{{ route('cart.items.store') }}" id="{{ $formId }}" hidden>
        @csrf
        <input type="hidden" name="product_id" value="{{ $buyProduct }}">
    </form>
    <button type="submit" form="{{ $formId }}" name="buy_now" value="1" {{ $attributes->class(['rbt-btn rbt-btn-round rbt-magnetic-button text-uppercase']) }} data-analytics-promotion="{{ json_encode(\App\Services\Storefront\Analytics::promotion($banner)) }}"><i class="fa-solid fa-arrow-up-right" aria-hidden="true"></i> {{ implode(' ', array_slice($words, 0, $half)) }}@if (count($words) > 1)<br>{{ implode(' ', array_slice($words, $half)) }}@endif</button>
@else
    <a {{ $attributes->class(['rbt-btn rbt-btn-round rbt-magnetic-button text-uppercase']) }} href="{{ $banner['url'] }}" data-analytics-promotion="{{ json_encode(\App\Services\Storefront\Analytics::promotion($banner)) }}"><i class="fa-solid fa-arrow-up-right" aria-hidden="true"></i> {{ implode(' ', array_slice($words, 0, $half)) }}@if (count($words) > 1)<br>{{ implode(' ', array_slice($words, $half)) }}@endif</a>
@endif
