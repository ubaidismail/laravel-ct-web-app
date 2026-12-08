<?php

namespace App\Filament\Marketing\Resources;

use App\Filament\Marketing\Resources\MarketingSegmentResource\Pages;
use App\Models\MarketingSegment;
use App\Services\MarketingAccess;
use App\Services\MarketingContactFields;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class MarketingSegmentResource extends Resource
{
    protected static ?string $model = MarketingSegment::class;

    protected static ?string $slug = 'marketing-segments';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Segments';

    protected static ?string $navigationIcon = 'heroicon-o-user-group';

    protected static ?int $navigationSort = 30;

    public static function canViewAny(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')->required()->maxLength(255),
            Forms\Components\TextInput::make('description')->maxLength(1000),
            Forms\Components\Select::make('type')
                ->label('Segment type')
                ->options(['dynamic' => 'Dynamic rules', 'static' => 'Static contact list'])
                ->default('dynamic')
                ->required()
                ->live(),
            Forms\Components\Select::make('rules.match')
                ->label('Match contacts that meet')
                ->options(['all' => 'All conditions (AND)', 'any' => 'Any condition (OR)'])
                ->default('all')
                ->visible(fn (Forms\Get $get): bool => $get('type') !== 'static'),
            Forms\Components\Repeater::make('rules.conditions')
                ->label('Conditions')
                ->schema([
                    Forms\Components\Select::make('field')
                        ->options(fn (): array => app(MarketingContactFields::class)->options())
                        ->searchable()
                        ->required(),
                    Forms\Components\Select::make('operator')
                        ->options(fn (): array => app(MarketingContactFields::class)->operators())
                        ->required(),
                    Forms\Components\TextInput::make('value')
                        ->label('Value')
                        ->maxLength(255)
                        ->required(fn (Forms\Get $get): bool => ! in_array($get('operator'), ['is_empty', 'is_not_empty'], true))
                        ->visible(fn (Forms\Get $get): bool => ! in_array($get('operator'), ['is_empty', 'is_not_empty'], true)),
                ])
                ->columns(3)
                ->defaultItems(0)
                ->addActionLabel('Add condition')
                ->visible(fn (Forms\Get $get): bool => $get('type') !== 'static'),
            Forms\Components\Select::make('staticContacts')
                ->label('Contacts in this static segment')
                ->relationship('staticContacts', 'email')
                ->multiple()
                ->searchable()
                ->visible(fn (Forms\Get $get): bool => $get('type') === 'static')
                ->required(fn (Forms\Get $get): bool => $get('type') === 'static'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\TextColumn::make('rules_summary')
                    ->label('Rules')
                    ->getStateUsing(fn (MarketingSegment $record): string => self::rulesSummary($record))
                    ->limit(80),
                Tables\Columns\TextColumn::make('subscribed_contacts')
                    ->label('Matching contacts')
                    ->getStateUsing(fn (MarketingSegment $record): int => $record->contactsQuery()->count())
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\EditAction::make()
                    ->visible(fn (MarketingSegment $record): bool => ! $record->trashed()),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (MarketingSegment $record): bool => ! $record->trashed()),
                Tables\Actions\RestoreAction::make()
                    ->visible(fn (MarketingSegment $record): bool => $record->trashed()),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make(),
                    Tables\Actions\RestoreBulkAction::make(),
                ]),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketingSegments::route('/'),
            'create' => Pages\CreateMarketingSegment::route('/create'),
            'edit' => Pages\EditMarketingSegment::route('/{record}/edit'),
        ];
    }

    private static function rulesSummary(MarketingSegment $record): string
    {
        if ($record->type === 'static') {
            return 'Selected contacts';
        }

        $conditions = $record->rules['conditions'] ?? [];
        if (! is_array($conditions) || $conditions === []) {
            return 'All subscribed contacts';
        }

        $fields = app(MarketingContactFields::class)->options();
        $operators = app(MarketingContactFields::class)->operators();
        $joiner = ($record->rules['match'] ?? 'all') === 'any' ? ' OR ' : ' AND ';

        return collect($conditions)
            ->map(function ($condition) use ($fields, $operators): ?string {
                if (! is_array($condition)) {
                    return null;
                }

                $field = $fields[$condition['field'] ?? ''] ?? null;
                $operator = $operators[$condition['operator'] ?? ''] ?? null;
                if (! $field || ! $operator) {
                    return null;
                }

                return "{$field} {$operator} ".($condition['value'] ?? '');
            })
            ->filter()
            ->implode($joiner);
    }
}
