<?php

namespace App\Filament\Resources\QuantityOffers\Pages;

use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use Filament\Resources\Pages\CreateRecord;

class CreateQuantityOffer extends CreateRecord
{
    protected static string $resource = QuantityOfferResource::class;

    public function getTitle(): string
    {
        return 'Créer une offre de quantité';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
