{{-- Event decoration of the storefront ($decor: an event of config/decorations.php, App\Support\SeasonalDecor): on
     wide screens a column in each white margin (ribbon, pieces hanging on threads, sparkles, a scene at the bottom), on
     laptops, tablets and phones a garland hanging under the header. Inline SVG, nothing to download; never
     clickable, hidden from screen readers. Styles: .kxd-* in assets/css/kova.css. --}}
@php
    // Where the pieces hang: thread x, thread top, thread end, size of the piece.
    $slots = [[44, 20, 230, 62], [98, 28, 120, 42], [140, 22, 330, 54], [186, 60, 190, 68], [70, 24, 420, 46], [214, 20, 470, 42]];
    $sparkleSpots = [[112, 210, 22], [20, 340, 18], [176, 300, 26], [150, 440, 18], [200, 380, 18], [24, 140, 16], [90, 560, 20]];
    $hanging = $decor['hanging'];
    $sparkles = $decor['sparkles'];
    $garland = $decor['garland'];
    $ribbon = $decor['ribbon'];
    $year = now()->month === 12 ? now()->year + 1 : now()->year;
    $needed = [...$hanging, ...array_column($sparkles, 0), ...array_column($decor['bottom'], 0), ...$garland, ...($decor['key'] === 'christmas' ? ['holly'] : [])];
@endphp
<div class="kxd kxd--{{ $decor['key'] }}" aria-hidden="true">
    @include('partials.decor.symbols', ['needed' => $needed])

    {{-- Wide screens: the event's illustration in each margin (only downloaded where it shows: lazy and hidden on
         smaller screens). --}}
    @if ($decor['image'] ?? false)
        @foreach (['left', 'right'] as $side)
            <div class="kxd__side kxd__side--image kxd__side--{{ $side }}">
                @if (! empty($decor['scene']))
                    {{-- The picture in layers (php artisan decor:scenes): its still background, and each element that
                         moves put back in its hole, turning around its own pivot; the right side is the left one
                         mirrored. --}}
                    @php
                        // Mirrored scene: the left layers shown flipped on the right. Else each side has its own layers,
                        // the boxes mirrored on the right.
                        $mirror = $decor['scene_mirror'] ?? false;
                        $layerSide = $mirror ? 'left' : $side;
                        $flip = ! $mirror && $side === 'right';
                        $file = fn (string $name) => asset("assets/images/decor/{$decor['key']}-scene-{$layerSide}-{$name}.webp").'?v='.@filemtime(public_path("assets/images/decor/{$decor['key']}-scene-{$layerSide}-{$name}.webp"));
                        [$sceneWidth, $sceneHeight] = getimagesize(public_path("assets/images/decor/{$decor['key']}-scene-{$layerSide}-base.webp")) ?: [440, 1100];
                    @endphp
                    <div @class(['kxd__scene', 'kxd__scene--mirror' => $mirror]) style="aspect-ratio: {{ $sceneWidth }} / {{ $sceneHeight }}">
                        <img class="kxd__scene-base" src="{{ $file('base') }}" alt="" loading="lazy" decoding="async">
                        @foreach ($decor['scene'] as $i => [$name, [$x, $y, $width, $height], [$pivotX, $pivotY], $move])
                            @php
                                if ($flip) {
                                    [$x, $pivotX] = [$sceneWidth - $x - $width, $sceneWidth - $pivotX];
                                }
                            @endphp
                            <img class="kxd__part kxd__part--{{ $move }}" src="{{ $file($name) }}" alt="" loading="lazy" decoding="async"
                                style="left: {{ round($x / $sceneWidth * 100, 3) }}%; top: {{ round($y / $sceneHeight * 100, 3) }}%; width: {{ round($width / $sceneWidth * 100, 3) }}%; transform-origin: {{ round(($pivotX - $x) / $width * 100, 2) }}% {{ round(($pivotY - $y) / $height * 100, 2) }}%; --kxd-delay: -{{ $i * 0.9 }}s">
                        @endforeach
                    </div>
                @else
                    <img src="{{ asset("assets/images/decor/{$decor['key']}-{$side}.webp") }}?v={{ @filemtime(public_path("assets/images/decor/{$decor['key']}-{$side}.webp")) }}" alt="" loading="lazy" decoding="async" width="440" height="1100">
                @endif
                {{-- The event's sparkles moving over the picture: falling confetti or petals, rising hearts, twinkling
                     stars ("motion"); each one its own place, size, speed and start. --}}
                <div class="kxd__particles kxd__particles--{{ $decor['motion'] ?? 'twinkle' }}">
                    @foreach ([[8, 12, 22, 9], [30, 60, 18, 12], [50, 30, 24, 10], [68, 78, 18, 13], [84, 18, 20, 11], [18, 88, 16, 14]] as $i => [$x, $y, $size, $duration])
                        @php([$piece, $colour] = $sparkles[$i % count($sparkles)])
                        <svg class="kxd__particle" viewBox="0 0 50 50" focusable="false" @if ($colour) color="{{ $colour }}" @endif
                            style="--kxd-px: {{ $x }}%; --kxd-py: {{ $y }}%; --kxd-ps: {{ $size }}px; --kxd-pd: {{ $duration }}s; --kxd-pdelay: -{{ round(fmod($i * $duration / 6 * 5, $duration), 1) }}s"><use href="#kxd-{{ $piece }}" /></svg>
                    @endforeach
                </div>
            </div>
        @endforeach
    @endif

    {{-- Wide screens without illustration: one drawn column in each margin, the right one mirrored. --}}
    @foreach ($decor['image'] ?? false ? [] : ['left', 'right'] as $side)
        <div class="kxd__side kxd__side--{{ $side }}">
            {{-- The top of the column, 240 × 640 units: a still drawing (ribbon, bow, holly), and above it each hanging
                 piece and each sparkle as its own element, so that the browser moves them on the graphics card
                 without drawing the column again at every frame. --}}
            <div class="kxd__hanging">
                <svg class="kxd__hanging-still" viewBox="0 0 240 640" preserveAspectRatio="xMidYMin meet" focusable="false">
                    {{-- Ribbon along the top: one colour with a trim, or stripes (a flag's colours). --}}
                    @if (count($ribbon) > 2)
                        @foreach ($ribbon as $i => $colour)
                            <rect x="0" y="{{ $i * 8 }}" width="240" height="8" fill="{{ $colour }}" />
                        @endforeach
                    @else
                        <path d="M0 0 H240 V14 C200 30 160 4 120 18 C80 32 40 6 0 22 Z" fill="{{ $ribbon[0] }}" />
                        <path d="M0 22 C40 6 80 32 120 18 C160 4 200 30 240 14" fill="none" stroke="{{ $ribbon[1] }}" stroke-width="3" />
                    @endif
                    @if ($decor['bow'] ?? false)
                        <g>
                            <path d="M176 16 c-22 -18 -40 -6 -30 10 c8 12 22 2 30 -10 z" fill="{{ $ribbon[0] }}" stroke="rgba(0,0,0,.2)" stroke-width="2" />
                            <path d="M176 16 c22 -18 40 -6 30 10 c-8 12 -22 2 -30 -10 z" fill="{{ $ribbon[0] }}" stroke="rgba(0,0,0,.2)" stroke-width="2" />
                            <path d="M172 20 l-12 40 l10 -6 l6 10 z M180 20 l12 40 l-10 -6 l-6 10 z" fill="{{ $ribbon[0] }}" opacity=".85" />
                            <circle cx="176" cy="17" r="7" fill="{{ $ribbon[1] }}" />
                        </g>
                    @endif
                    @if ($decor['key'] === 'christmas')
                        <use href="#kxd-holly" x="16" y="10" width="72" height="45" />
                    @endif
                </svg>

                {{-- Pieces on threads, each swinging from its own point. --}}
                @foreach ($slots as $i => [$x, $top, $end, $size])
                    <span class="kxd__piece kxd__swing" style="left: {{ round(($x - $size / 2) / 2.4, 3) }}%; top: {{ round($top / 6.4, 3) }}%; width: {{ round($size / 2.4, 3) }}%; height: {{ round(($end - $top + $size * 1.15) / 6.4, 3) }}%; --kxd-thread: {{ $decor['thread'] }}; --kxd-delay: -{{ $i * 0.7 }}s">
                        <svg viewBox="0 0 60 70" focusable="false"><use href="#kxd-{{ $hanging[$i % count($hanging)] }}" /></svg>
                    </span>
                @endforeach

                {{-- Sparkles between them. --}}
                @foreach ($sparkleSpots as $i => [$x, $y, $size])
                    @php([$piece, $colour] = $sparkles[$i % count($sparkles)])
                    <svg @class(['kxd__piece', 'kxd__twinkle', 'kxd__twinkle--late' => $i % 2]) viewBox="0 0 50 50" focusable="false" @if ($colour) color="{{ $colour }}" @endif
                        style="left: {{ round($x / 2.4, 3) }}%; top: {{ round($y / 6.4, 3) }}%; width: {{ round($size / 2.4, 3) }}%"><use href="#kxd-{{ $piece }}" /></svg>
                @endforeach
            </div>

            <svg class="kxd__gifts" viewBox="0 0 240 150" preserveAspectRatio="xMidYMax meet" focusable="false">
                @if (filled($decor['caption'] ?? null))
                    <text class="kxd__caption" x="120" y="34" text-anchor="middle" @if ($side === 'right') transform="translate(240 0) scale(-1 1)" @endif>{{ str_replace(':year', $year, $decor['caption']) }}</text>
                @endif
                @foreach ($decor['bottom'] as [$piece, $x, $y, $w, $h])
                    <use href="#kxd-{{ $piece }}" x="{{ $x }}" y="{{ $y }}" width="{{ $w }}" height="{{ $h }}" />
                @endforeach
            </svg>
        </div>
    @endforeach

    {{-- Laptops, tablets and phones: a garland hanging under the header. --}}
    <div class="kxd__garland" style="--kxd-garland: {{ $ribbon[0] }}; --kxd-garland-trim: {{ $ribbon[1] }}; --kxd-thread: {{ $decor['thread'] }}">
        @foreach ([4, 9, 6, 3, 8, 5, 10, 4, 7, 9, 5, 10, 6, 8] as $i => $length)
            <span class="kxd__drop" style="--kxd-len: {{ $length }}px; --kxd-delay: -{{ $i * 0.4 }}s">
                <svg viewBox="0 0 60 70" focusable="false"><use href="#kxd-{{ $garland[$i % count($garland)] }}" color="#c8102e" /></svg>
            </span>
        @endforeach
    </div>
</div>
