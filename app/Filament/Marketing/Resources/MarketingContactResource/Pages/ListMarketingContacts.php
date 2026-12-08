<?php

namespace App\Filament\Marketing\Resources\MarketingContactResource\Pages;

use App\Filament\Marketing\Resources\MarketingContactResource;
use App\Services\MarketingCustomerImporter;
use Filament\Actions;
use Filament\Forms;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;

class ListMarketingContacts extends ListRecords
{
    protected static string $resource = MarketingContactResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Actions\CreateAction::make(),
            Actions\Action::make('importCustomers')
                ->label('Import existing customers')
                ->icon('heroicon-o-user-plus')
                ->modalHeading('Import existing customers')
                ->modalDescription('This imports all customer accounts with valid email addresses. Confirm they have marketing permission; existing opt-outs and suppressed addresses will stay excluded.')
                ->form([
                    Forms\Components\Checkbox::make('consent_confirmed')
                        ->label('I confirm these customers have permission to receive marketing emails.')
                        ->accepted()
                        ->required(),
                ])
                ->action(function (array $data): void {
                    $result = app(MarketingCustomerImporter::class)->importSubscribedCustomers(
                        (bool) ($data['consent_confirmed'] ?? false),
                    );

                    Notification::make()
                        ->title('Customer contacts imported')
                        ->body("{$result['created']} added; {$result['skipped']} existing, opted-out, suppressed, or invalid customers skipped.")
                        ->success()
                        ->send();
                }),
        ];
    }
}
