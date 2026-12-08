<?php

namespace App\Filament\Marketing\Resources;

use App\Filament\Marketing\Resources\MarketingCampaignResource\Pages;
use App\Models\MarketingCampaign;
use App\Services\MarketingAccess;
use App\Services\MarketingCampaignSender;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MarketingCampaignResource extends Resource
{
    protected static ?string $model = MarketingCampaign::class;

    protected static ?string $slug = 'marketing-campaigns';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Campaigns';

    protected static ?string $navigationIcon = 'heroicon-o-paper-airplane';

    protected static ?int $navigationSort = 5;

    public static function canViewAny(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('audience')
                    ->label('Audience')
                    ->getStateUsing(function (MarketingCampaign $record): string {
                        $audience = $record->segment?->name;
                        if (filled($record->direct_recipients)) {
                            $audience = $audience ? $audience.' + direct addresses' : 'Direct recipients';
                        }

                        return $audience ?: '—';
                    }),
                Tables\Columns\TextColumn::make('scheduled_at')->label('Send time')->dateTime()->sortable(),
                Tables\Columns\TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'completed' => 'success',
                        'sending', 'preparing' => 'info',
                        'paused', 'partial', 'scheduled' => 'warning',
                        default => 'gray',
                    }),
                Tables\Columns\TextColumn::make('accepted_count')
                    ->label('Sent')
                    ->getStateUsing(fn (MarketingCampaign $record): int => max(
                        (int) $record->accepted_count,
                        (int) $record->legacy_sent_count,
                    ))
                    ->sortable(),
                Tables\Columns\TextColumn::make('failed_count')
                    ->label('Issues')
                    ->getStateUsing(fn (MarketingCampaign $record): int => max(
                        (int) $record->failed_count,
                        (int) $record->legacy_failed_count,
                    ) + (int) $record->bounced_count)
                    ->sortable()->toggleable(),
                Tables\Columns\TextColumn::make('delivered_count')->label('Delivered')->sortable()->toggleable(),
            ])
            ->actions([
                Tables\Actions\Action::make('send')
                    ->label(fn (MarketingCampaign $record): string => $record->status === 'draft' ? 'Send' : 'Resume')
                    ->icon('heroicon-o-paper-airplane')
                    ->requiresConfirmation()
                    ->visible(fn (MarketingCampaign $record): bool => in_array($record->status, ['draft', 'paused', 'partial', 'failed'], true))
                    ->action(function (MarketingCampaign $record): void {
                        app(MarketingCampaignSender::class)->queue($record);
                        Notification::make()
                            ->title('Campaign queued')
                            ->body('The audience snapshot and email delivery are being processed in the background.')
                            ->success()
                            ->send();
                    }),
                Tables\Actions\Action::make('analytics')
                    ->label('Analytics')
                    ->icon('heroicon-o-chart-bar')
                    ->url(fn (MarketingCampaign $record): string => static::getUrl('view', ['record' => $record])),
                Tables\Actions\Action::make('cancel')
                    ->label('Cancel scheduled campaign')
                    ->color('danger')
                    ->requiresConfirmation()
                    ->visible(fn (MarketingCampaign $record): bool => $record->status === 'scheduled')
                    ->action(function (MarketingCampaign $record): void {
                        $record->forceFill(['status' => 'cancelled'])->save();
                        $record->recipients()->where('status', 'queued')->update([
                            'status' => 'cancelled',
                            'updated_at' => now(),
                        ]);
                        Notification::make()->title('Scheduled campaign cancelled')->success()->send();
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withCount([
            'recipients as accepted_count' => fn (Builder $query): Builder => $query->whereIn('status', ['sent', 'delivered']),
            'recipients as delivered_count' => fn (Builder $query): Builder => $query->where('status', 'delivered'),
            'recipients as bounced_count' => fn (Builder $query): Builder => $query->where('status', 'bounced'),
            'recipients as failed_count' => fn (Builder $query): Builder => $query->where('status', 'failed'),
            'deliveries as legacy_sent_count' => fn (Builder $query): Builder => $query->where('status', 'sent'),
            'deliveries as legacy_failed_count' => fn (Builder $query): Builder => $query->where('status', 'failed'),
        ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketingCampaigns::route('/'),
            'view' => Pages\ViewMarketingCampaign::route('/{record}/analytics'),
        ];
    }
}
