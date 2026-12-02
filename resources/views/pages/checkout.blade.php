@extends('layouts.storefront')

@php
    use App\Support\Money;

    $field = fn (string $name) => old($name, $defaults[$name] ?? null);
@endphp

@section('title', 'Commande')
@section('robots', 'noindex, nofollow')

@section('content')
    <x-page-header title="Finaliser ma commande" :trail="['Panier' => route('cart.show')]" />

    <div class="rbt-section-gap2">
        <div class="container">
            <form method="POST" action="{{ route('checkout.store') }}" novalidate>
                @csrf
                <div class="row g-5">
                    <div class="col-lg-7">
                        @if ($errors->any())
                            <div class="alert alert-danger" data-popup role="alert">Merci de corriger les champs signalés ci-dessous.</div>
                        @endif

                        {{-- Guest checkout (F-050): no account needed; signing in only fills the form and keeps the order history. --}}
                        @guest
                            <div class="kova-guest-note mb--32">
                                <span class="kova-guest-note__icon" aria-hidden="true"><i class="fa-regular fa-user-check"></i></span>
                                <div>
                                    <p class="kova-guest-note__title">Pas besoin de compte pour commander</p>
                                    <p class="mb-0">Remplissez simplement le formulaire : vous recevez la confirmation et le reçu sur WhatsApp, et par e-mail si vous l’indiquez. Déjà client ?
                                        <a href="#!" data-bs-toggle="modal" data-bs-target="#signinModal">Connectez-vous</a> pour retrouver vos adresses et suivre vos commandes (facultatif).</p>
                                </div>
                            </div>
                        @endguest

                        <fieldset class="mb--32">
                            <legend class="h5 mb--16">Vos coordonnées</legend>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="rbt-field-label" for="customer_name">Nom complet<span class="rbt-text-color-danger">*</span></label>
                                    <input class="rbt-input-field" type="text" id="customer_name" name="customer_name" value="{{ $field('customer_name') }}" autocomplete="name" required>
                                    @error('customer_name')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="col-md-6">
                                    {{-- The order confirmation and its follow-up go to this number on WhatsApp: said so. --}}
                                    <label class="rbt-field-label" for="phone"><i class="fa-brands fa-whatsapp me-2" aria-hidden="true" style="color: #25d366; font-size: 22px; vertical-align: -3px"></i>Entrez votre numéro WhatsApp<span class="rbt-text-color-danger">*</span></label>
                                    <input class="rbt-input-field" type="tel" id="phone" name="phone" value="{{ $field('phone') }}" placeholder="07 01 02 03 04" autocomplete="tel" inputmode="tel" required aria-describedby="phone-help">
                                    <span class="d-block mt--4 b4" id="phone-help">Votre confirmation de commande et son suivi vous sont envoyés sur WhatsApp.</span>
                                    @error('phone')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="col-12">
                                    <label class="rbt-field-label" for="email">E-mail <span class="b4">(facultatif, pour recevoir le récapitulatif)</span></label>
                                    <input class="rbt-input-field" type="email" id="email" name="email" value="{{ $field('email') }}" autocomplete="email">
                                    @error('email')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="mb--32">
                            <legend class="h5 mb--16">Livraison</legend>
                            @if ($addresses->isNotEmpty())
                                {{-- Picking a saved address fills the fields below (F-071). --}}
                                <label class="rbt-field-label" for="saved_address">Mes adresses enregistrées</label>
                                <select id="saved_address" class="form-select mb--16" data-saved-address>
                                    <option value="">Saisir une autre adresse</option>
                                    @foreach ($addresses as $address)
                                        <option value="{{ $address->id }}" @selected($address->is_default && ! old('_token'))
                                            data-recipient="{{ $address->recipient_name }}" data-phone="{{ \App\Support\PhoneNumber::format($address->phone) }}"
                                            data-commune="{{ $address->commune_id }}" data-city="{{ $address->city }}" data-district="{{ $address->district }}" data-landmark="{{ $address->landmark }}">
                                            {{ $address->label }} — {{ $address->summary() }}
                                        </option>
                                    @endforeach
                                </select>
                            @endif
                            <div class="row g-3">
                                @php
                                    $interiorSelected = (bool) $communes->flatten()->first(fn ($commune) => $commune->id === (int) $field('commune_id'))?->isInterior();
                                @endphp
                                <div class="col-md-6">
                                    <label class="rbt-field-label" for="commune_id">Destination<span class="rbt-text-color-danger">*</span></label>
                                    <select id="commune_id" name="commune_id" class="form-select" required data-commune aria-describedby="destination-help">
                                        <option value="">Choisir votre commune</option>
                                        @foreach ($communes as $zone => $zoneCommunes)
                                            <optgroup label="{{ $zone }}">
                                                @foreach ($zoneCommunes as $commune)
                                                    <option value="{{ $commune->id }}" data-fee="{{ $commune->zone->fee }}" data-delay="{{ $commune->zone->delay_label }}" data-threshold="{{ $commune->zone->freeShippingThreshold() }}" data-minimum="{{ $commune->zone->min_order }}" data-conditions="{{ $commune->zone->conditionsLabel() }}" @if ($commune->isInterior()) data-interior @endif @selected((int) $field('commune_id') === $commune->id)>{{ $commune->name }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                    @error('commune_id')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                    <span class="d-block mt--4 b4" id="destination-help">À Abidjan, choisissez votre commune. Ailleurs en Côte d’Ivoire, choisissez « Intérieur ».</span>
                                    <span class="d-block mt--4 b4" data-delay-text></span>
                                    <span class="d-block mt--4 b4 rbt-text-color-danger" data-minimum-text role="status"></span>
                                </div>
                                {{-- Shipping to the interior: the town opens under the destination, required (shown by the script
                                     below, checked and tidied by the server), the known towns offered while typing. --}}
                                <div class="col-12 kova-interior" data-city-field @unless ($interiorSelected) hidden @endunless>
                                    <div class="kova-interior__card">
                                        <div class="kova-interior__head">
                                            <span class="kova-interior__icon" aria-hidden="true"><i class="fa-solid fa-truck-ramp-box"></i></span>
                                            <div>
                                                <p class="kova-interior__title">Expédition vers l’intérieur du pays</p>
                                                <p class="kova-interior__text">Votre colis part d’Abidjan par transporteur, puis vous est remis dans votre ville.</p>
                                            </div>
                                        </div>
                                        <label class="rbt-field-label" for="destination_city">Votre ville<span class="rbt-text-color-danger">*</span></label>
                                        <div class="kova-interior__input">
                                            <i class="fa-solid fa-city" aria-hidden="true"></i>
                                            <input class="rbt-input-field" type="text" id="destination_city" name="destination_city" value="{{ $field('destination_city') }}" placeholder="Tapez votre ville : Bouaké, Yamoussoukro, San-Pédro…" autocomplete="address-level2" list="interior-cities" minlength="2" maxlength="100" @if ($interiorSelected) required @endif>
                                        </div>
                                        <datalist id="interior-cities">
                                            @foreach (\App\Support\InteriorCities::ALL as $town)
                                                <option value="{{ $town }}"></option>
                                            @endforeach
                                        </datalist>
                                        @error('destination_city')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                        <ul class="kova-interior__facts">
                                            <li><i class="fa-solid fa-location-dot" aria-hidden="true"></i> <span data-city-summary>Indiquez votre ville</span></li>
                                            <li data-city-delay hidden><i class="fa-regular fa-clock" aria-hidden="true"></i> <span></span></li>
                                            <li><i class="fa-brands fa-whatsapp" aria-hidden="true"></i> Nous vous prévenons par message au départ du colis, puis à sa remise.</li>
                                        </ul>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <label class="rbt-field-label" for="district" data-district-label>{{ $interiorSelected ? 'Quartier ou localité' : 'Quartier' }}<span class="rbt-text-color-danger">*</span></label>
                                    <input class="rbt-input-field" type="text" id="district" name="district" value="{{ $field('district') }}" placeholder="{{ $interiorSelected ? 'Quartier, village…' : 'Riviera 2, Angré…' }}" required>
                                    @error('district')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="col-12">
                                    <label class="rbt-field-label" for="landmark">Repère <span class="b4" data-landmark-hint>{{ $interiorSelected ? '(gare routière, agence de transport ou lieu de retrait préféré)' : '(pour aider le livreur)' }}</span></label>
                                    <input class="rbt-input-field" type="text" id="landmark" name="landmark" value="{{ $field('landmark') }}" placeholder="{{ $interiorSelected ? 'Gare UTB, agence…' : 'Près de la pharmacie…' }}">
                                    @error('landmark')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                                <div class="col-12">
                                    <label class="rbt-field-label" for="note">Note pour la commande <span class="b4">(facultatif)</span></label>
                                    <textarea class="rbt-text-field" id="note" name="note" rows="3">{{ $field('note') }}</textarea>
                                    @error('note')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                                </div>
                                @auth
                                    <div class="col-12">
                                        <div class="rbt-check-group">
                                            <input type="checkbox" id="save_address" name="save_address" value="1" @checked(old('save_address'))>
                                            <label for="save_address">Enregistrer cette adresse dans mon carnet</label>
                                        </div>
                                    </div>
                                @endauth
                            </div>
                        </fieldset>

                        <fieldset class="mb--32">
                            <legend class="h5 mb--16">Paiement</legend>
                            {{-- Pay now online (CinetPay) or on delivery: one card per method, the whole card is clickable. --}}
                            @php
                                // Payment on delivery ticked by default (the store's choice); online payment offered next.
                                $defaultPayment = \App\Enums\PaymentMethod::CashOnDelivery->value;
                                $networks = collect(config('storefront.payment_methods'))->filter(fn ($network) => filled($network['logo'] ?? null) && file_exists(public_path($network['logo'])));
                            @endphp
                            <div class="kova-pay-options">
                                {{-- Payment on delivery first, and ticked by default; online payment second. --}}
                                @foreach (collect($paymentMethods)->sortBy(fn ($method) => $method->isOnline()) as $method)
                                    <label class="kova-pay-option" for="payment-{{ $method->value }}">
                                        <input type="radio" id="payment-{{ $method->value }}" name="payment_method" value="{{ $method->value }}" @checked(old('payment_method', $defaultPayment) === $method->value)>
                                        <span class="kova-pay-icon" aria-hidden="true"><i class="fa-solid {{ $method->isOnline() ? 'fa-mobile-screen' : 'fa-truck' }}"></i></span>
                                        <span class="kova-pay-body">
                                            <strong>{{ $method->isOnline() ? 'Payer maintenant, en ligne' : 'Payer à la livraison' }}</strong>
                                            <span>{{ $method->description() }}</span>
                                            @if ($method->isOnline() && $networks->isNotEmpty())
                                                <span class="kova-pay-logos">
                                                    @foreach ($networks as $network)
                                                        <img src="{{ asset($network['logo']) }}" alt="{{ $network['label'] }}" height="40" loading="lazy">
                                                    @endforeach
                                                </span>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            @if (collect($paymentMethods)->contains(fn ($method) => $method->isOnline()))
                                {{-- Why pay online, one reason after the other (Paramètres › Commandes); a click chooses online payment. --}}
                                @php($perks = collect(config('storefront.online_payment_perks.items'))->filter(fn ($perk) => filled($perk['text'] ?? null))->values())
                                @if ($perks->isNotEmpty())
                                    <button type="button" class="kova-pay-perks" data-pay-perks data-choose="payment-{{ \App\Enums\PaymentMethod::Online->value }}" aria-label="Choisir le paiement en ligne">
                                        <span class="kova-pay-perks__badge"><i class="fa-solid fa-bolt" aria-hidden="true"></i> {{ config('storefront.online_payment_perks.badge') ?: 'Payez en ligne' }}</span>
                                        <span class="kova-pay-perks__list" aria-live="polite">
                                            @foreach ($perks as $perk)
                                                <span @class(['kova-pay-perks__item', 'is-active' => $loop->first])><i class="fa-solid fa-{{ $perk['icon'] ?? 'circle-check' }}" aria-hidden="true"></i> {{ $perk['text'] }}</span>
                                            @endforeach
                                        </span>
                                    </button>
                                @endif
                                <p class="b4 mt--12 mb-0"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Paiement en ligne : après « Valider ma commande », vous payez sur la page sécurisée de CinetPay, puis vous revenez ici. Une commande non payée est annulée au bout de {{ app(\App\Services\Payments\OnlinePayments::class)->timeoutMinutes() }} minutes.</p>
                            @endif
                            @error('payment_method')<span class="d-block mt--4 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                        </fieldset>

                        {{-- F-053: consent ticked by default (the store's choice), still required and untickable; kept as the customer left it when the form comes back with an error. Separate optional marketing opt-in. --}}
                        <div class="rbt-check-group mb--8">
                            <input type="checkbox" id="terms" name="terms" value="1" @checked(session()->hasOldInput() ? old('terms') : true) required>
                            {{-- One span: the theme lays the label out as a flex row, which spread the links apart. --}}
                            <label for="terms"><span>J’accepte les <a href="{{ route('pages.show', 'conditions-generales-de-vente') }}" target="_blank">conditions générales de vente</a> et la <a href="{{ route('pages.show', 'politique-de-confidentialite') }}" target="_blank">politique de confidentialité</a>.<span class="rbt-text-color-danger">*</span></span></label>
                        </div>
                        @error('terms')<span class="d-block mb--8 b4 rbt-text-color-danger">{{ $message }}</span>@enderror
                        <div class="rbt-check-group">
                            <input type="checkbox" id="marketing_opt_in" name="marketing_opt_in" value="1" @checked(old('marketing_opt_in'))>
                            <label for="marketing_opt_in">Je souhaite recevoir les offres et nouveautés de {{ config('storefront.name') }} (facultatif).</label>
                        </div>
                    </div>

                    <aside class="col-lg-5">
                        {{-- Order summary: a card with each article's picture and quantity, then the totals. --}}
                        <div class="kova-summary">
                            @include('pages.checkout.summary')
                            <x-turnstile class="mt--20" />
                            <button type="submit" class="rbt-btn w-100 mt--20 kova-summary__submit"><i class="fa-solid fa-lock me-2" aria-hidden="true"></i>Valider ma commande</button>
                            <p class="kova-summary__trust"><i class="fa-solid fa-shield-halved" aria-hidden="true"></i> Commande sécurisée · Reçu avec code QR de vérification</p>
                            <a class="kova-summary__edit" href="{{ route('cart.show') }}"><i class="fa-solid fa-pen" aria-hidden="true"></i> Modifier mon panier</a>
                        </div>
                    </aside>
                </div>
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    {{-- − / + and the bin of "Votre commande": a script of its own, in plain older JavaScript (no ?., async, fetch),
         set up first, so that neither an older phone's browser nor an error elsewhere in the page leaves them dead. The
         cart changes, then "Votre commande" is drawn again (the details typed in the form stay); an emptied cart goes
         home; a line gone meanwhile (another tab, an expired session) reloads the page as it now stands. --}}
    <script>
        (function () {
            var summaryUrl = @json(route('checkout.summary'));
            var busy = false;

            function closest(element, attribute) {
                while (element && element.nodeType === 1) {
                    if (element.hasAttribute(attribute)) return element;
                    element = element.parentNode;
                }
                return null;
            }

            function token() {
                var input = document.querySelector('form[action="{{ route('checkout.store') }}"] input[name="_token"]');
                return input ? input.value : '';
            }

            function send(method, url, body, accept, done) {
                var xhr = new XMLHttpRequest();
                xhr.open(method, url, true);
                xhr.setRequestHeader('Accept', accept);
                xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
                if (body !== null) {
                    xhr.setRequestHeader('Content-Type', 'application/json');
                    xhr.setRequestHeader('X-CSRF-TOKEN', token());
                }
                xhr.onload = function () { done(xhr.status, xhr.responseText); };
                xhr.onerror = function () { window.location.reload(); };
                xhr.send(body);
            }

            function change(button, method, body) {
                if (busy) return;
                busy = true;
                var box = closest(button, 'data-checkout-summary');
                if (box) box.className += ' is-busy';

                send(method, button.getAttribute('data-checkout-qty') || button.getAttribute('data-checkout-remove'), JSON.stringify(body), 'application/json', function (status, text) {
                    if (status < 200 || status >= 300) {
                        window.location.reload();
                        return;
                    }
                    var answer = {};
                    try { answer = JSON.parse(text) || {}; } catch (error) {}
                    if (answer.redirect) {
                        window.location.assign(answer.redirect);
                        return;
                    }
                    send('GET', summaryUrl + (summaryUrl.indexOf('?') === -1 ? '?' : '&') + '_=' + new Date().getTime(), null, 'text/html', function (summaryStatus, html) {
                        if (summaryStatus !== 200 || !box) {
                            window.location.reload();
                            return;
                        }
                        box.outerHTML = html;
                        busy = false;
                        // Delivery fee and total of the chosen commune, worked out again (script below).
                        if (window.kovaCheckoutRender) {
                            try { window.kovaCheckoutRender(); } catch (error) {}
                        }
                        if (answer.message && window.kovaFlash) window.kovaFlash(answer.message, 'info');
                    });
                });
            }

            document.addEventListener('click', function (event) {
                var quantity = closest(event.target, 'data-checkout-qty');
                var remove = closest(event.target, 'data-checkout-remove');
                if (quantity && !quantity.disabled) {
                    event.preventDefault();
                    change(quantity, 'PATCH', { quantity: Number(quantity.getAttribute('data-quantity')) });
                } else if (remove) {
                    event.preventDefault();
                    change(remove, 'DELETE', {});
                }
            });
        })();
    </script>
    <script>
        // Name, phone and e-mail are kept with the cart as they are typed (on leaving a field), so that a cart left
        // here can be reminded on WhatsApp.
        (() => {
            const form = document.querySelector('form[action="{{ route('checkout.store') }}"]');
            if (!form || !window.fetch) return;
            let last = '';
            const send = () => {
                const value = (name) => (form[name] ? form[name].value : '') || '';
                const data = { customer_name: value('customer_name'), phone: value('phone'), email: value('email') };
                const key = JSON.stringify(data);
                if (key === last || !data.phone.replace(/\D/g, '')) return;
                last = key;
                fetch('{{ route('cart.contact') }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': form.querySelector('input[name="_token"]').value },
                    body: key,
                    keepalive: true,
                }).catch(() => {});
            };
            ['customer_name', 'phone', 'email'].forEach((name) => form[name] && form[name].addEventListener('change', send));
        })();

        // "Payez en ligne" band: turned by assets/js/storefront.js, as on the product pages.

        // Shows the delivery fee and total of the chosen commune; the server computes them again on validation.
        (() => {
            // Each zone may have its own free-delivery threshold and minimum order (data-threshold, data-minimum).
            const generalThreshold = @json($summary->freeShippingThreshold);
            const money = (amount) => new Intl.NumberFormat('fr-FR', { maximumFractionDigits: 0 }).format(amount).replace(/\s/g, ' ') + ' FCFA';
            const select = document.querySelector('[data-commune]');
            const cityField = document.querySelector('[data-city-field]');
            const city = document.getElementById('destination_city');

            const render = () => {
                // The amounts of "Votre commande", drawn again when a quantity changes.
                const amounts = document.querySelector('[data-checkout-summary]');
                const subtotal = Number(amounts.dataset.subtotal);
                const discount = Number(amounts.dataset.discount);
                const option = select.selectedOptions[0];

                // "Intérieur": the town to ship to opens and becomes required; the address fields speak of a shipment.
                const interior = !!option && option.hasAttribute('data-interior');
                const opening = interior && cityField.hidden;
                cityField.hidden = !interior;
                city.required = interior;
                document.querySelector('[data-district-label]').firstChild.textContent = interior ? 'Quartier ou localité' : 'Quartier';
                document.getElementById('district').placeholder = interior ? 'Quartier, village…' : 'Riviera 2, Angré…';
                document.querySelector('[data-landmark-hint]').textContent = interior ? '(gare routière, agence de transport ou lieu de retrait préféré)' : '(pour aider le livreur)';
                document.getElementById('landmark').placeholder = interior ? 'Gare UTB, agence…' : 'Près de la pharmacie…';
                const cityDelay = cityField.querySelector('[data-city-delay]');
                cityDelay.hidden = !(interior && option.dataset.delay);
                cityDelay.querySelector('span').textContent = interior && option.dataset.delay ? 'Délai indicatif : ' + option.dataset.delay : '';
                showCity();
                // Chosen by the shopper (not on page load): the town is asked at once.
                if (opening && rendered) {
                    cityField.classList.add('is-opening');
                    setTimeout(() => cityField.classList.remove('is-opening'), 400);
                    if (!city.value) city.focus();
                }

                const minimumText = document.querySelector('[data-minimum-text]');

                // Delivery: « Livraison gratuite » (nothing added to the total) with its reason, or its amount (added).
                // Free whatever the commune with a free-delivery code or when every product is « Livraison gratuite ».
                const freeAnyway = amounts.dataset.freeDelivery === '1';
                const shipping = document.querySelector('[data-shipping]');
                const note = document.querySelector('[data-shipping-note]');
                const showFee = (fee) => {
                    if (fee === 0) {
                        shipping.innerHTML = '<span class="kova-free-ship"><i class="fa-solid fa-truck-fast" aria-hidden="true"></i> Livraison gratuite</span>';
                    } else {
                        shipping.textContent = money(fee);
                    }
                };
                const showNote = (text, hint = false) => {
                    note.hidden = !text;
                    note.classList.toggle('is-hint', hint);
                    note.querySelector('span').textContent = text || '';
                };

                if (!option || !option.dataset.fee) {
                    if (freeAnyway) {
                        showFee(0);
                        showNote(amounts.dataset.freeReason);
                    } else {
                        shipping.textContent = 'Choisissez votre commune';
                        showNote('');
                    }
                    document.querySelector('[data-total]').textContent = money(subtotal - discount);
                    document.querySelector('[data-delay-text]').textContent = '';
                    minimumText.textContent = '';
                    return;
                }
                const threshold = option.dataset.threshold ? Number(option.dataset.threshold) : generalThreshold;
                const reached = threshold !== null && subtotal >= threshold;
                const fee = freeAnyway || reached ? 0 : Number(option.dataset.fee);
                showFee(fee);
                if (freeAnyway) {
                    showNote(amounts.dataset.freeReason);
                } else if (reached) {
                    showNote('Livraison gratuite dès ' + money(threshold) + ' d’achats.');
                } else if (threshold !== null && fee > 0) {
                    showNote('Plus que ' + money(threshold - subtotal) + ' d’achats pour la livraison gratuite.', true);
                } else {
                    showNote('');
                }
                document.querySelector('[data-total]').textContent = money(subtotal - discount + fee);
                document.querySelector('[data-delay-text]').textContent = [
                    option.dataset.delay ? 'Délai indicatif : ' + option.dataset.delay : '',
                    option.dataset.conditions || '',
                ].filter(Boolean).join(' · ');
                const minimum = option.dataset.minimum ? Number(option.dataset.minimum) : 0;
                minimumText.textContent = subtotal < minimum
                    ? 'Commande minimum pour cette zone : ' + money(minimum) + '. Ajoutez encore ' + money(minimum - subtotal) + ' d’articles.'
                    : '';
            };

            // "Expédition vers Bouaké": the town as typed, the known ones in their usual spelling.
            const towns = [...document.querySelectorAll('#interior-cities option')].map((item) => item.value);
            const key = (text) => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().replace(/[^a-z]/g, '');
            const knownTown = (text) => towns.find((town) => key(town) === key(text));
            function showCity() {
                const typed = city.value.trim();
                const town = typed.length >= 2 ? (knownTown(typed) || typed) : '';
                cityField.querySelector('[data-city-summary]').textContent = town ? 'Expédition vers ' + town : 'Indiquez votre ville';

                // "Votre commande": the destination, with the town for the interior ("Intérieur · Bouaké").
                const option = select.selectedOptions[0];
                const row = document.querySelector('[data-destination-row]');
                if (row) {
                    const chosen = !!option && option.value !== '';
                    const interior = chosen && option.hasAttribute('data-interior');
                    row.hidden = !chosen;
                    row.querySelector('[data-destination]').textContent = !chosen ? ''
                        : option.textContent.trim() + (interior ? ' · ' + (town || 'ville à indiquer') : '');
                }
            }
            city.addEventListener('input', showCity);
            city.addEventListener('blur', () => {
                const known = knownTown(city.value.trim());
                if (known) city.value = known;
                showCity();
            });

            let rendered = false;
            select.addEventListener('change', render);
            // Also called by the − / + script above, once "Votre commande" is drawn again.
            window.kovaCheckoutRender = render;
            try {
                render();
            } catch (error) {
                // The amounts stay as the server wrote them; the rest of the page keeps working.
                console.error(error);
            }
            rendered = true;

            const savedAddress = document.querySelector('[data-saved-address]');
            savedAddress && savedAddress.addEventListener('change', (event) => {
                const option = event.target.selectedOptions[0];
                if (!option.value) {
                    return;
                }
                document.getElementById('customer_name').value = option.dataset.recipient;
                document.getElementById('phone').value = option.dataset.phone;
                document.getElementById('district').value = option.dataset.district;
                document.getElementById('landmark').value = option.dataset.landmark || '';
                select.value = option.dataset.commune;
                city.value = option.dataset.city || '';
                render();
            });
        })();
    </script>
@endpush
