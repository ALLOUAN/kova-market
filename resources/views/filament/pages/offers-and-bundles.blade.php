{{-- "Offres et bundles" (App\Filament\Pages\OffersAndBundles): two cards, quantity offers and bundles. Styles in
     public/assets/admin/kova-admin.css (.kob-*). --}}
<x-filament-panels::page>
    <div class="kob">
        <p class="kob-lead">Deux façons d’augmenter la valeur moyenne des commandes.</p>

        <article class="kob-card">
            <div class="kob-card__body">
                <h2 class="kob-card__title"><x-filament::icon icon="heroicon-o-tag" class="kob-card__icon" /> Offres de quantité</h2>
                <p class="kob-card__text">Créez des offres de quantité et augmentez votre valeur moyenne de commande en récompensant les clients pour l’achat de plus. Exemple : 2 achetés = −10 % sur chacun, 3 achetés = −15 %.</p>
                <p class="kob-card__meta">{{ $offers['count'] }} offre{{ $offers['count'] > 1 ? 's' : '' }} en cours</p>
                <div class="kob-card__actions">
                    @if ($offers['url'])
                        <a class="kob-btn kob-btn--dark" href="{{ $offers['url'] }}"><x-filament::icon icon="heroicon-o-tag" class="kob-btn__icon" /> Offres de quantité</a>
                        <a class="kob-btn" href="{{ $offers['create'] }}"><x-filament::icon icon="heroicon-o-plus" class="kob-btn__icon" /> Créer une offre</a>
                    @else
                        <span class="kob-card__meta">Réservé à la gestion du catalogue.</span>
                    @endif
                </div>
            </div>
            <div class="kob-card__art" aria-hidden="true">
                <span class="kob-tier"><b>1</b><i></i></span>
                <span class="kob-tier is-best"><b>2</b><i></i><em>−10 %</em></span>
                <span class="kob-tier"><b>3</b><i></i><em>−15 %</em></span>
            </div>
        </article>

        <article class="kob-card">
            <div class="kob-card__body">
                <h2 class="kob-card__title"><x-filament::icon icon="heroicon-o-gift" class="kob-card__icon" /> Bundles <span class="kob-new">Nouveau</span></h2>
                <p class="kob-card__text">Créez des bundles et proposez plusieurs produits ensemble comme une seule offre à prix réduit pour augmenter la valeur moyenne des commandes. Le stock est pris sur chaque produit du bundle.</p>
                <p class="kob-card__meta">{{ $bundles['count'] }} bundle{{ $bundles['count'] > 1 ? 's' : '' }} en ligne</p>
                <div class="kob-card__actions">
                    @if ($bundles['url'])
                        <a class="kob-btn kob-btn--dark" href="{{ $bundles['url'] }}"><x-filament::icon icon="heroicon-o-gift" class="kob-btn__icon" /> Bundles</a>
                        <a class="kob-btn" href="{{ $bundles['create'] }}"><x-filament::icon icon="heroicon-o-plus" class="kob-btn__icon" /> Créer un bundle</a>
                    @else
                        <span class="kob-card__meta">Réservé à la gestion des promotions.</span>
                    @endif
                </div>
            </div>
            <div class="kob-card__art" aria-hidden="true">
                <span class="kob-box kob-box--a"></span>
                <span class="kob-box kob-box--b"></span>
                <span class="kob-box kob-box--c"></span>
            </div>
        </article>
    </div>
</x-filament-panels::page>
