{{-- What the logo's "A" wears during an event ($accessory, App\Support\SeasonalDecor::logoAccessory): placed in
     percentages of the logo (.kova-logo-accessory--<name> in assets/css/kova.css), so it follows it at every size.
     Pure decoration, hidden from screen readers. --}}
@switch($accessory)
    @case('santa-hat')
        <svg class="kova-logo-accessory kova-logo-accessory--santa-hat" viewBox="0 0 120 100" aria-hidden="true" focusable="false">
            <path d="M14 70 C 22 38, 44 12, 72 8 C 92 6, 104 18, 106 40 C 98 30, 86 26, 78 30 C 84 42, 88 56, 90 70 Z" fill="#d61f26" />
            <path d="M78 30 C 86 26, 98 30, 106 40 C 100 36, 90 34, 82 38 Z" fill="#a3141a" />
            <rect class="kova-logo-accessory__fur" x="6" y="64" width="92" height="22" rx="11" />
            <circle class="kova-logo-accessory__fur" cx="106" cy="44" r="11" />
            @foreach ([[20, 75, 1], [38, 75, 2], [56, 75, 3], [74, 75, 4], [90, 75, 5], [40, 46, 3], [62, 26, 1], [66, 54, 5]] as [$x, $y, $tone])
                <circle class="kova-logo-accessory__led kova-logo-accessory__led--{{ $tone }}" cx="{{ $x }}" cy="{{ $y }}" r="{{ $y === 75 ? 3.6 : 2.4 }}" />
            @endforeach
        </svg>
        @break
    @case('party-hat')
        <svg class="kova-logo-accessory kova-logo-accessory--party-hat" viewBox="0 0 80 100" aria-hidden="true" focusable="false">
            <path d="M40 8 L70 88 H10 Z" fill="#d4ad4f" />
            <path d="M28 40 L52 40 M20 62 L60 62" stroke="#0a2448" stroke-width="6" />
            <circle cx="22" cy="78" r="4" fill="#c8102e" /><circle cx="48" cy="74" r="4" fill="#1d4ed8" /><circle cx="38" cy="52" r="3.5" fill="#c8102e" />
            <rect class="kova-logo-accessory__fur" x="6" y="84" width="68" height="12" rx="6" />
            <circle cx="40" cy="8" r="8" fill="#c8102e" />
            <g class="kova-logo-accessory__led kova-logo-accessory__led--4"><path d="M40 0 v-6 M47 3 l5 -4 M33 3 l-5 -4" stroke="#f1d27a" stroke-width="2.5" stroke-linecap="round" /></g>
        </svg>
        @break
    @case('heart')
        <svg class="kova-logo-accessory kova-logo-accessory--heart" viewBox="0 0 60 56" aria-hidden="true" focusable="false">
            <path class="kova-logo-accessory__beat" d="M30 52 C12 38 2 29 2 17 C2 8 9 2 17 2 C23 2 27 6 30 10 C33 6 37 2 43 2 C51 2 58 8 58 17 C58 29 48 38 30 52 Z" fill="#d61f4f" />
            <ellipse cx="17" cy="15" rx="6" ry="4" fill="#fff" opacity=".5" transform="rotate(-30 17 15)" />
        </svg>
        @break
    @case('bunny-ears')
        <svg class="kova-logo-accessory kova-logo-accessory--bunny-ears" viewBox="0 0 90 100" aria-hidden="true" focusable="false">
            <path d="M22 96 C8 70 6 20 22 6 C36 20 36 70 34 96 Z" fill="#fff" stroke="#e7e9ee" stroke-width="2" />
            <path d="M23 86 C14 66 14 30 22 18 C29 30 30 66 28 86 Z" fill="#f7a8c0" />
            <path d="M58 96 C56 70 58 20 76 8 C90 22 82 72 70 96 Z" fill="#fff" stroke="#e7e9ee" stroke-width="2" />
            <path d="M62 86 C62 66 66 32 75 20 C82 34 76 66 68 86 Z" fill="#f7a8c0" />
            <rect x="10" y="88" width="72" height="10" rx="5" fill="#8fd3b6" />
        </svg>
        @break
    @case('flower')
        <svg class="kova-logo-accessory kova-logo-accessory--flower" viewBox="0 0 60 60" aria-hidden="true" focusable="false">
            <g fill="#e86a92"><circle cx="30" cy="13" r="12" /><circle cx="46" cy="25" r="12" /><circle cx="40" cy="44" r="12" /><circle cx="20" cy="44" r="12" /><circle cx="14" cy="25" r="12" /></g>
            <circle cx="30" cy="30" r="9" fill="#f7d36a" />
        </svg>
        @break
    @case('crescent')
        <svg class="kova-logo-accessory kova-logo-accessory--crescent" viewBox="0 0 60 60" aria-hidden="true" focusable="false">
            <path d="M36 4 A26 26 0 1 0 56 44 A20 20 0 1 1 36 4 Z" fill="#d4ad4f" />
            <path class="kova-logo-accessory__led kova-logo-accessory__led--4" d="M46 16 l2.5 6 h6 l-5 4 l2 6 l-5.5 -3.5 l-5.5 3.5 l2 -6 l-5 -4 h6 z" fill="#f1d27a" />
        </svg>
        @break
    @case('flag')
        <svg class="kova-logo-accessory kova-logo-accessory--flag" viewBox="0 0 70 80" aria-hidden="true" focusable="false">
            <rect x="4" y="2" width="4" height="78" rx="2" fill="#9c7a2c" />
            <g class="kova-logo-accessory__wave">
                <rect x="8" y="6" width="18" height="34" fill="#f77f00" />
                <rect x="26" y="6" width="18" height="34" fill="#fff" stroke="#e5e7eb" stroke-width="1" />
                <rect x="44" y="6" width="18" height="34" fill="#009e60" />
            </g>
        </svg>
        @break
    @case('grad-cap')
        <svg class="kova-logo-accessory kova-logo-accessory--grad-cap" viewBox="0 0 100 70" aria-hidden="true" focusable="false">
            <path d="M24 34 v18 c0 8 52 8 52 0 v-18" fill="#1f2937" />
            <path d="M50 6 L96 26 L50 46 L4 26 Z" fill="#111827" />
            <path d="M80 30 v20" stroke="#d4ad4f" stroke-width="3" /><circle cx="80" cy="53" r="4" fill="#d4ad4f" />
        </svg>
        @break
    @case('price-tag')
        <svg class="kova-logo-accessory kova-logo-accessory--price-tag" viewBox="0 0 60 70" aria-hidden="true" focusable="false">
            <path d="M30 0 v12" stroke="#d4ad4f" stroke-width="2" />
            <path d="M14 12 h32 l8 12 v42 h-48 v-42 z" fill="#111111" />
            <circle cx="30" cy="20" r="3.5" fill="#d4ad4f" />
            <text x="30" y="54" text-anchor="middle" font-family="Arial, sans-serif" font-size="22" font-weight="700" fill="#d4ad4f">%</text>
        </svg>
        @break
@endswitch
