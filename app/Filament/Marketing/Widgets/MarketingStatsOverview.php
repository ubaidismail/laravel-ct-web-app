<?php

namespace App\Filament\Marketing\Widgets;

use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingChannel;
use App\Models\MarketingContact;
use App\Services\MarketingDailyQuota;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class MarketingStatsOverview extends BaseWidget
{
    protected function getStats(): array
    {
        $channel = MarketingChannel::query()->where('is_active', true)->first();
        $limit = (int) ($channel?->daily_limit ?? 100);
        $attemptsToday = app(MarketingDailyQuota::class)->usedToday();

        return [
            Stat::make('Subscribed contacts', MarketingContact::query()
                ->where('subscription_status', 'subscribed')
                ->whereNull('unsubscribed_at')
                ->count())
                ->icon('heroicon-o-users'),
            Stat::make('Unsubscribed contacts', MarketingContact::query()->whereNotNull('unsubscribed_at')->count())
                ->icon('heroicon-o-user-minus'),
            Stat::make('Provider accepted today', MarketingCampaignRecipient::query()->whereIn('status', ['sent', 'delivered'])->whereDate('sent_at', today())->count())
                ->icon('heroicon-o-paper-airplane'),
            Stat::make('Daily attempts remaining', max(0, $limit - $attemptsToday))
                ->description("{$attemptsToday} of {$limit} attempts used")
                ->icon('heroicon-o-clock'),
        ];
    }
}
