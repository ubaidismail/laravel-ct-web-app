<?php

namespace App\Filament\Marketing\Resources;

use App\Filament\Marketing\Resources\MarketingContactPropertyResource\Pages;
use App\Models\MarketingContactPropertyDefinition;
use App\Services\MarketingAccess;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class MarketingContactPropertyResource extends Resource
{
    protected static ?string $model = MarketingContactPropertyDefinition::class;

    protected static ?string $slug = 'marketing-contacts/custom-properties';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Custom properties';

    protected static ?string $navigationIcon = 'heroicon-o-adjustments-horizontal';

    protected static ?int $navigationSort = 25;

    public static function canViewAny(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('label')
                ->required()
                ->maxLength(100)
                ->live(onBlur: true)
                ->afterStateUpdated(fn (?string $state, Forms\Set $set) => $set('key', Str::snake(Str::limit((string) $state, 80, '')))),
            Forms\Components\TextInput::make('key')
                ->required()
                ->alphaDash()
                ->maxLength(80)
                ->unique(ignoreRecord: true),
            Forms\Components\Select::make('type')
                ->options(['text' => 'Text', 'number' => 'Number', 'date' => 'Date', 'select' => 'Single select'])
                ->required()
                ->default('text'),
            Forms\Components\TagsInput::make('options')
                ->visible(fn (Forms\Get $get): bool => $get('type') === 'select')
                ->helperText('Values available when filtering contacts.'),
            Forms\Components\Toggle::make('is_filterable')
                ->label('Available in segment filters')
                ->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('label')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('key')->copyable(),
                Tables\Columns\TextColumn::make('type')->badge(),
                Tables\Columns\IconColumn::make('is_filterable')->boolean(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->actions([Tables\Actions\EditAction::make()])
            ->defaultSort('label');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListMarketingContactProperties::route('/'),
            'create' => Pages\CreateMarketingContactProperty::route('/create'),
            'edit' => Pages\EditMarketingContactProperty::route('/{record}/edit'),
        ];
    }
}
