@props(['choose' => null])

{{-- "Payez en ligne": the reasons to pay online, one after the other (Paramètres › Commandes; storefront.js turns them),
     then how online payment goes. On the order form a click chooses online payment ($choose: the radio's id); on a
     product page the band only informs. Shown only while online payment is available. --}}
@php
    $perks = collect(config('storefront.online_payment_perks.items'))->filter(fn ($perk) => filled($perk['text'] ?? null))->values();
    $payments = app(\App\Services\Payments\OnlinePayments::class);
@endphp
@if ($perks->isNotEmpty() && $payments->isAvailable())
    <div {{ $attributes->class(['kova-pay-perks-block']) }}>
        @if ($choose)
            <button type="button" class="kova-pay-perks" data-pay-perks data-choose="{{ $choose }}" aria-label="Choisir le paiement en ligne">
        @else
            <div class="kova-pay-perks kova-pay-perks--info" data-pay-perks>
        @endif
            <span class="kova-pay-perks__badge"><i class="fa-solid fa-bolt" aria-hidden="true"></i> {{ config('storefront.online_payment_perks.badge') ?: 'Payez en ligne' }}</span>
            <span class="kova-pay-perks__list" aria-live="polite">
                @foreach ($perks as $perk)
                    <span @class(['kova-pay-perks__item', 'is-active' => $loop->first])><i class="fa-solid fa-{{ $perk['icon'] ?? 'circle-check' }}" aria-hidden="true"></i> {{ $perk['text'] }}</span>
                @endforeach
            </span>
        @if ($choose)
            </button>
        @else
            </div>
        @endif
        <p class="b4 mt--12 mb-0"><i class="fa-solid fa-lock me-1" aria-hidden="true"></i>Paiement en ligne : après « Valider ma commande », vous payez sur la page sécurisée de CinetPay, puis vous revenez ici. Une commande non payée est annulée au bout de {{ $payments->timeoutMinutes() }} minutes.</p>
    </div>
@endif
