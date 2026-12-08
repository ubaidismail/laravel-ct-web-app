<?php

namespace App\Filament\Marketing\Resources\MarketingTemplateResource\Pages;

use App\Filament\Marketing\Resources\MarketingTemplateResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMarketingTemplates extends ListRecords
{
    protected static string $resource = MarketingTemplateResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
        ];
    }
}
