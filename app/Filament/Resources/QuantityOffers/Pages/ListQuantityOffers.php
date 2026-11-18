<?php

namespace App\Filament\Resources\QuantityOffers\Pages;

use App\Filament\Pages\OffersAndBundles;
use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListQuantityOffers extends ListRecords
{
    protected static string $resource = QuantityOfferResource::class;

    public function getTitle(): string
    {
        return 'Offres de quantité';
    }

    public function getSubheading(): ?string
    {
        return 'Augmentez le panier moyen en récompensant les clients qui achètent plus.';
    }

    public function getBreadcrumbs(): array
    {
        return [OffersAndBundles::getUrl() => 'Offres et bundles', 'Offres de quantité'];
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Créer une offre')];
    }
}
