<?php

namespace App\Filament\Marketing\Resources\MarketingSegmentResource\Pages;

use App\Filament\Marketing\Resources\MarketingSegmentResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMarketingSegments extends ListRecords
{
    protected static string $resource = MarketingSegmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
