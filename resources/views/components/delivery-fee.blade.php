@props(['fee' => null, 'free' => false, 'pending' => 'Choisissez votre commune'])

{{-- The delivery line's amount, the same on every step (cart, side cart, order form, confirmation, customer area):
     « Livraison gratuite » in green when it costs nothing, its amount when it is to pay, else what is still needed to
     know it (the commune). --}}
@if ($free || $fee === 0)
    <span {{ $attributes->class(['kova-free-ship']) }}><i class="fa-solid fa-truck-fast" aria-hidden="true"></i> Livraison gratuite</span>
@elseif ($fee === null)
    <span {{ $attributes->class(['kova-ship-pending']) }}>{{ $pending }}</span>
@else
    <span {{ $attributes }}>@money($fee)</span>
@endif
