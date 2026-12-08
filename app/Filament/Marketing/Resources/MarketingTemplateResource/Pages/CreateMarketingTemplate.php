<?php

namespace App\Filament\Marketing\Resources\MarketingTemplateResource\Pages;

use App\Filament\Marketing\Resources\MarketingTemplateResource;
use Filament\Resources\Pages\CreateRecord;

class CreateMarketingTemplate extends CreateRecord
{
    protected static string $resource = MarketingTemplateResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['created_by'] = auth()->id();

        return $data;
    }
}
