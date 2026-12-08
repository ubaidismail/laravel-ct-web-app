<?php

namespace App\Services;

use App\Models\MarketingContact;
use App\Models\MarketingContactPropertyDefinition;
use App\Models\MarketingImportBatch;
use App\Models\MarketingImportError;
use App\Models\MarketingSuppression;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MarketingContactImporter
{
    private const STANDARD_FIELDS = [
        'name',
        'first_name',
        'last_name',
        'company',
        'job_title',
        'industry',
        'location',
        'tags',
    ];

    public function __construct(
        private readonly MarketingContactSpreadsheetReader $reader,
    ) {}

    /**
     * @param  array<string, string|null>|null  $fieldMapping
     * @param  array{update_existing?:bool,consent_confirmed?:bool,created_by?:int|null}  $options
     * @return array{batch:MarketingImportBatch,created:int,updated:int,skipped:int,invalid:int,total:int}
     */
    public function import(string $path, ?array $fieldMapping = null, array $options = []): array
    {
        $headers = $this->reader->headers($path);
        $fieldMapping ??= $this->defaultMapping($headers);

        $emailHeader = $fieldMapping['email'] ?? null;
        if (! is_string($emailHeader) || ! in_array($emailHeader, $headers, true)) {
            throw ValidationException::withMessages(['contacts_file' => 'Map a spreadsheet column to Email before importing.']);
        }

        $consentConfirmed = (bool) ($options['consent_confirmed'] ?? false);
        if (! $consentConfirmed) {
            throw ValidationException::withMessages([
                'consent_confirmed' => 'Confirm that the imported contacts have permission to receive marketing emails.',
            ]);
        }

        $batch = MarketingImportBatch::query()->create([
            'created_by' => $options['created_by'] ?? null,
            'file_name' => basename($path),
            'status' => 'processing',
            'field_mapping' => $fieldMapping,
            'update_existing' => (bool) ($options['update_existing'] ?? true),
            'consent_confirmed' => true,
        ]);
        $created = $updated = $skipped = $invalid = $total = 0;
        $seenEmails = [];

        try {
            foreach ($this->reader->rows($path) as $record) {
                $total++;
                $row = $record['values'];
                $mapped = $this->mapRow($row, $fieldMapping);
                $email = Str::lower(trim((string) ($mapped['email'] ?? '')));
                $errors = [];

                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $errors[] = 'A valid email address is required.';
                } elseif (isset($seenEmails[$email])) {
                    $errors[] = 'This email address appears more than once in the imported file.';
                }
                foreach ($mapped['custom_properties'] ?? [] as $key => $value) {
                    if ($value === null || trim((string) $value) === '') {
                        continue;
                    }
                    $definition = MarketingContactPropertyDefinition::query()->where('key', $key)->first();
                    if (! $definition || ! $this->isValidCustomValue($definition, (string) $value)) {
                        $errors[] = 'Invalid value for custom property '.($definition?->label ?? $key).'.';
                    }
                }

                if ($errors !== []) {
                    $this->recordError($batch, $record['row_number'], $email ?: null, $errors, $mapped);
                    $invalid++;

                    continue;
                }

                $seenEmails[$email] = true;

                if (MarketingSuppression::query()->where('email', $email)->exists()) {
                    $this->recordError($batch, $record['row_number'], $email, ['This address is on the suppression list.'], $mapped);
                    $skipped++;

                    continue;
                }

                $contact = MarketingContact::query()->whereRaw('LOWER(email) = ?', [$email])->first();
                if ($contact && ! $batch->update_existing) {
                    $skipped++;

                    continue;
                }

                $isNew = $contact === null;
                $contact ??= new MarketingContact;
                $contact->email = $email;
                $contact->unsubscribe_token ??= Str::random(64);

                foreach (self::STANDARD_FIELDS as $field) {
                    $value = $mapped[$field] ?? null;
                    if ($value === null || trim((string) $value) === '') {
                        continue;
                    }
                    $contact->{$field} = $field === 'tags'
                        ? $this->parseTags((string) $value)
                        : trim((string) $value);
                }

                if (filled($mapped['name'] ?? null) && blank($mapped['first_name'] ?? null)) {
                    $contact->first_name = preg_split('/\s+/', trim((string) $mapped['name']), 2)[0] ?? null;
                }

                foreach ($mapped['custom_properties'] ?? [] as $key => $value) {
                    if ($value !== null && trim((string) $value) !== '') {
                        $properties = $contact->custom_properties ?? [];
                        $definition = MarketingContactPropertyDefinition::query()->where('key', $key)->first();
                        $properties[$key] = match ($definition?->type) {
                            'number' => 0 + $value,
                            'date' => trim((string) $value),
                            default => trim((string) $value),
                        };
                        $contact->custom_properties = $properties;
                    }
                }

                if (blank($contact->name)) {
                    $contact->name = trim(implode(' ', array_filter([$contact->first_name, $contact->last_name]))) ?: null;
                }

                if ($isNew) {
                    $contact->subscription_status = 'subscribed';
                    $contact->consented_at = Carbon::now();
                    $contact->consent_source = 'Import batch '.$batch->id;
                }

                $contact->save();
                $isNew ? $created++ : $updated++;
            }

            $batch->update([
                'status' => 'completed',
                'total_rows' => $total,
                'created_count' => $created,
                'updated_count' => $updated,
                'skipped_count' => $skipped,
                'invalid_count' => $invalid,
                'completed_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            $batch->update(['status' => 'failed', 'total_rows' => $total]);
            report($exception);
            throw $exception;
        }

        return compact('batch', 'created', 'updated', 'skipped', 'invalid', 'total');
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, string|null>  $fieldMapping
     * @return array<string, mixed>
     */
    private function mapRow(array $row, array $fieldMapping): array
    {
        $mapped = [];
        foreach ($fieldMapping as $field => $header) {
            if ($field === 'custom_properties' && is_array($header)) {
                foreach ($header as $key => $customHeader) {
                    if (is_string($customHeader) && array_key_exists($customHeader, $row)) {
                        $mapped['custom_properties'][$key] = $row[$customHeader];
                    }
                }

                continue;
            }
            if (! is_string($header) || ! array_key_exists($header, $row)) {
                continue;
            }
            if (str_starts_with($field, 'custom_properties.')) {
                $mapped['custom_properties'][substr($field, strlen('custom_properties.'))] = $row[$header];
            } else {
                $mapped[$field] = $row[$header];
            }
        }

        return $mapped;
    }

    /**
     * @param  list<string>  $headers
     * @return array<string, string>
     */
    private function defaultMapping(array $headers): array
    {
        $mapping = [];
        foreach (array_merge(['email'], self::STANDARD_FIELDS) as $field) {
            foreach ($headers as $header) {
                if (Str::lower(trim($header)) === $field) {
                    $mapping[$field] = $header;
                    break;
                }
            }
        }
        foreach (MarketingContactPropertyDefinition::query()->get(['key']) as $property) {
            foreach ($headers as $header) {
                if (Str::lower(trim($header)) === $property->key) {
                    $mapping['custom_properties'][$property->key] = $header;
                    break;
                }
            }
        }

        return $mapping;
    }

    /**
     * @param  array<string, mixed>  $mapped
     */
    private function recordError(MarketingImportBatch $batch, int $rowNumber, ?string $email, array $errors, array $mapped): void
    {
        MarketingImportError::query()->create([
            'batch_id' => $batch->id,
            'row_number' => $rowNumber,
            'email' => $email,
            'errors' => $errors,
            'row_data' => $mapped,
        ]);
    }

    private function isValidCustomValue(MarketingContactPropertyDefinition $definition, string $value): bool
    {
        return match ($definition->type) {
            'number' => is_numeric($value),
            'date' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1
                && checkdate((int) substr($value, 5, 2), (int) substr($value, 8, 2), (int) substr($value, 0, 4)),
            'select' => in_array($value, $definition->options ?? [], true),
            default => true,
        };
    }

    /**
     * @return list<string>
     */
    private function parseTags(string $tags): array
    {
        return array_values(array_unique(array_filter(array_map(
            fn (string $tag): string => Str::lower(trim($tag)),
            preg_split('/[,;|]/', $tags) ?: [],
        ), fn (string $tag): bool => $tag !== '')));
    }
}
