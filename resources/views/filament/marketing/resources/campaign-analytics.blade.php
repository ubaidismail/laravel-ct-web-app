<x-filament-panels::page>
    <div class="space-y-6">
        <x-filament::section>
            <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h2 class="text-lg font-semibold text-gray-950 dark:text-white">{{ $campaign->name }}</h2>
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-400">
                        {{ $campaign->subject ?: 'No subject' }}
                        @if($campaign->segment?->name) · Audience: {{ $campaign->segment->name }} @endif
                    </p>
                    @if($campaign->scheduled_at?->isFuture())
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">Scheduled for {{ $campaign->scheduled_at->format('M j, Y g:i A') }}.</p>
                    @elseif(in_array($campaign->status, ['preparing', 'sending'], true))
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">The recipient list and email delivery are running in the background. Refresh this page to see the latest activity.</p>
                    @elseif($campaign->status === 'scheduled')
                        <p class="mt-2 text-sm text-gray-600 dark:text-gray-400">The audience is ready. Delivery will begin at the scheduled time.</p>
                    @endif
                </div>
                <span @class([
                    'inline-flex w-fit items-center rounded-full px-3 py-1 text-xs font-semibold capitalize',
                    'bg-green-100 text-green-800' => $campaign->status === 'completed',
                    'bg-blue-100 text-blue-800' => in_array($campaign->status, ['preparing', 'sending'], true),
                    'bg-amber-100 text-amber-800' => in_array($campaign->status, ['scheduled', 'paused', 'partial'], true),
                    'bg-red-100 text-red-800' => in_array($campaign->status, ['failed', 'cancelled'], true),
                    'bg-gray-100 text-gray-700' => ! in_array($campaign->status, ['completed', 'preparing', 'sending', 'scheduled', 'paused', 'partial', 'failed', 'cancelled'], true),
                ])>{{ $campaign->status }}</span>
            </div>
        </x-filament::section>

        <x-filament::section>
            <dl class="grid grid-cols-2 gap-4 md:grid-cols-4">
                @foreach ([
                    'Recipients' => $metrics['recipients'],
                    'Accepted by provider' => $metrics['accepted'],
                    'Delivered' => $metrics['delivered'],
                    'Bounced' => $metrics['bounced'],
                    'Failed' => $metrics['failed'],
                    'Unique opens' => $metrics['opened'],
                    'Unique clicks' => $metrics['clicked'],
                    'Unsubscribes' => $metrics['unsubscribed'],
                ] as $label => $value)
                    <div class="rounded-lg bg-gray-50 p-4 dark:bg-gray-800">
                        <dt class="text-sm text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                        <dd class="mt-1 text-2xl font-semibold">{{ number_format($value) }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                Opens and clicks count distinct recipients. Opens may be inflated or hidden by email-client privacy protections.
                “Accepted” means SMTP accepted the message; delivery and bounce figures require provider event callbacks.
            </p>
        </x-filament::section>

        <x-filament::section heading="Recipient status">
            @if ($recipientStatuses->total() === 0 && $legacyDeliveries->isNotEmpty())
                <p class="mb-3 text-sm text-gray-500">This campaign was sent by the earlier sender. The historical delivery attempts are shown below.</p>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left">
                                <th class="py-2">Email</th>
                                <th class="py-2">Status</th>
                                <th class="py-2">Attempted</th>
                                <th class="py-2">Last error</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($legacyDeliveries as $delivery)
                                <tr class="border-t border-gray-200 dark:border-gray-700">
                                    <td class="py-2">{{ $delivery->contact?->email ?? 'Contact removed' }}</td>
                                    <td class="py-2">{{ ucfirst($delivery->status) }}</td>
                                    <td class="py-2">{{ $delivery->attempted_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                    <td class="max-w-sm truncate py-2">{{ $delivery->error ?: '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="py-2">Email</th>
                            <th class="py-2">Status</th>
                            <th class="py-2">Attempts</th>
                            <th class="py-2">Sent</th>
                            <th class="py-2">Last error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($recipientStatuses as $recipient)
                            <tr class="border-t border-gray-200 dark:border-gray-700">
                                <td class="py-2">{{ $recipient->email }}</td>
                                <td class="py-2">{{ ucfirst($recipient->status) }}</td>
                                <td class="py-2">{{ $recipient->attempt_count }}</td>
                                <td class="py-2">{{ $recipient->sent_at?->format('Y-m-d H:i') ?? '—' }}</td>
                                <td class="max-w-sm truncate py-2" title="{{ $recipient->last_error }}">{{ $recipient->last_error ?: '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-3 text-gray-500">The campaign has not created its recipient snapshot yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-4">{{ $recipientStatuses->links() }}</div>
            @endif
        </x-filament::section>

        <x-filament::section heading="Recent engagement events">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-left">
                            <th class="py-2">Time</th>
                            <th class="py-2">Event</th>
                            <th class="py-2">Recipient</th>
                            <th class="py-2">Link</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($events as $event)
                            <tr class="border-t border-gray-200 dark:border-gray-700">
                                <td class="py-2">{{ $event->occurred_at?->format('Y-m-d H:i:s') }}</td>
                                <td class="py-2">{{ ucfirst($event->type) }}</td>
                                <td class="py-2">{{ $event->recipient?->email ?? '—' }}</td>
                                <td class="max-w-sm truncate py-2">{{ $event->url ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="py-3 text-gray-500">No engagement events recorded yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
