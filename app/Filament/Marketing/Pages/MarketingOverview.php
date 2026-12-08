<?php

namespace App\Filament\Marketing\Pages;

use App\Filament\Marketing\Widgets\MarketingStatsOverview;
use App\Services\MarketingAccess;
use Filament\Pages\Page;

class MarketingOverview extends Page
{
    protected static ?string $slug = 'marketing-overview';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Overview';

    protected static ?string $navigationIcon = 'heroicon-o-home';

    protected static ?int $navigationSort = 0;

    protected static string $view = 'filament.marketing.pages.overview';

    public static function canAccess(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    protected function getHeaderWidgets(): array
    {
        return [MarketingStatsOverview::class];
    }
}
