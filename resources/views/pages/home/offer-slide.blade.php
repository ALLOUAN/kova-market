{{-- One "Offres et bundles" slide of the home carousel (App\Services\Storefront\OfferSlides): text and actions on the
     left, the product on a glowing halo on the right. A quantity offer shows its tiers side by side, each one acting
     at once (into the cart, or to the product page for a product with variants); a bundle is added in one click. --}}
@php
    $isBundle = $slide['kind'] === 'bundle';
    $addable = $slide['tiers_variant_id'] ?? null;
    $fullPrice = $slide['tiers'][0]['unit_price'] ?? null;
@endphp
<article @class(['kos', 'kos--bundle' => $isBundle, 'kos--quantity' => ! $isBundle])>
    <span class="kos__glow kos__glow--a" aria-hidden="true"></span>
    <span class="kos__glow kos__glow--b" aria-hidden="true"></span>

    <div class="kos__body">
        <p class="kos__eyebrow">
            <i class="fa-solid {{ $isBundle ? 'fa-boxes-stacked' : 'fa-layer-group' }}" aria-hidden="true"></i>
            {{ $isBundle ? 'Bundle' : 'Offre de quantité' }}
            @if ($isBundle && ($slide['saving_rate'] ?? null))
                <span class="kos__eyebrow-tag">−{{ $slide['saving_rate'] }} %</span>
            @elseif (! $isBundle)
                <span class="kos__eyebrow-tag">{{ $slide['highlight'] }}</span>
            @endif
        </p>
        <h2 class="kos__title">{{ $isBundle ? $slide['highlight'] : $slide['title'] }}</h2>
        <p class="kos__sub">{{ $slide['tagline'] }}</p>

        @if ($isBundle)
            <div class="kos__prices">
                <strong>@money($slide['price'])</strong>
                @if (filled($slide['compare_at_price'] ?? null))
                    <del>@money($slide['compare_at_price'])</del>
                @endif
            </div>
            <div class="kos__actions">
                @if ($slide['variant_id'] ?? null)
                    <form method="POST" action="{{ route('cart.items.store') }}" data-cart-form>
                        @csrf
                        <input type="hidden" name="variant_id" value="{{ $slide['variant_id'] }}">
                        <input type="hidden" name="quantity" value="1">
                        <input type="hidden" name="open" value="sidenav">
                        <button type="submit" class="kos__btn kos__btn--primary"><i class="fa-solid fa-cart-plus" aria-hidden="true"></i> Ajouter le bundle</button>
                    </form>
                @endif
                <a class="kos__btn kos__btn--ghost" href="{{ $slide['url'] }}">Voir le détail <i class="fa-solid fa-arrow-right" aria-hidden="true"></i></a>
            </div>
        @else
            <div class="kos__tiers" role="list">
                @foreach ($slide['tiers'] as $choice)
                    @php($label = $choice['quantity'].' article'.($choice['quantity'] > 1 ? 's' : ''))
                    <div role="listitem" @class(['kos__tier', 'is-featured' => filled($choice['badge'])])>
                        @if ($choice['badge'])
                            <span class="kos__tier-badge">{{ $choice['badge'] }}</span>
                        @endif
                        @if ($addable)
                            <form method="POST" action="{{ route('cart.items.store') }}" data-cart-form>
                                @csrf
                                <input type="hidden" name="variant_id" value="{{ $addable }}">
                                <input type="hidden" name="quantity" value="{{ $choice['quantity'] }}">
                                <input type="hidden" name="open" value="sidenav">
                                <button type="submit" class="kos__tier-hit" aria-label="Ajouter {{ $label }} au panier pour {{ \App\Support\Money::format($choice['total']) }}">
                        @else
                            <a class="kos__tier-hit" href="{{ $slide['url'] }}?quantite={{ $choice['quantity'] }}" aria-label="Choisir {{ $label }}">
                        @endif
                                <span class="kos__tier-qty">{{ $choice['quantity'] }}<small>{{ $choice['quantity'] > 1 ? 'articles' : 'article' }}</small></span>
                                <span class="kos__tier-saving">{{ $choice['saving'] ?? 'Prix normal' }}</span>
                                <span class="kos__tier-price">@money($choice['total'])</span>
                                @if ($choice['quantity'] > 1 && $fullPrice)
                                    <del class="kos__tier-was">@money($fullPrice * $choice['quantity'])</del>
                                @else
                                    <span class="kos__tier-was" aria-hidden="true">&nbsp;</span>
                                @endif
                                <span class="kos__tier-cta"><i class="fa-solid {{ $addable ? 'fa-cart-plus' : 'fa-arrow-right' }}" aria-hidden="true"></i> {{ $addable ? 'Ajouter' : 'Choisir' }}</span>
                        @if ($addable)
                                </button>
                            </form>
                        @else
                            </a>
                        @endif
                    </div>
                @endforeach
            </div>
            <p class="kos__hint">
                <i class="fa-regular fa-hand-pointer" aria-hidden="true"></i>
                {{ $addable ? 'Touchez une quantité : elle va directement au panier.' : 'Touchez une quantité, puis choisissez votre modèle.' }}
                <a href="{{ $slide['url'] }}">Voir {{ \Illuminate\Support\Str::limit($slide['tiers_product'], 32) }}</a>
            </p>
        @endif
    </div>

    <a class="kos__visual" href="{{ $slide['url'] }}" tabindex="-1" aria-hidden="true">
        <span class="kos__halo"></span>
        <img src="{{ asset($slide['image']) }}" alt="" loading="lazy" decoding="async">
        @if ($isBundle && ($slide['saving_rate'] ?? null))
            <span class="kos__sticker">−{{ $slide['saving_rate'] }}<small>%</small></span>
        @elseif (! $isBundle && ($slide['tiers'] ?? []) !== [])
            <span class="kos__sticker">{{ last($slide['tiers'])['saving'] }}</span>
        @endif
    </a>
</article>
