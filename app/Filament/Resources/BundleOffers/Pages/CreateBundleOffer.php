<?php

namespace App\Filament\Resources\BundleOffers\Pages;

use App\Filament\Resources\BundleOffers\BundleOfferResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBundleOffer extends CreateRecord
{
    protected static string $resource = BundleOfferResource::class;

    public function getTitle(): string
    {
        return 'Créer un bundle';
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
