{{-- "Offres et bundles" of the back-office (App\Services\Storefront\OfferSlides), one per slide, in place of the closing
     banner, which stays the last slide in its own design. Swiper started by assets/js/storefront.js; styles .kos-*. --}}
@php($slides = [...$offerSlides, ...($banners['closing'] ? [$banners['closing']] : [])])
<div class="rbt-component-area rbt-catagories-area rbt-section-gap2 rbt-bg-color-white">
    <div class="container">
        <div class="kova-offers-carousel" data-offers-carousel aria-roledescription="carrousel" aria-label="Offres et bundles">
            <div class="swiper">
                <div class="swiper-wrapper">
                    @foreach ($slides as $banner)
                        <div class="swiper-slide" aria-roledescription="diapositive" aria-label="{{ $loop->iteration }} sur {{ count($slides) }}">
                            @if (isset($banner['kind']))
                                @include('pages.home.offer-slide', ['slide' => $banner])
                            @else
                                {{-- The closing banner of the back-office, as it always looked. --}}
                                <div class="rbt-product-banner rbt-product-banner-style-three rbt-curved-style-box">
                                    <div class="rbt-banner-inner">
                                        <div class="rbt-product-banner-content">
                                            <div class="rbt-content-section">
                                                <p class="rbt-banner-subtitle mb-0">{{ $banner['subtitle'] }}</p>
                                                <h2 class="rbt-banner-title title-capitalize-text mb-0 text-fsize-38">
                                                    {{ $banner['title'] }} <span class="rbt-bold--text">{{ $banner['highlight'] }}</span></h2>
                                                @if (filled($banner['tagline'] ?? null))
                                                    <h3 class="rbt-secondery-subtitle mb-0">{{ $banner['tagline'] }}</h3>
                                                @endif
                                                @if (filled($banner['price'] ?? null))
                                                    <div class="rbt-pricing-part">
                                                        @if (filled($banner['compare_at_price'] ?? null))
                                                            <del class="rbt-dis-price-text">@money($banner['compare_at_price'])</del>
                                                        @endif
                                                        <span class="rbt-price-text offer-price">@money($banner['price'])</span>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="rbt-banner-btn">
                                                <x-banner-button :banner="$banner" />
                                            </div>
                                        </div>
                                        <div class="rbt-product-banner-img">
                                            <x-banner-images :banner="$banner" />
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
            @if (count($slides) > 1)
                <div class="kova-offers-carousel__nav">
                    <button type="button" class="kova-offers-carousel__arrow" data-offers-prev aria-label="Offre précédente"><i class="fa-regular fa-arrow-left" aria-hidden="true"></i></button>
                    <div class="kova-offers-carousel__dots" data-offers-dots></div>
                    <button type="button" class="kova-offers-carousel__arrow" data-offers-next aria-label="Offre suivante"><i class="fa-regular fa-arrow-right" aria-hidden="true"></i></button>
                </div>
            @endif
        </div>
    </div>
</div>
