{{-- "Audience du site" on the back-office home (App\Filament\Widgets\SiteAudience). Styles in
     public/assets/admin/kova-admin.css (.ka-*, on the .kd tokens). Refreshed every 30 seconds. --}}
@php
    $number = fn (int $value) => number_format($value, 0, ',', ' ');
    $cards = [
        ['key' => 'today', 'label' => 'Aujourd’hui', 'icon' => 'heroicon-o-sun'],
        ['key' => 'week', 'label' => '7 derniers jours', 'icon' => 'heroicon-o-calendar-days'],
        ['key' => 'month', 'label' => 'Ce mois-ci', 'icon' => 'heroicon-o-calendar'],
        ['key' => 'year', 'label' => 'Cette année', 'icon' => 'heroicon-o-chart-bar'],
    ];
    $peak = collect($bars)->sortByDesc('value')->first();
@endphp
<x-filament-widgets::widget>
    <section class="kd ka" wire:poll.30s aria-labelledby="ka-title">
        <header class="ka-head">
            <div>
                <h2 class="ka-title" id="ka-title">Audience du site</h2>
                <p class="ka-sub">Visiteurs uniques de la boutique, sans robots ni équipe</p>
            </div>
            <span class="ka-direct"><span class="kd-live" aria-hidden="true"></span> En direct · {{ now()->format('H:i') }}</span>
        </header>

        <div class="ka-kpis">
            <article class="ka-kpi ka-kpi--live">
                <span class="ka-kpi__glow" aria-hidden="true"></span>
                <p class="ka-kpi__label"><span class="ka-dot" aria-hidden="true"></span> En ligne maintenant</p>
                <p class="ka-kpi__value">{{ $number($figures['online']) }}</p>
                <p class="ka-kpi__hint">actifs ces {{ \App\Services\Storefront\SiteAudience::ONLINE_MINUTES }} dernières minutes</p>
            </article>
            @foreach ($cards as $card)
                <article class="ka-kpi">
                    <p class="ka-kpi__label"><x-filament::icon :icon="$card['icon']" class="ka-kpi__icon" /> {{ $card['label'] }}</p>
                    <p class="ka-kpi__value">{{ $number($figures[$card['key']]) }}</p>
                    <p class="ka-kpi__hint">visiteur{{ $figures[$card['key']] > 1 ? 's' : '' }}</p>
                </article>
            @endforeach
        </div>

        <div class="ka-panel">
            <div class="ka-panel__head">
                <div>
                    <h3 class="ka-panel__title">{{ $chartTitle }}</h3>
                    <p class="ka-panel__sub">
                        <strong>{{ $number($total) }}</strong> au total
                        @if ($peak && $peak['value'] > 0) · pic à <strong>{{ $peak['label'] }}</strong> ({{ $number($peak['value']) }}) @endif
                    </p>
                </div>
                <div class="ka-tabs" role="tablist" aria-label="Période">
                    @foreach ($periods as $key => $label)
                        <button type="button" role="tab" aria-selected="{{ $period === $key ? 'true' : 'false' }}"
                            @class(['ka-tab', 'is-active' => $period === $key]) wire:click="$set('period', '{{ $key }}')">{{ $label }}</button>
                    @endforeach
                </div>
            </div>

            <div @class(['ka-chart', 'is-dense' => count($bars) > 20, 'is-medium' => count($bars) === 12]) style="--ka-count: {{ count($bars) }}" wire:loading.class="is-loading" wire:key="ka-chart-{{ $period }}">
                <div class="ka-grid" aria-hidden="true"><span></span><span></span><span></span><span></span></div>
                <ol class="ka-bars">
                    @foreach ($bars as $index => $bar)
                        @php $height = $bar['value'] > 0 ? max(4, round($bar['value'] / $max * 100)) : 0; @endphp
                        <li @class(['ka-bar', 'is-current' => $bar['current'], 'is-empty' => $bar['value'] === 0, 'is-peak' => $peak && $bar['value'] > 0 && $bar['value'] === $peak['value']])
                            style="--ka-h: {{ $height }}%; --ka-i: {{ $index }}" tabindex="0"
                            aria-label="{{ $bar['label'] }} : {{ $bar['value'] }} visiteur{{ $bar['value'] > 1 ? 's' : '' }}">
                            <span class="ka-bar__tip">{{ $number($bar['value']) }}</span>
                            <span class="ka-bar__fill"></span>
                            <span class="ka-bar__label">{{ $bar['label'] }}</span>
                        </li>
                    @endforeach
                </ol>
            </div>
        </div>
    </section>
</x-filament-widgets::widget>
