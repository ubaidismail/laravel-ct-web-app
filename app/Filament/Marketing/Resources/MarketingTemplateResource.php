<?php

namespace App\Filament\Marketing\Resources;

use App\Filament\Marketing\Resources\MarketingTemplateResource\Pages;
use App\Models\MarketingTemplate;
use App\Services\MarketingAccess;
use App\Services\MarketingAiWriter;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class MarketingTemplateResource extends Resource
{
    protected static ?string $model = MarketingTemplate::class;

    protected static ?string $slug = 'marketing-templates';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Templates';

    protected static ?string $navigationIcon = 'heroicon-o-document-text';

    protected static ?int $navigationSort = 40;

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
            Forms\Components\TextInput::make('subject')->required()->maxLength(255),
            Forms\Components\TextInput::make('preview_text')
                ->label('Inbox preview text')
                ->maxLength(255),
            Forms\Components\Actions::make([
                Forms\Components\Actions\Action::make('writeWithAi')
                    ->label('Write with AI')
                    ->icon('heroicon-o-sparkles')
                    ->modalHeading('Write email with AI')
                    ->modalSubmitActionLabel('Generate email')
                    ->form([
                        Forms\Components\Textarea::make('prompt')
                            ->label('Describe the email you want')
                            ->placeholder('Include the audience, goal, key points, and preferred tone.')
                            ->rows(6)
                            ->minLength(5)
                            ->maxLength(2000)
                            ->required()
                            ->helperText('Do not include sensitive customer information. Review the draft before saving.'),
                    ])
                    ->action(function (array $data, Forms\Set $set): void {
                        try {
                            $draft = app(MarketingAiWriter::class)->generateEmail($data['prompt']);
                            $set('subject', $draft['subject']);
                            $set('html_body', $draft['html']);

                            Notification::make()
                                ->title('AI email draft created')
                                ->body('Review and edit the subject and email content before saving.')
                                ->success()
                                ->send();
                        } catch (\Throwable $exception) {
                            report($exception);

                            Notification::make()
                                ->title('AI email writing failed')
                                ->body('Check the AI provider configuration and try again.')
                                ->danger()
                                ->send();
                        }
                    }),
                Forms\Components\Actions\Action::make('previewEmail')
                    ->label('Preview email')
                    ->icon('heroicon-o-eye')
                    ->modalHeading('Email preview')
                    ->modalWidth('7xl')
                    ->modalContent(fn (Forms\Get $get) => view(
                        'filament.marketing.templates.preview',
                        ['template' => self::previewTemplate($get)],
                    ))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
            ]),
            Forms\Components\Select::make('layout')
                ->options([
                    'single_column' => 'Single column',
                    'two_column' => 'Two columns',
                    'full_width' => 'Full width',
                ])
                ->default('single_column')
                ->required()
                ->live(),
            Forms\Components\Select::make('content_width')
                ->label('Email content width')
                ->options([600 => '600 px', 720 => '720 px', 900 => '900 px'])
                ->default(600)
                ->required()
                ->visible(fn (Forms\Get $get): bool => $get('layout') !== 'full_width'),
            Forms\Components\RichEditor::make('html_body')
                ->label('Email content')
                ->required()
                ->maxLength(500000)
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('email-marketing')
                ->fileAttachmentsVisibility('public')
                ->helperText('Use {{first_name}}, {{last_name}}, {{company}}, {{email}}, or {{custom.property_key}}. Imports fill {{first_name}} from the contact name when it is not provided separately. Empty values are safely blank.'),
            Forms\Components\RichEditor::make('secondary_html_body')
                ->label('Right column content')
                ->fileAttachmentsDisk('public')
                ->fileAttachmentsDirectory('email-marketing')
                ->fileAttachmentsVisibility('public')
                ->visible(fn (Forms\Get $get): bool => $get('layout') === 'two_column')
                ->helperText('The two columns stack on narrow mobile screens.'),
            Forms\Components\Section::make('Call-to-action button')
                ->description('Optional button appended to the email. Leave both fields empty to omit it.')
                ->schema([
                    Forms\Components\TextInput::make('cta_label')->label('Button text')->maxLength(80),
                    Forms\Components\TextInput::make('cta_url')->label('Button destination')->url()->maxLength(2048),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('subject')->searchable(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\TrashedFilter::make(),
            ])
            ->actions([
                Tables\Actions\Action::make('preview')
                    ->label('Preview')
                    ->icon('heroicon-o-eye')
                    ->modalHeading(fn (MarketingTemplate $record): string => 'Preview: '.$record->name)
                    ->modalWidth('7xl')
                    ->modalContent(fn (MarketingTemplate $record) => view(
                        'filament.marketing.templates.preview',
                        ['template' => $record],
                    )),
                Tables\Actions\EditAction::make()
                    ->visible(fn (MarketingTemplate $record): bool => ! $record->trashed()),
                Tables\Actions\DeleteAction::make()
                    ->visible(fn (MarketingTemplate $record): bool => ! $record->trashed()),
                Tables\Actions\RestoreAction::make()
                    ->visible(fn (MarketingTemplate $record): bool => $record->trashed()),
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
            'index' => Pages\ListMarketingTemplates::route('/'),
            'create' => Pages\CreateMarketingTemplate::route('/create'),
            'edit' => Pages\EditMarketingTemplate::route('/{record}/edit'),
        ];
    }

    private static function previewTemplate(Forms\Get $get): MarketingTemplate
    {
        $template = new MarketingTemplate;
        $template->forceFill([
            'name' => $get('name') ?: 'Email preview',
            'subject' => $get('subject') ?: '',
            'preview_text' => $get('preview_text'),
            'html_body' => $get('html_body') ?: '',
            'cta_label' => $get('cta_label'),
            'cta_url' => $get('cta_url'),
            'layout' => $get('layout') ?: 'single_column',
            'secondary_html_body' => $get('secondary_html_body'),
            'content_width' => (int) ($get('content_width') ?: 600),
        ]);

        return $template;
    }
}
