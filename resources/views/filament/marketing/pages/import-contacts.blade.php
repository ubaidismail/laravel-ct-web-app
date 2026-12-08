<x-filament-panels::page>
    <form wire:submit="import">
        {{ $this->form }}
        <x-filament::section>
            <p class="text-sm text-gray-600 dark:text-gray-300">
                CSV and Excel (.xlsx) files are supported. Map at least one column to Email.
                Invalid rows are recorded in the import history. Suppressed and opted-out addresses are never re-subscribed by an import.
            </p>
        </x-filament::section>
        <x-filament::button type="submit">Import contacts</x-filament::button>
    </form>

    <x-filament::section heading="Recent imports" class="mt-6">
        <div class="overflow-x-auto">
            <table class="w-full text-sm">
                <thead>
                    <tr class="text-left">
                        <th class="py-2">File</th>
                        <th class="py-2">Status</th>
                        <th class="py-2">Added</th>
                        <th class="py-2">Updated</th>
                        <th class="py-2">Skipped</th>
                        <th class="py-2">Invalid</th>
                        <th class="py-2">Imported</th>
                        <th class="py-2"></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($this->recentImports() as $batch)
                        <tr class="border-t border-gray-200 dark:border-gray-700">
                            <td class="py-2">{{ $batch->file_name }}</td>
                            <td class="py-2">{{ ucfirst($batch->status) }}</td>
                            <td class="py-2">{{ $batch->created_count }}</td>
                            <td class="py-2">{{ $batch->updated_count }}</td>
                            <td class="py-2">{{ $batch->skipped_count }}</td>
                            <td class="py-2">{{ $batch->invalid_count }}</td>
                            <td class="py-2">{{ $batch->created_at->format('Y-m-d H:i') }}</td>
                            <td class="py-2">
                                @if ($batch->invalid_count > 0)
                                    <x-filament::button
                                        size="xs"
                                        color="gray"
                                        wire:click="reviewImportErrors({{ $batch->id }})"
                                    >
                                        Review errors
                                    </x-filament::button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-3 text-gray-500">No imports yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>

    @if ($selectedImportBatchId)
        <x-filament::section heading="Import errors">
            <p class="mb-3 text-sm text-gray-500">Showing up to 100 invalid or suppressed rows.</p>
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="py-2">Row</th>
                            <th class="py-2">Email</th>
                            <th class="py-2">Reason</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->selectedImportErrors() as $error)
                            <tr class="border-t border-gray-200 dark:border-gray-700">
                                <td class="py-2">{{ $error->row_number }}</td>
                                <td class="py-2">{{ $error->email ?: '—' }}</td>
                                <td class="py-2">{{ implode('; ', $error->errors ?? []) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-3 text-gray-500">No errors were recorded.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
