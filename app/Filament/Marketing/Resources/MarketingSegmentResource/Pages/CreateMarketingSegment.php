<?php

namespace App\Filament\Marketing\Resources\MarketingSegmentResource\Pages;

use App\Filament\Marketing\Resources\MarketingSegmentResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMarketingSegment extends CreateRecord
{
    protected static string $resource = MarketingSegmentResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }
}
