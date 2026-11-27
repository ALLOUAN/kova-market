{{-- The product alone or one of its bundles, inside the cart form of the product page (x-product.purchase). Each
     bundle in its colours, layout and corners set in the back-office; storefront.js shows the quantity field only for
     the product alone. Styles .kbd-* in assets/css/kova.css. --}}
@php
    $chosen = $bundles->first(fn ($bundle) => $bundle->selected_by_default);
@endphp
<div class="kbd w-100" data-bundle-choice role="radiogroup" aria-label="Choisissez votre offre">
    <label class="kbd__option kbd__option--alone">
        <input type="radio" name="bundle_offer_id" value="" @checked(! $chosen) data-bundle-radio>
        <span class="kbd__radio" aria-hidden="true"></span>
        <span class="kbd__text">
            <strong>{{ $product->name }}</strong>
            <small>{{ $bundles->first()->standard_label ?: 'Prix normal' }}</small>
        </span>
        <strong class="kbd__price" data-price>@money($default->currentPrice())</strong>
    </label>

    @foreach ($bundles as $bundle)
        @php
            $prices = $bundleOffers->prices($bundle);
            $palette = $bundle->palette();
            $bundleOffers->recordView($bundle);
        @endphp
        <label @class(['kbd__option kbd__option--bundle', 'kbd--rows' => $bundle->layout === 'rows'])
            style="--kbd-main: {{ $palette['main'] }}; --kbd-soft: {{ $palette['soft'] }}; --kbd-ink: {{ $palette['ink'] }}; --kbd-radius: {{ $bundle->radius }}px">
            @if (filled($bundle->tag))
                <span class="kbd__tag"><i class="fa-solid fa-star" aria-hidden="true"></i> {{ $bundle->tag }}</span>
            @endif
            <span class="kbd__head">
                <input type="radio" name="bundle_offer_id" value="{{ $bundle->id }}" @checked($chosen?->is($bundle)) data-bundle-radio>
                <span class="kbd__radio" aria-hidden="true"></span>
                <span class="kbd__text">
                    <strong class="kbd__title">{{ $bundle->title }}</strong>
                    <small class="kbd__subtitle">{{ $bundle->subtitleText($prices) }}</small>
                </span>
                <span class="kbd__total">
                    <strong>@money($prices['total'])</strong>
                    @unless ($bundle->hide_compare_price)
                        <del>@money($prices['regular'])</del>
                    @endunless
                </span>
            </span>
            <span class="kbd__items">
                @foreach ($prices['items'] as $line)
                    @php($item = $line['item'])
                    @unless ($loop->first)
                        <span class="kbd__plus" aria-hidden="true">+</span>
                    @endunless
                    <span class="kbd__item">
                        <span class="kbd__img">
                            <img src="{{ asset($item->product->image) }}" alt="" loading="lazy" decoding="async">
                            @if ($item->quantity > 1)
                                <span class="kbd__qty">×{{ $item->quantity }}</span>
                            @endif
                        </span>
                        <span class="kbd__name">{{ $item->product->name }}</span>
                        <span class="kbd__unit">
                            @if ($bundle->split_discount)
                                <strong>@money($line['unit'])</strong>
                                @unless ($bundle->hide_compare_price || $line['unit'] === $line['regular'])
                                    <del>@money($line['regular'])</del>
                                @endunless
                            @else
                                <strong>@money($line['regular'])</strong>
                            @endif
                        </span>
                        {{-- A product with several variants: the shopper picks the one of the bundle. --}}
                        @if (! $bundle->disable_variants && $item->product->variants->where('stock', '>=', $item->quantity)->count() > 1)
                            <select class="kbd__variant" name="bundle_variants[{{ $item->id }}]" aria-label="Modèle de {{ $item->product->name }}" data-bundle-of="{{ $bundle->id }}">
                                @foreach ($item->product->variants->where('stock', '>=', $item->quantity) as $variant)
                                    <option value="{{ $variant->id }}" @selected($variant->is($line['variant']))>{{ $variant->label() }}</option>
                                @endforeach
                            </select>
                        @endif
                    </span>
                @endforeach
            </span>
        </label>
    @endforeach
</div>
