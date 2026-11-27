@extends('layouts.storefront')

@section('title', 'Paiement de la commande '.$order->number)
@section('robots', 'noindex, nofollow')

{{-- An online order just recorded: the pixel reports the purchase on this page (Analytics::purchaseOnThisPage()),
     then the browser goes on to CinetPay's payment page, at once once the trackers had the time to send it, at the
     latest after a few seconds (and without JavaScript, by the refresh below). --}}
@push('meta')
    <meta http-equiv="refresh" content="6;url={{ $paymentUrl }}">
@endpush

@section('content')
    <div class="rbt-section-gap2">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-6 text-center">
                    <p class="b2 mb--8">Commande enregistrée</p>
                    <p class="h3 mb--16">{{ $order->number }}</p>
                    <p class="b2 mb--24" role="status">Nous vous dirigeons vers la page de paiement sécurisée de CinetPay…</p>
                    <a class="rbt-btn" href="{{ $paymentUrl }}" data-payment-continue>Continuer vers le paiement</a>
                </div>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        (function () {
            var target = @json($paymentUrl);
            var config = window.kovaAnalytics || {};
            var granted = /(?:^|; )kova_consent=granted/.test(document.cookie);
            var meta = [].concat(config.meta || []);
            var started = Date.now();
            var gone = false;

            function go() {
                if (!gone) {
                    gone = true;
                    window.location.replace(target);
                }
            }

            // Nothing to send: straight on.
            if (!granted) {
                return go();
            }

            // Meta's script loaded (it then sends its queue, the purchase among it): a moment for the request, then on.
            // The other trackers get the same moment; at the latest after 3 seconds, whatever happened.
            (function wait() {
                var loaded = meta.length === 0 || (window.fbq && window.fbq.callMethod);

                if (loaded) {
                    return setTimeout(go, 800);
                }

                if (Date.now() - started > 3000) {
                    return go();
                }

                setTimeout(wait, 100);
            })();
        })();
    </script>
@endpush
