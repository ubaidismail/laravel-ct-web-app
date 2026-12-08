<?php

namespace App\Filament\Marketing\Resources\MarketingContactPropertyResource\Pages;

use App\Filament\Marketing\Resources\MarketingContactPropertyResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMarketingContactProperties extends ListRecords
{
    protected static string $resource = MarketingContactPropertyResource::class;

    protected function getHeaderActions(): array
    {
        return [Actions\CreateAction::make()];
    }
}
