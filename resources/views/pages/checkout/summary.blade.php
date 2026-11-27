{{-- "Votre commande" of the order form: each article with its picture, its quantity to change (− / +, the bin) and its
     price, then the totals. Drawn again after each change (CheckoutController::summary) without reloading the page,
     so the details typed in the form stay; the delivery fee and total follow (data-subtotal, data-discount). --}}
@php
    $summaryLines = $summary->lines->filter->available;
@endphp
{{-- data-free-delivery: free whatever the commune (code, or every product « Livraison gratuite »), with its reason. --}}
<div data-checkout-summary data-subtotal="{{ $summary->subtotal }}" data-discount="{{ $summary->discount }}" data-free-delivery="{{ $summary->hasFreeShippingCoupon() || $summary->productsShipFree ? '1' : '0' }}" data-free-reason="{{ $summary->hasFreeShippingCoupon() || $summary->productsShipFree ? $summary->freeDeliveryReason() : '' }}">
    <div class="kova-summary__head">
        <h2 class="kova-summary__title"><i class="fa-solid fa-bag-shopping" aria-hidden="true"></i> Votre commande</h2>
        <span class="kova-summary__count">{{ $summaryLines->count() }} produit{{ $summaryLines->count() > 1 ? 's' : '' }}</span>
    </div>
    <ul class="kova-summary__lines">
        @foreach ($summaryLines as $line)
            @php
                $rules = $line->saleQuantity();
                // By the piece, outside a bundle: − / + here. A bundle keeps its quantity; weight is chosen in the cart.
                $adjustable = ! $line->item->bundle_group && ! $rules->unit->isMeasured();
                $max = min($rules->maximum(), max($rules->minimum(), (int) $line->variant->stock));
            @endphp
            <li class="kova-summary__line">
                <span class="kova-summary__thumb">
                    <img src="{{ asset($line->product->image) }}" alt="" loading="lazy" decoding="async">
                    <span class="kova-summary__qty">{{ $line->quantityLabel() }}</span>
                </span>
                <span class="kova-summary__info">
                    <span class="kova-summary__name">{{ $line->product->name }}</span>
                    @if ($line->variant->attributeValues->isNotEmpty())<span class="kova-summary__meta">{{ $line->variant->label() }}</span>@endif
                    @if ($line->bundleLabel())<span class="kova-summary__tag"><i class="fa-solid fa-boxes-stacked" aria-hidden="true"></i> {{ $line->bundleLabel() }}</span>@endif
                    <span class="kova-summary__controls">
                        @if ($adjustable)
                            <span class="kova-stepper kova-stepper--sm" role="group" aria-label="Quantité de {{ $line->product->name }}">
                                <button type="button" class="kova-stepper__btn" data-checkout-qty="{{ route('cart.items.update', $line->item) }}" data-quantity="{{ $line->quantity - $rules->step() }}" aria-label="Retirer un {{ $line->product->name }}"><i class="fa-solid fa-minus" aria-hidden="true"></i></button>
                                <span class="kova-stepper__value" aria-live="polite">{{ $line->quantity }}</span>
                                <button type="button" class="kova-stepper__btn" data-checkout-qty="{{ route('cart.items.update', $line->item) }}" data-quantity="{{ $line->quantity + $rules->step() }}" aria-label="Ajouter un {{ $line->product->name }}" @disabled($line->quantity + $rules->step() > $max)><i class="fa-solid fa-plus" aria-hidden="true"></i></button>
                            </span>
                        @endif
                        <button type="button" class="kova-summary__remove" data-checkout-remove="{{ route('cart.items.destroy', $line->item) }}" aria-label="{{ $line->item->bundle_group ? 'Retirer le bundle' : 'Retirer '.$line->product->name }}" title="Retirer"><i class="fa-regular fa-trash-can" aria-hidden="true"></i></button>
                    </span>
                </span>
                <span class="kova-summary__price">@money($line->total())</span>
            </li>
        @endforeach
    </ul>
    <dl class="kova-summary__totals">
        <div>
            <dt>Sous-total</dt>
            <dd>@money($summary->subtotal)</dd>
        </div>
        @if ($summary->discount > 0)
            <div class="is-discount">
                <dt>Remise ({{ $summary->coupon->code }})</dt>
                <dd>−@money($summary->discount)</dd>
            </div>
        @endif
        {{-- Where it goes: the commune, or "Intérieur · Bouaké" (kept up to date by the order form's script). --}}
        @php
            $summaryCity = $summary->commune?->isInterior() ? session('checkout.destination_city') : null;
        @endphp
        <div class="kova-summary__destination" data-destination-row @unless ($summary->commune) hidden @endunless>
            <dt><i class="fa-solid fa-location-dot" aria-hidden="true"></i> Destination</dt>
            <dd data-destination>{{ $summary->commune?->name }}{{ $summaryCity ? ' · '.$summaryCity : '' }}</dd>
        </div>
        <div>
            <dt>Livraison{{ $summary->hasFreeShippingCoupon() ? " ({$summary->coupon->code})" : '' }}</dt>
            <dd data-shipping><x-delivery-fee :free="$summary->hasFreeShippingCoupon() || $summary->productsShipFree" /></dd>
        </div>
        <div class="kova-summary__grand">
            <dt>Total</dt>
            <dd data-total>@money($summary->subtotal - $summary->discount)</dd>
        </div>
    </dl>
    <p class="kova-ship-note" data-shipping-note @if (! ($summary->hasFreeShippingCoupon() || $summary->productsShipFree)) hidden @endif><i class="fa-solid fa-gift" aria-hidden="true"></i> <span>{{ $summary->hasFreeShippingCoupon() || $summary->productsShipFree ? $summary->freeDeliveryReason() : '' }}</span></p>
</div>
