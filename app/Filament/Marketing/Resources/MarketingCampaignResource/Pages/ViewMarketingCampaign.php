<?php

namespace App\Filament\Marketing\Resources\MarketingCampaignResource\Pages;

use App\Filament\Marketing\Resources\MarketingCampaignResource;
use App\Models\MarketingCampaign;
use Filament\Resources\Pages\ViewRecord;

class ViewMarketingCampaign extends ViewRecord
{
    protected static string $resource = MarketingCampaignResource::class;

    protected static string $view = 'filament.marketing.resources.campaign-analytics';

    protected function getViewData(): array
    {
        /** @var MarketingCampaign $record */
        $record = $this->getRecord();
        $recipientCount = $record->recipients()->count();
        $acceptedCount = $record->recipients()->whereIn('status', ['sent', 'delivered'])->count();
        $failedCount = $record->recipients()->where('status', 'failed')->count();

        return [
            'campaign' => $record,
            'metrics' => [
                'recipients' => max(
                    (int) $record->planned_count,
                    $recipientCount,
                    (int) $record->deliveries()->distinct('contact_id')->count('contact_id'),
                ),
                'accepted' => max(
                    $acceptedCount,
                    (int) $record->deliveries()->where('status', 'sent')->distinct('contact_id')->count('contact_id'),
                ),
                'delivered' => $record->recipients()->where('status', 'delivered')->count(),
                'bounced' => $record->recipients()->where('status', 'bounced')->count(),
                'failed' => max(
                    $failedCount,
                    (int) $record->deliveries()->where('status', 'failed')->distinct('contact_id')->count('contact_id'),
                ),
                'opened' => $record->events()->where('type', 'opened')->distinct('recipient_id')->count('recipient_id'),
                'clicked' => $record->events()->where('type', 'clicked')->distinct('recipient_id')->count('recipient_id'),
                'unsubscribed' => $record->events()->where('type', 'unsubscribed')->distinct('recipient_id')->count('recipient_id'),
            ],
            'recipientStatuses' => $record->recipients()
                ->with('contact:id,email,name')
                ->orderByDesc('id')
                ->paginate(25),
            'events' => $record->events()
                ->with('recipient:id,email')
                ->latest('occurred_at')
                ->limit(100)
                ->get(),
            'legacyDeliveries' => $recipientCount === 0
                ? $record->deliveries()->with('contact:id,email')->latest('attempted_at')->limit(100)->get()
                : collect(),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [];
    }
}
