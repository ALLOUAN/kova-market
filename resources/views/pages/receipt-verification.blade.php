@extends('layouts.storefront')

@section('title', 'Vérifier un reçu')
@section('robots', 'noindex, nofollow')

{{-- Receipt check (App\Http\Controllers\ReceiptVerificationController): the verdict, then the order's essentials to
     compare with the paper. No phone, e-mail or address: whoever scans the receipt only learns that it is genuine. --}}
@section('content')
    <x-page-header title="Vérifier un reçu" />

    <div class="rbt-section-gap2">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-6">
                    @if ($checked && $order)
                        <div class="kova-verify kova-verify--ok" role="status">
                            <span class="kova-verify__icon"><i class="fa-solid fa-circle-check" aria-hidden="true"></i></span>
                            <div>
                                <p class="kova-verify__title">Reçu authentique</p>
                                <p class="kova-verify__text">Ce reçu a bien été émis par {{ config('storefront.name') }}. Vérifiez que les informations ci-dessous sont celles du papier.</p>
                            </div>
                        </div>
                        <dl class="kova-verify__facts">
                            <div><dt>Commande</dt><dd>{{ $order->number }}</dd></div>
                            <div><dt>Passée le</dt><dd>{{ $order->created_at->format('d/m/Y à H:i') }}</dd></div>
                            <div><dt>Client</dt><dd>{{ $customer }}</dd></div>
                            <div><dt>Produits</dt><dd>{{ $order->items_count }}</dd></div>
                            <div><dt>Montant total</dt><dd class="kova-verify__total">@money($order->total)</dd></div>
                            <div><dt>Paiement</dt><dd><span @class(['kova-verify__pill', 'is-paid' => $paid])>{{ $order->payment_status->getLabel() }}</span></dd></div>
                            <div><dt>Statut</dt><dd>{{ $order->status->getLabel() }}</dd></div>
                        </dl>
                        <p class="b4 mt--16 mb-0"><i class="fa-solid fa-circle-info me-1" aria-hidden="true"></i>Si le montant ou le paiement diffère du papier, le reçu a été modifié : fiez-vous à cette page.</p>
                    @else
                        @if ($checked)
                            <div class="kova-verify kova-verify--ko" role="alert">
                                <span class="kova-verify__icon"><i class="fa-solid fa-circle-xmark" aria-hidden="true"></i></span>
                                <div>
                                    <p class="kova-verify__title">Reçu non reconnu</p>
                                    <p class="kova-verify__text">Aucun reçu {{ config('storefront.name') }} ne correspond à ce numéro et à ce code. Vérifiez votre saisie ; en cas de doute, contactez-nous.</p>
                                </div>
                            </div>
                        @else
                            <p class="b2 mb--24">Scannez le code QR imprimé sur le reçu, ou saisissez le numéro de commande et le code de vérification écrits dessous.</p>
                        @endif
                        <form method="GET" action="{{ route('receipts.verify') }}" class="kova-verify__form mt--24">
                            <label class="b3 rbt-text-bold" for="verify-number">Numéro de commande</label>
                            <input id="verify-number" name="numero" value="{{ $number }}" placeholder="KM-261119-0003" required>
                            <label class="b3 rbt-text-bold mt--16" for="verify-code">Code de vérification</label>
                            <input id="verify-code" name="code" value="{{ $code }}" placeholder="XXXXX-XXXXX" required>
                            <button type="submit" class="rbt-btn w-100 mt--24">Vérifier</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
