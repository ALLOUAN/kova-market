<?php

namespace App\Filament\Resources\BundleOffers\Pages;

use App\Filament\Resources\BundleOffers\BundleOfferResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditBundleOffer extends EditRecord
{
    protected static string $resource = BundleOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
