<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <div class="flex flex-col gap-5 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h2 class="text-xl font-semibold tracking-tight text-gray-950 dark:text-white">Email campaigns, made straightforward</h2>
                    <p class="mt-1 max-w-2xl text-sm text-gray-600 dark:text-gray-400">Build an audience, choose an email, and send it when you’re ready. Your campaign results stay here for easy follow-up.</p>
                </div>
                <x-filament::button
                    tag="a"
                    :href="\App\Filament\Marketing\Pages\SendCampaign::getUrl()"
                    icon="heroicon-o-paper-airplane"
                    size="lg"
                >
                    Create campaign
                </x-filament::button>
            </div>
        </x-filament::section>

        <div class="grid gap-4 md:grid-cols-3">
            <x-filament::section>
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-user-group" class="mt-0.5 h-5 w-5 text-primary-600" />
                    <div>
                        <h3 class="font-semibold text-gray-950 dark:text-white">1. Find the right people</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Import contacts, review consent, and group people into saved segments.</p>
                        <div class="mt-3 flex flex-wrap gap-3 text-sm font-medium">
                            <a class="text-primary-600 hover:underline" href="{{ \App\Filament\Marketing\Resources\MarketingContactResource::getUrl() }}">View contacts</a>
                            <a class="text-primary-600 hover:underline" href="{{ \App\Filament\Marketing\Resources\MarketingSegmentResource::getUrl() }}">Manage segments</a>
                            <a class="text-primary-600 hover:underline" href="{{ \App\Filament\Marketing\Pages\ImportContacts::getUrl() }}">Import contacts</a>
                        </div>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section>
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-document-text" class="mt-0.5 h-5 w-5 text-primary-600" />
                    <div>
                        <h3 class="font-semibold text-gray-950 dark:text-white">2. Prepare your email</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Create or update a reusable template, then preview it before sending.</p>
                        <a class="mt-3 inline-block text-sm font-medium text-primary-600 hover:underline" href="{{ \App\Filament\Marketing\Resources\MarketingTemplateResource::getUrl() }}">Browse templates</a>
                    </div>
                </div>
            </x-filament::section>

            <x-filament::section>
                <div class="flex items-start gap-3">
                    <x-filament::icon icon="heroicon-o-chart-bar" class="mt-0.5 h-5 w-5 text-primary-600" />
                    <div>
                        <h3 class="font-semibold text-gray-950 dark:text-white">3. Send and follow up</h3>
                        <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">Send a test, choose send now or schedule, and open a campaign to review delivery.</p>
                        <a class="mt-3 inline-block text-sm font-medium text-primary-600 hover:underline" href="{{ \App\Filament\Marketing\Resources\MarketingCampaignResource::getUrl() }}">View campaign history</a>
                    </div>
                </div>
            </x-filament::section>
        </div>
    </div>
</x-filament-panels::page>
