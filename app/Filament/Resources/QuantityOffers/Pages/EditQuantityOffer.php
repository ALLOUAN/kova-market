<?php

namespace App\Filament\Resources\QuantityOffers\Pages;

use App\Filament\Resources\QuantityOffers\QuantityOfferResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditQuantityOffer extends EditRecord
{
    protected static string $resource = QuantityOfferResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
