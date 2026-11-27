{{-- Live preview of the bundle editor (App\Filament\Resources\BundleOffers\Schemas\BundleOfferForm): what the shopper
     sees on the product page, as in components/product/bundle-choice. Styles .kbd-* in kova-admin.css. --}}
@php
    $money = fn (int $amount) => \App\Support\Money::format($amount);
@endphp
<div class="kbd-preview">
    @if ($prices === null)
        <p class="kbd-preview__empty">Choisissez au moins 2 produits pour voir l’aperçu.</p>
    @else
        @php
            $first = $bundle->items->first();
            $palette = $bundle->palette();
        @endphp
        <p class="kbd-preview__lead">Sur la page de « {{ $first->product->name }} » :</p>
        <div class="kbd">
            <div class="kbd__option kbd__option--alone">
                <span class="kbd__radio" aria-hidden="true"></span>
                <span class="kbd__text">
                    <strong>{{ $first->product->name }}</strong>
                    <small>{{ $bundle->standard_label ?: 'Prix normal' }}</small>
                </span>
                <strong class="kbd__price">{{ $money($prices['items'][0]['regular']) }}</strong>
            </div>
            <div @class(['kbd__option kbd__option--bundle is-chosen', 'kbd--rows' => $bundle->layout === 'rows'])
                style="--kbd-main: {{ $palette['main'] }}; --kbd-soft: {{ $palette['soft'] }}; --kbd-ink: {{ $palette['ink'] }}; --kbd-radius: {{ $bundle->radius }}px">
                @if (filled($bundle->tag))
                    <span class="kbd__tag">★ {{ $bundle->tag }}</span>
                @endif
                <span class="kbd__head">
                    <span class="kbd__radio kbd__radio--on" aria-hidden="true"></span>
                    <span class="kbd__text">
                        <strong class="kbd__title">{{ $bundle->title }}</strong>
                        <small class="kbd__subtitle">{{ $bundle->subtitleText($prices) }}</small>
                    </span>
                    <span class="kbd__total">
                        <strong>{{ $money($prices['total']) }}</strong>
                        @unless ($bundle->hide_compare_price)
                            <del>{{ $money($prices['regular']) }}</del>
                        @endunless
                    </span>
                </span>
                <span class="kbd__items">
                    @foreach ($prices['items'] as $line)
                        @unless ($loop->first)
                            <span class="kbd__plus" aria-hidden="true">+</span>
                        @endunless
                        <span class="kbd__item">
                            <span class="kbd__img">
                                <img src="{{ asset($line['item']->product->image) }}" alt="">
                                @if ($line['item']->quantity > 1)
                                    <span class="kbd__qty">×{{ $line['item']->quantity }}</span>
                                @endif
                            </span>
                            <span class="kbd__name">{{ $line['item']->product->name }}</span>
                            <span class="kbd__unit">
                                <strong>{{ $money($bundle->split_discount ? $line['unit'] : $line['regular']) }}</strong>
                                @if ($bundle->split_discount && ! $bundle->hide_compare_price && $line['unit'] !== $line['regular'])
                                    <del>{{ $money($line['regular']) }}</del>
                                @endif
                            </span>
                        </span>
                    @endforeach
                </span>
            </div>
        </div>
        <dl class="kbd-preview__sum">
            <dt>Sous-total</dt><dd>{{ $money($prices['regular']) }}</dd>
            <dt>Remise du bundle</dt><dd class="is-off">−{{ $money($prices['regular'] - $prices['total']) }}</dd>
            <dt>Total des articles</dt><dd><strong>{{ $money($prices['total']) }}</strong></dd>
        </dl>
    @endif
</div>
