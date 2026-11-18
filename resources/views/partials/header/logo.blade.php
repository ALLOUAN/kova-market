@php($accessory = \App\Support\SeasonalDecor::logoAccessory())
<div @class(['logo', $class ?? null])>
    <a href="{{ route('home') }}" @class(['kova-logo-decor' => $accessory])>
        <img src="{{ asset(config('storefront.logo_small')) }}" alt="{{ config('storefront.name') }}">
        @if ($accessory)
            @include('partials.decor.accessory')
        @endif
    </a>
</div>
