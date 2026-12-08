<x-filament-panels::page>
    <form wire:submit="send">
        {{ $this->form }}
        <x-filament::button
            type="submit"
            icon="heroicon-o-paper-airplane"
            wire:confirm="Start this campaign using the displayed recipient estimate?"
        >
            @if(filled($this->data['scheduled_at'] ?? null))
                Schedule campaign
            @else
                Start campaign now
            @endif
        </x-filament::button>
        <x-filament::button
            type="button"
            color="gray"
            icon="heroicon-o-envelope"
            wire:click="sendTest"
        >
            Send test email
        </x-filament::button>
    </form>
</x-filament-panels::page>
