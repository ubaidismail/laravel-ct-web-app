<x-filament-panels::page>
    <form wire:submit="save">
        {{ $this->form }}
        <x-filament::button type="submit">Save SMTP channel</x-filament::button>
        @if ($hasSavedChannel)
            <x-filament::button type="button" color="gray" wire:click="sendTest">Send test email to my account</x-filament::button>
        @endif
    </form>
</x-filament-panels::page>
