<?php

namespace App\Filament\Resources\BundleOffers\Pages;

use App\Filament\Pages\OffersAndBundles;
use App\Filament\Resources\BundleOffers\BundleOfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBundleOffers extends ListRecords
{
    protected static string $resource = BundleOfferResource::class;

    public function getTitle(): string
    {
        return 'Bundles';
    }

    public function getSubheading(): ?string
    {
        return 'Proposez plusieurs produits ensemble comme une seule offre à prix réduit, sur la page de chacun d’eux.';
    }

    public function getBreadcrumbs(): array
    {
        return [OffersAndBundles::getUrl() => 'Offres et bundles', 'Bundles'];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Créer un bundle')];
    }
}
