<?php

namespace App\Filament\Marketing\Resources\MarketingContactResource\Pages;

use App\Filament\Marketing\Resources\MarketingContactResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

class CreateMarketingContact extends CreateRecord
{
    protected static string $resource = MarketingContactResource::class;

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['unsubscribe_token'] = Str::random(64);
        $data['subscription_status'] = 'subscribed';
        $data['consented_at'] = now();
        $data['consent_source'] = 'Manual contact creation';
        if (blank($data['name'] ?? null)) {
            $data['name'] = trim(implode(' ', array_filter([
                $data['first_name'] ?? null,
                $data['last_name'] ?? null,
            ]))) ?: null;
        }

        return $data;
    }
}
