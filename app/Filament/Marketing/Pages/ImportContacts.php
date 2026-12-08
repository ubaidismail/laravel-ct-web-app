<?php

namespace App\Filament\Marketing\Pages;

use App\Models\MarketingContactPropertyDefinition;
use App\Models\MarketingImportBatch;
use App\Models\MarketingImportError;
use App\Services\MarketingAccess;
use App\Services\MarketingContactImporter;
use App\Services\MarketingContactSpreadsheetReader;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class ImportContacts extends Page
{
    protected static ?string $slug = 'import-contacts';

    protected static ?string $navigationGroup = 'Email Marketing';

    protected static ?string $navigationLabel = 'Import contacts';

    protected static ?string $navigationIcon = 'heroicon-o-arrow-up-tray';

    protected static ?int $navigationSort = 20;

    protected static string $view = 'filament.marketing.pages.import-contacts';

    public ?array $data = [];

    public array $headers = [];

    public ?int $selectedImportBatchId = null;

    public static function canAccess(): bool
    {
        return MarketingAccess::allows(auth()->user());
    }

    public function mount(): void
    {
        $this->form->fill();
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Forms\Components\FileUpload::make('contacts_file')
                    ->label('CSV or Excel file')
                    ->disk('local')
                    ->directory('marketing-imports')
                    ->acceptedFileTypes([
                        'text/csv',
                        'application/csv',
                        'text/plain',
                        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                        'application/vnd.ms-excel',
                    ])
                    ->maxSize(10240)
                    ->live()
                    ->required()
                    ->afterStateUpdated(function (?string $state, Forms\Set $set): void {
                        $this->headers = [];
                        if (! filled($state)) {
                            return;
                        }

                        $this->headers = app(MarketingContactSpreadsheetReader::class)
                            ->headers(Storage::disk('local')->path($state));

                        $normalized = [];
                        foreach ($this->headers as $header) {
                            $normalized[strtolower(trim($header))] = $header;
                        }
                        foreach ([
                            'email',
                            'name',
                            'first_name',
                            'last_name',
                            'company',
                            'job_title',
                            'industry',
                            'location',
                            'tags',
                        ] as $field) {
                            if (isset($normalized[$field])) {
                                $set("field_mapping.{$field}", $normalized[$field]);
                            }
                        }
                    }),
                Forms\Components\Section::make('Map your columns')
                    ->description('Select which spreadsheet column supplies each contact property. Email is required.')
                    ->schema(fn (): array => $this->mappingFields())
                    ->columns(2),
                Forms\Components\Toggle::make('update_existing')
                    ->label('Update existing contacts with non-empty imported values')
                    ->default(true),
                Forms\Components\Checkbox::make('consent_confirmed')
                    ->label('I confirm these contacts have permission to receive marketing emails.')
                    ->accepted()
                    ->required(),
            ])
            ->statePath('data');
    }

    public function import(): void
    {
        $state = $this->form->getState();
        $path = $state['contacts_file'] ?? null;

        if (! is_string($path)) {
            throw ValidationException::withMessages(['contacts_file' => 'Select a CSV file to import.']);
        }

        try {
            $result = app(MarketingContactImporter::class)->import(
                Storage::disk('local')->path($path),
                $state['field_mapping'] ?? [],
                [
                    'update_existing' => (bool) ($state['update_existing'] ?? false),
                    'consent_confirmed' => (bool) ($state['consent_confirmed'] ?? false),
                    'created_by' => auth()->id(),
                ],
            );
        } finally {
            Storage::disk('local')->delete($path);
        }

        $this->form->fill();
        $this->headers = [];

        Notification::make()
            ->title('Contact import completed')
            ->body("{$result['created']} added, {$result['updated']} updated, {$result['skipped']} skipped, {$result['invalid']} invalid.")
            ->status($result['invalid'] > 0 ? 'warning' : 'success')
            ->send();
    }

    /**
     * @return array<int, Forms\Components\Component>
     */
    private function mappingFields(): array
    {
        $columns = array_filter($this->headers, fn (string $header): bool => $header !== '');
        $options = array_combine($columns, $columns) ?: [];
        $fields = [
            Forms\Components\Select::make('field_mapping.email')
                ->label('Email address')
                ->options($options)
                ->required()
                ->searchable(),
        ];

        foreach ([
            'name' => 'Full name',
            'first_name' => 'First name',
            'last_name' => 'Last name',
            'company' => 'Company',
            'job_title' => 'Job title',
            'industry' => 'Industry',
            'location' => 'Location',
            'tags' => 'Tags',
        ] as $field => $label) {
            $fields[] = Forms\Components\Select::make("field_mapping.{$field}")
                ->label($label)
                ->options($options)
                ->searchable()
                ->placeholder('Do not import');
        }

        foreach (MarketingContactPropertyDefinition::query()->orderBy('label')->get() as $property) {
            $fields[] = Forms\Components\Select::make("field_mapping.custom_properties.{$property->key}")
                ->label($property->label)
                ->options($options)
                ->searchable()
                ->placeholder('Do not import');
        }

        return $fields;
    }

    public function recentImports(): \Illuminate\Database\Eloquent\Collection
    {
        return MarketingImportBatch::query()->latest()->limit(10)->get();
    }

    public function reviewImportErrors(int $batchId): void
    {
        abort_unless(MarketingImportBatch::query()->whereKey($batchId)->exists(), 404);
        $this->selectedImportBatchId = $batchId;
    }

    public function selectedImportErrors(): \Illuminate\Database\Eloquent\Collection
    {
        if (! $this->selectedImportBatchId) {
            return new \Illuminate\Database\Eloquent\Collection;
        }

        return MarketingImportError::query()
            ->where('batch_id', $this->selectedImportBatchId)
            ->orderBy('row_number')
            ->limit(100)
            ->get();
    }
}
