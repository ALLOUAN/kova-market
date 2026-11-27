{{-- Top of the back-office home (App\Filament\Widgets\DashboardOverview). Styles in public/assets/admin/kova-admin.css
     (.kd-* shared with the delivery dashboard, .kh-* here). Refreshed every minute. --}}
@php
    use App\Filament\Widgets\DashboardOverview;
    $money = fn (int $amount) => \App\Support\Money::format($amount);
    $hour = (int) now()->format('G');
    $greeting = $hour < 18 ? 'Bonjour' : 'Bonsoir';
    $trendClass = fn (?string $trend) => ['kh-trend', 'is-up' => $trend && str_starts_with($trend, '+'), 'is-down' => $trend && str_starts_with($trend, '−')];
    // A 7-day curve: the line, the area under it and its last point (viewBox 100 × 28).
    $spark = function (array $values): array {
        $line = DashboardOverview::sparkline($values);
        [$x, $y] = explode(',', \Illuminate\Support\Str::afterLast($line, ' '));

        return ['line' => $line, 'area' => '0,28 '.$line.' 100,28', 'x' => $x, 'y' => $y];
    };
    $days = collect(range(6, 0))->map(fn (int $ago) => ucfirst(mb_substr(now()->subDays($ago)->translatedFormat('D'), 0, 1)));
@endphp
<x-filament-widgets::widget>
    <div class="kd kh" wire:poll.60s>
        <header class="kd-hero kh-hero">
            <div class="kd-hero__text">
                <p class="kd-hero__eyebrow">
                    <span class="kh-chip"><span class="kd-live" aria-hidden="true"></span> En direct</span>
                    {{ ucfirst(now()->translatedFormat('l j F Y')) }} · {{ now()->format('H:i') }}
                </p>
                <h1 class="kd-hero__title">{{ $greeting }} {{ $firstName }} <span class="kh-wave" aria-hidden="true">👋</span></h1>
                <p class="kd-hero__lead">
                    @if ($showSales)
                        Aujourd’hui : <strong>{{ $figures['orders'] }}</strong> vente{{ $figures['orders'] > 1 ? 's' : '' }} pour {{ $money($figures['revenue']) }}@if ($todo->isNotEmpty()), et <strong>{{ $todo->count() }}</strong> point{{ $todo->count() > 1 ? 's' : '' }} à traiter.@else. Tout est à jour.@endif
                    @elseif ($todo->isNotEmpty())
                        <strong>{{ $todo->count() }}</strong> point{{ $todo->count() > 1 ? 's' : '' }} demande{{ $todo->count() > 1 ? 'nt' : '' }} votre attention.
                    @else
                        Tout est à jour. Bonne journée !
                    @endif
                </p>
                <nav class="kd-hero__actions" aria-label="Raccourcis">
                    @foreach ($shortcuts as $shortcut)
                        <a @class(['kd-btn', 'kd-btn--light' => $shortcut['primary'], 'kd-btn--ghost' => ! $shortcut['primary']]) href="{{ $shortcut['url'] }}" @if ($shortcut['external']) target="_blank" rel="noopener" @endif>
                            <x-filament::icon :icon="$shortcut['icon']" class="kd-btn__icon" /> {{ $shortcut['label'] }}
                        </a>
                    @endforeach
                </nav>
            </div>

            {{-- The day at a glance, with the last 7 days as bars (today in orange). --}}
            @if ($showSales)
                @php
                    $max = max(1, ...$figures['week_revenue']);
                @endphp
                <aside class="kh-today" aria-label="La journée en bref">
                    <p class="kh-today__label">Aujourd’hui</p>
                    <p class="kh-today__value">{{ $money($figures['revenue']) }}</p>
                    <p class="kh-today__meta"><x-filament::icon icon="heroicon-m-shopping-bag" class="kh-today__icon" /> {{ $figures['orders'] }} vente{{ $figures['orders'] > 1 ? 's' : '' }}</p>
                    <div class="kh-bars" role="img" aria-label="Chiffre d’affaires des 7 derniers jours">
                        @foreach ($figures['week_revenue'] as $index => $value)
                            <span @class(['kh-bars__col', 'is-today' => $loop->last]) title="{{ $money($value) }}">
                                <span class="kh-bars__bar" style="--h: {{ max(4, (int) round($value / $max * 100)) }}%"></span>
                                <span class="kh-bars__day">{{ $days[$index] ?? '' }}</span>
                            </span>
                        @endforeach
                    </div>
                </aside>
            @else
                <aside class="kh-today kh-today--todo" aria-label="À traiter">
                    <p class="kh-today__label">À traiter</p>
                    <p class="kh-today__value">{{ $todo->count() }}</p>
                    <p class="kh-today__meta">point{{ $todo->count() > 1 ? 's' : '' }} en attente</p>
                </aside>
            @endif
        </header>

        @if ($showSales)
            @php
                $revenueTrend = DashboardOverview::trend($figures['revenue'], $figures['revenue_before']);
                $ordersTrend = DashboardOverview::trend($figures['orders'], $figures['orders_before']);
                $weekTrend = DashboardOverview::trend($figures['week_total'], $figures['week_total_before']);
                $revenueSpark = $spark($figures['week_revenue']);
                $ordersSpark = $spark($figures['week_orders']);
            @endphp
            <section class="kd-kpis kh-kpis" aria-label="Chiffres du jour">
                <div class="kd-kpi kh-kpi kh-kpi--orange">
                    <span class="kd-kpi__icon kd-tone-orange"><x-filament::icon icon="heroicon-o-banknotes" /></span>
                    <span class="kd-kpi__label">Chiffre d’affaires du jour</span>
                    <span class="kd-kpi__value kd-kpi__value--money">{{ $money($figures['revenue']) }}</span>
                    <span class="kd-kpi__hint">
                        Hier : {{ $money($figures['revenue_before']) }}@if ($revenueTrend) · <span @class($trendClass($revenueTrend))>{{ $revenueTrend }}</span>@endif
                    </span>
                    <svg class="kh-spark" viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true"><polygon points="{{ $revenueSpark['area'] }}" /><polyline points="{{ $revenueSpark['line'] }}" /></svg>
                </div>
                <div class="kd-kpi kh-kpi kh-kpi--navy">
                    <span class="kd-kpi__icon kd-tone-navy"><x-filament::icon icon="heroicon-o-shopping-bag" /></span>
                    <span class="kd-kpi__label">Ventes du jour</span>
                    <span class="kd-kpi__value">{{ $figures['orders'] }}</span>
                    <span class="kd-kpi__hint">
                        Hier : {{ $figures['orders_before'] }}@if ($ordersTrend) · <span @class($trendClass($ordersTrend))>{{ $ordersTrend }}</span>@endif
                    </span>
                    <svg class="kh-spark" viewBox="0 0 100 28" preserveAspectRatio="none" aria-hidden="true"><polygon points="{{ $ordersSpark['area'] }}" /><polyline points="{{ $ordersSpark['line'] }}" /></svg>
                </div>
                {{-- The orders to handle are in "À faire maintenant": here, the week against the one before. --}}
                <div class="kd-kpi kh-kpi kh-kpi--green">
                    <span class="kd-kpi__icon kd-tone-green"><x-filament::icon icon="heroicon-o-arrow-trending-up" /></span>
                    <span class="kd-kpi__label">7 derniers jours</span>
                    <span class="kd-kpi__value kd-kpi__value--money">{{ $money($figures['week_total']) }}</span>
                    <span class="kd-kpi__hint">
                        Semaine d’avant : {{ $money($figures['week_total_before']) }}@if ($weekTrend) · <span @class($trendClass($weekTrend))>{{ $weekTrend }}</span>@endif
                    </span>
                </div>
                <div class="kd-kpi kh-kpi kh-kpi--gold">
                    <span class="kd-kpi__icon kd-tone-gold"><x-filament::icon icon="heroicon-o-shopping-cart" /></span>
                    <span class="kd-kpi__label">Panier moyen</span>
                    <span class="kd-kpi__value kd-kpi__value--money">{{ $money($figures['basket']) }}</span>
                    <span class="kd-kpi__hint">30 derniers jours · {{ $figures['month_orders'] }} vente{{ $figures['month_orders'] > 1 ? 's' : '' }}</span>
                </div>
            </section>
        @endif

        <section @class(['kd-card', 'kd-watch', 'kh-todo', 'is-calm' => $todo->isEmpty()]) aria-labelledby="kh-todo-title">
            <header class="kd-card__head">
                <h2 id="kh-todo-title"><x-filament::icon icon="heroicon-o-bolt" class="kh-head-icon" /> À faire maintenant</h2>
                <span @class(['kd-count', 'is-hot' => $todo->isNotEmpty()])>{{ $todo->count() }}</span>
            </header>
            @if ($todo->isEmpty())
                <div class="kd-empty">
                    <x-filament::icon icon="heroicon-o-shield-check" class="kd-empty__icon" />
                    <p><strong>Rien en attente</strong><br>Commandes, livraisons, stock et messages sont à jour.</p>
                </div>
            @else
                <ul class="kh-todo__grid">
                    @foreach ($todo as $item)
                        <li style="--i: {{ $loop->index }}">
                            <a class="kh-task kh-task--{{ $item['tone'] }}" href="{{ $item['url'] }}">
                                <span class="kh-task__icon"><x-filament::icon :icon="$item['icon']" /></span>
                                <span class="kh-task__text">
                                    <strong><span class="kh-task__count">{{ $item['count'] }}</span> {{ $item['label'] }}</strong>
                                    <span>{{ $item['hint'] }}</span>
                                </span>
                                <x-filament::icon icon="heroicon-m-arrow-right" class="kh-task__go" />
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
</x-filament-widgets::widget>
