@extends('layouts.storefront')

@section('title', 'Panier')
@section('robots', 'noindex, nofollow')

@section('content')
    <x-page-header title="Votre panier" />

    <div class="rbt-section-gap2">
        <div class="container">
            @if ($summary->isEmpty())
                <div class="kova-cart-empty">
                    <span class="kova-cart-empty__icon" aria-hidden="true"><i class="fa-solid fa-cart-shopping"></i></span>
                    <p class="kova-cart-empty__title">Votre panier est vide.</p>
                    <p class="kova-cart-empty__text">Parcourez la boutique et ajoutez vos coups de cœur.</p>
                    <a class="rbt-btn" href="{{ route('shop.index') }}">Découvrir la boutique</a>
                </div>
            @else
                <div class="row g-4 g-xl-5">
                    <div class="col-lg-8">
                        <div class="kova-cart">
                            <div class="kova-cart__head">
                                <h2 class="kova-summary__title"><i class="fa-solid fa-cart-shopping" aria-hidden="true"></i> Mes articles</h2>
                                <span class="kova-summary__count">{{ $summary->lines->count() }} produit{{ $summary->lines->count() > 1 ? 's' : '' }}</span>
                            </div>

                            {{-- How far from free delivery, as a bar (the zone's threshold, or the general one). --}}
                            @if ($summary->freeShippingThreshold && ! $summary->hasFreeShippingCoupon() && ! $summary->productsShipFree)
                                @php
                                    $missing = $summary->missingForFreeShipping();
                                @endphp
                                <div @class(['kova-cart__free', 'is-reached' => ! $missing])>
                                    <p class="kova-cart__free-text">
                                        <i class="fa-solid fa-truck-fast" aria-hidden="true"></i>
                                        @if ($missing)
                                            Plus que <strong>@money($missing)</strong> d’achats pour la livraison gratuite.
                                        @else
                                            Bravo, la livraison est gratuite !
                                        @endif
                                    </p>
                                    <span class="kova-cart__free-bar"><span style="width: {{ min(100, (int) round($summary->subtotal / max(1, $summary->freeShippingThreshold) * 100)) }}%"></span></span>
                                </div>
                            @endif

                            <ul class="kova-cart__lines">
                                @foreach ($summary->lines as $line)
                                    <li @class(['kova-cart__line', 'is-unavailable' => ! $line->available])>
                                        <a href="{{ $line->product->url() }}" class="kova-cart__thumb">
                                            <img src="{{ asset($line->product->image) }}" alt="{{ $line->product->name }}" loading="lazy" decoding="async">
                                        </a>
                                        <div class="kova-cart__info">
                                            <a class="kova-cart__name" href="{{ $line->product->url() }}">{{ $line->product->name }}</a>
                                            @if (! $line->item->bundle_group && $line->product->variants->count() > 1)
                                                {{-- Variants (size, colour…): chosen or corrected here before ordering. --}}
                                                <form method="POST" action="{{ route('cart.items.variant', $line->item) }}" class="kova-cart__option">
                                                    @csrf
                                                    @method('PATCH')
                                                    @php
                                                        // "Taille" (or "Taille / Couleur") as the label, the values alone in the list: short enough to read.
                                                        $optionNames = $line->product->variants->flatMap->attributeValues->map(fn ($value) => $value->attribute->name)->unique()->values();
                                                    @endphp
                                                    <label class="kova-cart__option-label" for="option-{{ $line->item->id }}">{{ $optionNames->isNotEmpty() ? $optionNames->implode(' / ') : 'Option' }}</label>
                                                    <select id="option-{{ $line->item->id }}" name="variant_id" class="form-select kova-cart__option-select" onchange="this.form.submit()" data-cart-option>
                                                        @foreach ($line->product->variants as $option)
                                                            <option value="{{ $option->id }}" @selected($option->is($line->variant)) @disabled($option->stock === 0 && ! $option->is($line->variant))>{{ $option->attributeValues->isNotEmpty() ? $option->attributeValues->pluck('value')->implode(' / ') : $option->sku }} · @money($option->currentPrice()){{ $option->stock === 0 ? ' (épuisé)' : '' }}</option>
                                                        @endforeach
                                                    </select>
                                                    <noscript><button type="submit" class="kova-cart__update">Changer</button></noscript>
                                                </form>
                                            @elseif ($line->variant->attributeValues->isNotEmpty())
                                                <span class="kova-cart__meta">{{ $line->variant->label() }}</span>
                                            @endif
                                            <span class="kova-cart__unit">@money($line->unitPrice()){{ $line->saleQuantity()->priceSuffix() ?: ' l’unité' }}</span>
                                            @if ($bundleLabel = $line->bundleLabel())
                                                <span class="kova-cart__tag kbd-cart-tag"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> {{ $bundleLabel }}</span>
                                            @elseif ($line->item->bundle_group)
                                                <span class="kova-cart__tag is-warning">Bundle incomplet : prix normal.</span>
                                            @endif
                                            @if ($offer = $line->offerLabel())
                                                <span class="kova-cart__tag kova-offer-applied"><i class="fa-solid fa-tags" aria-hidden="true"></i> Offre appliquée : {{ $offer }}</span>
                                            @endif
                                            @if ($line->notice)
                                                <span class="kova-cart__tag is-warning">{{ $line->notice }}</span>
                                            @endif
                                        </div>

                                        <div class="kova-cart__qty">
                                            @if ($line->item->bundle_group)
                                                {{-- A bundle line keeps the quantity of its bundle. --}}
                                                <span class="kova-cart__fixed">× {{ $line->quantity }}</span>
                                            @elseif ($line->available)
                                                <form method="POST" action="{{ route('cart.items.update', $line->item) }}" class="kova-cart__qty-form" data-cart-qty>
                                                    @csrf
                                                    @method('PATCH')
                                                    <label class="visually-hidden" for="quantity-{{ $line->item->id }}">Quantité de {{ $line->product->name }}</label>
                                                    @if ($line->saleQuantity()->unit->isMeasured())
                                                        <x-product.quantity-field :rules="$line->saleQuantity()" :id="'quantity-'.$line->item->id" :value="$line->quantity"
                                                            :stock="$line->variant->stock" :price="$line->unitPrice()" :min="0" style="width: auto; min-width: 170px" />
                                                    @else
                                                        <div class="kova-stepper">
                                                            <button type="button" class="kova-stepper__btn" data-qty-step="-1" aria-label="Retirer un {{ $line->product->name }}"><i class="fa-solid fa-minus" aria-hidden="true"></i></button>
                                                            <x-product.quantity-field :rules="$line->saleQuantity()" :id="'quantity-'.$line->item->id" :value="$line->quantity"
                                                                :stock="$line->variant->stock" :price="$line->unitPrice()" :min="0" class="kova-stepper__input" />
                                                            <button type="button" class="kova-stepper__btn" data-qty-step="1" aria-label="Ajouter un {{ $line->product->name }}"><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
                                                        </div>
                                                    @endif
                                                    <button type="submit" class="kova-cart__update">Mettre à jour</button>
                                                </form>
                                            @endif
                                        </div>

                                        <p class="kova-cart__total">@money($line->total())</p>

                                        <form method="POST" action="{{ route('cart.items.destroy', $line->item) }}" class="kova-cart__remove">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" aria-label="{{ $line->item->bundle_group ? 'Retirer le bundle' : 'Retirer '.$line->product->name }}" title="Retirer"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                                        </form>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <a class="kova-cart__back" href="{{ route('shop.index') }}"><i class="fa-solid fa-arrow-left" aria-hidden="true"></i> Continuer mes achats</a>

                        {{-- Under the items on a computer; on a phone, after the summary (below) so "Commander" stays close. --}}
                        <x-product.order-protection class="kova-protection--wide d-none d-lg-block" id-suffix="cart-wide" />
                    </div>

                    <aside class="col-lg-4">
                        <div class="kova-summary">
                            <div class="kova-summary__head">
                                <h2 class="kova-summary__title"><i class="fa-solid fa-receipt" aria-hidden="true"></i> Récapitulatif</h2>
                            </div>

                            {{-- F-043: the commune gives the delivery fee. --}}
                            <form method="POST" action="{{ route('cart.commune') }}" class="kova-cart__block">
                                @csrf
                                <label for="cart-commune" class="kova-cart__label"><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Destination de livraison</label>
                                <p class="kova-cart__hint">À Abidjan, votre commune. Ailleurs en Côte d’Ivoire, « Intérieur » : vous indiquerez votre ville à la commande.</p>
                                <div class="d-flex gap-2">
                                    <select id="cart-commune" name="commune_id" class="form-select kova-cart__select" required onchange="this.form.submit()">
                                        <option value="">Choisir votre commune</option>
                                        @foreach ($communes as $zone => $zoneCommunes)
                                            <optgroup label="{{ $zone }} — @money($zoneCommunes->first()->zone->fee){{ $zoneCommunes->first()->zone->delay_label ? ', '.$zoneCommunes->first()->zone->delay_label : '' }}">
                                                @foreach ($zoneCommunes as $commune)
                                                    <option value="{{ $commune->id }}" @selected($summary->commune?->is($commune))>{{ $commune->name }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    <noscript><button type="submit" class="rbt-btn rbt-btn-sm">OK</button></noscript>
                                </div>
                                {{-- "Intérieur": the town, asked here already and kept for the order form (CartController::commune). --}}
                                @if ($summary->commune?->isInterior())
                                    @php
                                        $cartCity = old('destination_city', session('checkout.destination_city'));
                                    @endphp
                                    <div class="kova-cart-interior">
                                        <label for="cart-city" class="kova-cart__label"><i class="fa-solid fa-city" aria-hidden="true"></i> Votre ville</label>
                                        <div class="d-flex gap-2">
                                            <input id="cart-city" name="destination_city" type="text" class="form-control kova-cart__select" value="{{ $cartCity }}" placeholder="Bouaké, Yamoussoukro…" list="cart-interior-cities" maxlength="100" autocomplete="address-level2">
                                            <button type="submit" class="rbt-btn rbt-btn-sm kova-cart-interior__ok">OK</button>
                                        </div>
                                        <datalist id="cart-interior-cities">
                                            @foreach (\App\Support\InteriorCities::ALL as $town)
                                                <option value="{{ $town }}"></option>
                                            @endforeach
                                        </datalist>
                                        <p class="kova-cart__note mb-0">
                                            <i class="fa-solid fa-truck-ramp-box" aria-hidden="true"></i>
                                            {{ filled($cartCity) ? 'Expédition vers '.$cartCity.' par transporteur.' : 'Votre colis est expédié par transporteur jusqu’à votre ville.' }}
                                        </p>
                                    </div>
                                @endif
                                @if ($communes->isEmpty())
                                    <p class="kova-cart__hint mt--8 mb-0">Les zones de livraison seront bientôt disponibles.</p>
                                @else
                                    @if ($summary->commune?->zone->delay_label)
                                        <p class="kova-cart__note"><i class="fa-regular fa-clock" aria-hidden="true"></i> Délai indicatif : {{ $summary->commune->zone->delay_label }}</p>
                                    @endif
                                    @if ($conditions = $summary->commune?->zone->conditionsLabel())
                                        <p class="kova-cart__hint mt--4 mb-0">{{ $conditions }}</p>
                                    @endif
                                @endif
                            </form>

                            {{-- F-042: one promo code per cart, checked again at every change. --}}
                            <div class="kova-cart__block">
                                @if ($summary->coupon)
                                    <div class="kova-cart__coupon">
                                        <p class="mb-0"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Code <strong>{{ $summary->coupon->code }}</strong> · {{ $summary->coupon->benefitLabel() }}</p>
                                        <form method="POST" action="{{ route('cart.coupon.destroy') }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="kova-cart__link">Retirer</button>
                                        </form>
                                    </div>
                                    @if ($summary->couponIssue)
                                        <p class="kova-cart__hint is-danger mt--4 mb-0">{{ $summary->couponIssue }}</p>
                                    @endif
                                @else
                                    <form method="POST" action="{{ route('cart.coupon.store') }}">
                                        @csrf
                                        <label for="coupon-code" class="kova-cart__label"><i class="fa-solid fa-ticket" aria-hidden="true"></i> Code promo</label>
                                        <div class="kova-cart__promo">
                                            <input id="coupon-code" name="code" type="text" class="form-control text-uppercase" value="{{ old('code') }}" maxlength="40" autocomplete="off" required placeholder="Votre code">
                                            <button type="submit" class="rbt-btn rbt-btn-sm">Appliquer</button>
                                        </div>
                                    </form>
                                @endif
                                @if (session('coupon_error'))
                                    <p class="kova-cart__hint is-danger mt--8 mb-0" role="alert">{{ session('coupon_error') }}</p>
                                @endif
                                @if ($publicCoupons->isNotEmpty())
                                    <button type="button" class="kova-cart__link mt--8" data-bs-toggle="modal" data-bs-target="#couponCollectionModal">
                                        Voir les codes disponibles ({{ $publicCoupons->count() }})
                                    </button>
                                @endif
                            </div>

                            <dl class="kova-summary__totals">
                                <div>
                                    <dt>Sous-total ({{ $summary->count() }} {{ Str::plural('article', $summary->count()) }})</dt>
                                    <dd>@money($summary->subtotal)</dd>
                                </div>
                                @if ($summary->discount > 0)
                                    <div class="is-discount">
                                        <dt>Remise ({{ $summary->coupon->code }})</dt>
                                        <dd>−@money($summary->discount)</dd>
                                    </div>
                                @endif
                                <div>
                                    <dt>Livraison</dt>
                                    <dd><x-delivery-fee :fee="$summary->shippingFee" :free="$summary->deliveryIsFree()" /></dd>
                                </div>
                                <div class="kova-summary__grand">
                                    <dt>Total</dt>
                                    <dd>@money($summary->total())</dd>
                                </div>
                            </dl>
                            @if ($reason = $summary->freeDeliveryReason())
                                <p class="kova-ship-note"><i class="fa-solid fa-gift" aria-hidden="true"></i> {{ $reason }}</p>
                            @endif

                            @if ($summary->count() > 0 && ($missingMinimum = $summary->missingForMinimum()))
                                {{-- The zone's minimum order is not reached: the order would be refused. --}}
                                <p class="kova-cart__hint is-danger mt--16 mb-0" role="status">
                                    Commande minimum pour {{ $summary->commune->name }} : <strong>@money($summary->minimumOrder)</strong>. Ajoutez encore <strong>@money($missingMinimum)</strong> d’articles.
                                </p>
                                <button type="button" class="rbt-btn w-100 mt--16 kova-summary__submit" disabled>Commander</button>
                            @elseif ($summary->count() > 0)
                                <a class="rbt-btn w-100 mt--20 text-center kova-summary__submit d-inline-flex align-items-center justify-content-center" href="{{ route('checkout.show') }}"><i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Commander</a>
                            @else
                                <button type="button" class="rbt-btn w-100 mt--20 kova-summary__submit" disabled>Commander</button>
                            @endif
                            <p class="kova-summary__trust"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Paiement à la livraison ou en ligne sécurisé</p>
                        </div>

                        <x-product.order-protection class="d-lg-none" />
                    </aside>
                </div>
            @endif
        </div>
    </div>
@endsection

@if ($publicCoupons->isNotEmpty())
    @push('modals')
        @include('partials.modals.coupons', ['coupons' => $publicCoupons])
    @endpush
@endif

@push('scripts')
    <script>
        // − / + beside a quantity: one step less or more, then the line is updated at once ("Mettre à jour" stays for
        // a quantity typed by hand). 0 takes the article out.
        document.querySelectorAll('[data-cart-qty]').forEach((form) => {
            const input = form.querySelector('input[name="quantity"]');
            if (!input) return;
            form.querySelectorAll('[data-qty-step]').forEach((button) => button.addEventListener('click', () => {
                const step = Number(input.step) || 1;
                const max = Number(input.max) || Infinity;
                const next = Math.min(max, Math.max(0, Number(input.value || 0) + step * Number(button.dataset.qtyStep)));
                if (next === Number(input.value)) return;
                input.value = next;
                form.classList.add('is-busy');
                form.requestSubmit ? form.requestSubmit() : form.submit();
            }));
            input.addEventListener('input', () => form.classList.add('is-changed'));
        });
    </script>
@endpush
