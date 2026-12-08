<?php

namespace App\Filament\Marketing\Resources\MarketingCampaignResource\Pages;

use App\Filament\Marketing\Resources\MarketingCampaignResource;
use Filament\Actions;
use Filament\Resources\Pages\ListRecords;

class ListMarketingCampaigns extends ListRecords
{
    protected static string $resource = MarketingCampaignResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\Action::make('createCampaign')
                ->label('Create campaign')
                ->icon('heroicon-o-paper-airplane')
                ->url(fn (): string => \App\Filament\Marketing\Pages\SendCampaign::getUrl()),
        ];
    }
}
