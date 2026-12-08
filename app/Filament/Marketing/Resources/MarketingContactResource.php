<?php

namespace App\Filament\Marketing\Resources;

use App\Filament\Marketing\Resources\MarketingContactResource\Pages;
use App\Models\MarketingContact;
use App\Services\MarketingAccess;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class MarketingContactResource extends Resource
{
    protected static ?string $model = MarketingContact::class;

    protected static ?string $slug = 'marketing-contacts';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Contacts';

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?int $navigationSort = 10;

    public static function canViewAny(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->maxLength(255),
            Forms\Components\TextInput::make('first_name')
                ->maxLength(255),
            Forms\Components\TextInput::make('last_name')
                ->maxLength(255),
            Forms\Components\TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true)
                ->dehydrateStateUsing(fn (string $state): string => Str::lower(trim($state))),
            Forms\Components\TextInput::make('company')->maxLength(255),
            Forms\Components\TextInput::make('job_title')->maxLength(255),
            Forms\Components\TextInput::make('industry')->maxLength(255),
            Forms\Components\TextInput::make('location')->maxLength(255),
            Forms\Components\TagsInput::make('tags')
                ->separator(',')
                ->placeholder('Add a tag'),
            Forms\Components\KeyValue::make('custom_properties')
                ->label('Custom properties')
                ->keyLabel('Property')
                ->valueLabel('Value')
                ->addActionLabel('Add property'),
            Forms\Components\Checkbox::make('consent_confirmed')
                ->label('This contact has permission to receive marketing emails.')
                ->accepted()
                ->required()
                ->dehydrated(false)
                ->visible(fn (?MarketingContact $record): bool => $record === null),
            Forms\Components\Placeholder::make('subscription_status')
                ->label('Subscription status')
                ->content(fn (?MarketingContact $record): string => match ($record?->subscription_status) {
                    'unsubscribed' => 'Opted out',
                    'bounced' => 'Bounced',
                    'suppressed' => 'Suppressed',
                    default => $record?->unsubscribed_at ? 'Opted out' : 'Subscribed',
                }),
            Forms\Components\Placeholder::make('consented_at')
                ->label('Consent recorded')
                ->content(fn (?MarketingContact $record): string => $record?->consented_at?->toDateTimeString() ?? 'Not recorded')
                ->visible(fn (?MarketingContact $record): bool => $record !== null),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('company')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('job_title')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('industry')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('location')->searchable()->toggleable(),
                Tables\Columns\TextColumn::make('tags')
                    ->getStateUsing(fn (MarketingContact $record): string => implode(', ', $record->tags ?? []))
                    ->badge(),
                Tables\Columns\TextColumn::make('subscription_status')
                    ->label('Status')
                    ->getStateUsing(fn (MarketingContact $record): string => match ($record->subscription_status) {
                        'unsubscribed' => 'Opted out',
                        'bounced' => 'Bounced',
                        'suppressed' => 'Suppressed',
                        default => $record->unsubscribed_at ? 'Opted out' : 'Subscribed',
                    })
                    ->badge()
                    ->color(fn (string $state): string => $state === 'Subscribed' ? 'success' : 'gray'),
                Tables\Columns\TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\Filter::make('tag')
                    ->form([
                        Forms\Components\TextInput::make('tag')
                            ->label('Tag'),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => filled($data['tag'] ?? null)
                        ? $query->whereJsonContains('tags', $data['tag'])
                        : $query),
                Tables\Filters\SelectFilter::make('subscription_status')
                    ->label('Subscription')
                    ->options([
                        'subscribed' => 'Subscribed',
                        'unsubscribed' => 'Opted out',
                        'bounced' => 'Bounced',
                        'suppressed' => 'Suppressed',
                    ]),
                Tables\Filters\SelectFilter::make('industry')
                    ->options(fn (): array => MarketingContact::query()
                        ->whereNotNull('industry')
                        ->distinct()
                        ->orderBy('industry')
                        ->pluck('industry', 'industry')
                        ->all()),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketingContacts::route('/'),
            'create' => Pages\CreateMarketingContact::route('/create'),
            'edit' => Pages\EditMarketingContact::route('/{record}/edit'),
        ];
    }
}
