<?php

namespace App\Services;

use App\Jobs\PrepareMarketingCampaign;
use App\Jobs\SendMarketingCampaignBatch;
use App\Mail\MarketingCampaignMail;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignEvent;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingChannel;
use App\Models\MarketingContact;
use App\Models\MarketingDelivery;
use App\Models\MarketingSuppression;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;

class MarketingCampaignSender
{
    public const DAILY_LIMIT = 100;

    private const RECIPIENTS_PER_JOB = 4;

    public function __construct(
        private readonly MarketingSmtpTransport $transport,
        private readonly MarketingDailyQuota $quota,
        private readonly MarketingPersonalization $personalization,
        private readonly MarketingLinkTracker $linkTracker,
        private readonly MarketingHtmlSanitizer $sanitizer,
        private readonly MarketingEmailLayoutRenderer $layoutRenderer,
    ) {}

    public function queue(MarketingCampaign $campaign): void
    {
        if (! in_array($campaign->status, ['draft', 'paused', 'partial', 'failed'], true)) {
            throw ValidationException::withMessages([
                'campaign' => 'Only a draft, paused, partially sent, or failed campaign can be queued.',
            ]);
        }

        $channel = MarketingChannel::query()->where('is_active', true)->first();
        if (! $channel) {
            throw ValidationException::withMessages(['channel' => 'Configure an active SMTP channel before sending.']);
        }
        $this->transport->configure($channel);

        DB::transaction(function () use ($campaign, $channel): void {
            $campaign = MarketingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($campaign->status, ['draft', 'paused', 'partial', 'failed'], true)) {
                throw ValidationException::withMessages(['campaign' => 'This campaign is already being prepared or sent.']);
            }

            if ($campaign->recipients()->exists()) {
                $this->repairMissingRecipientUnsubscribeTokens($campaign);
                $campaign->recipients()
                    ->where('status', 'failed')
                    ->whereNotNull('unsubscribe_token')
                    ->where('unsubscribe_token', '!=', '')
                    ->update([
                    'status' => 'queued',
                    'last_error' => null,
                    'updated_at' => now(),
                ]);
            } else {
                $campaign->loadMissing('template');
                $campaign->html_snapshot ??= $this->sanitizer->sanitize($campaign->template->html_body);
            }

            $campaign->subject ??= $campaign->template->subject;
            $campaign->preview_text ??= $campaign->template->preview_text;
            $campaign->from_name ??= $channel->from_name;
            $campaign->from_address ??= $channel->from_address;
            $campaign->reply_to ??= $channel->reply_to;
            $campaign->signature_html_snapshot ??= $this->sanitizer->sanitize($channel->email_signature ?? '');
            $campaign->cta_label ??= $campaign->template->cta_label;
            $campaign->cta_url ??= $campaign->template->cta_url;
            $campaign->layout ??= $campaign->template->layout;
            $campaign->secondary_html_snapshot ??= $this->sanitizer->sanitize($campaign->template->secondary_html_body ?? '');
            $campaign->content_width ??= $campaign->template->content_width;
            $campaign->status = 'preparing';
            $campaign->completed_at = null;
            $campaign->save();
        });

        PrepareMarketingCampaign::dispatch($campaign->id)
            ->onConnection('marketing_database')
            ->onQueue('email-marketing')
            ->afterCommit();
    }

    public function prepare(int $campaignId): void
    {
        $campaign = MarketingCampaign::query()->with(['segment', 'template'])->findOrFail($campaignId);
        if (! in_array($campaign->status, ['preparing', 'scheduled', 'sending'], true)) {
            return;
        }

        if (! $campaign->recipients()->exists()) {
            if ($campaign->segment_id) {
                $campaign->segment->contactsQuery()
                ->select([
                    'marketing_contacts.id',
                    'marketing_contacts.email',
                    'marketing_contacts.name',
                    'marketing_contacts.first_name',
                    'marketing_contacts.last_name',
                    'marketing_contacts.company',
                    'marketing_contacts.job_title',
                    'marketing_contacts.industry',
                    'marketing_contacts.location',
                    'marketing_contacts.tags',
                    'marketing_contacts.custom_properties',
                    'marketing_contacts.unsubscribe_token',
                ])
                ->orderBy('marketing_contacts.id')
                ->chunkById(500, function (Collection $contacts) use ($campaign): void {
                    $contacts->each(fn (MarketingContact $contact): string => $contact->ensureUnsubscribeToken());
                    $now = now();
                    $rows = $contacts->map(fn (MarketingContact $contact): array => [
                        'campaign_id' => $campaign->id,
                        'contact_id' => $contact->id,
                        'email' => Str::lower($contact->email),
                        'unsubscribe_token' => $contact->unsubscribe_token,
                        'contact_snapshot' => json_encode([
                            'name' => $contact->name,
                            'first_name' => $contact->first_name,
                            'last_name' => $contact->last_name,
                            'email' => $contact->email,
                            'company' => $contact->company,
                            'job_title' => $contact->job_title,
                            'industry' => $contact->industry,
                            'location' => $contact->location,
                            'tags' => $contact->tags,
                            'custom' => $contact->custom_properties ?? [],
                            'unsubscribe_token' => $contact->unsubscribe_token,
                        ], JSON_THROW_ON_ERROR),
                        'tracking_token' => Str::random(64),
                        'status' => 'queued',
                        'queued_at' => $now,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all();

                    MarketingCampaignRecipient::query()->insertOrIgnore($rows);
                }, 'marketing_contacts.id');
            }
            if (filled($campaign->direct_recipients)) {
                $this->createDirectRecipientSnapshots($campaign);
            }
        }

        $plannedCount = $campaign->recipients()->count();
        if ($plannedCount === 0) {
            $campaign->forceFill([
                'status' => 'completed',
                'planned_count' => 0,
                'completed_at' => now(),
            ])->save();

            return;
        }

        $scheduled = $campaign->scheduled_at?->isFuture() ?? false;
        $campaign->forceFill([
            'status' => $scheduled ? 'scheduled' : 'sending',
            'planned_count' => $plannedCount,
            'started_at' => $scheduled ? $campaign->started_at : ($campaign->started_at ?? now()),
        ])->save();

        $campaign->recipients()
            ->where('status', 'queued')
            ->orderBy('id')
            ->chunkById(self::RECIPIENTS_PER_JOB, function (Collection $recipients) use ($campaign, $scheduled): void {
                $job = SendMarketingCampaignBatch::dispatch($recipients->modelKeys())
                    ->onConnection('marketing_database')
                    ->onQueue('email-marketing');

                if ($scheduled && $campaign->scheduled_at) {
                    $job->delay($campaign->scheduled_at);
                }
            });

        if (! $campaign->recipients()->whereIn('status', ['queued', 'sending'])->exists()) {
            $this->refreshCampaignStatus($campaign->id);
        }
    }

    /**
     * @param  list<int>  $recipientIds
     */
    public function processBatch(array $recipientIds): void
    {
        foreach ($recipientIds as $recipientId) {
            $campaignId = MarketingCampaignRecipient::query()->whereKey($recipientId)->value('campaign_id');
            if (! $campaignId) {
                continue;
            }

            $campaign = MarketingCampaign::query()->findOrFail($campaignId);
            if ($campaign->scheduled_at?->isFuture()) {
                $campaign->forceFill(['status' => 'scheduled'])->save();

                continue;
            }

            if ($campaign->status === 'paused' || $campaign->status === 'cancelled') {
                continue;
            }

            $this->sendRecipient((int) $recipientId);
        }

        foreach (array_unique(array_filter(array_map(
            fn (int $id): ?int => MarketingCampaignRecipient::query()->whereKey($id)->value('campaign_id'),
            $recipientIds,
        ))) as $campaignId) {
            $this->refreshCampaignStatus((int) $campaignId);
        }
    }

    public function sendTest(MarketingCampaign $campaign, string $address): void
    {
        $channel = MarketingChannel::query()->where('is_active', true)->firstOrFail();
        if (! filter_var($address, FILTER_VALIDATE_EMAIL)) {
            throw ValidationException::withMessages(['test_email' => 'Enter a valid test email address.']);
        }
        $this->transport->configure($channel);
        if (! $this->quota->reserve((int) $channel->daily_limit)) {
            throw ValidationException::withMessages(['test_email' => 'The daily marketing email limit has been reached.']);
        }

        $campaign->loadMissing('template');
        $contact = [
            'name' => 'Preview contact',
            'first_name' => 'Preview',
            'last_name' => 'Contact',
            'email' => $address,
            'company' => 'Example company',
            'job_title' => 'Example job title',
            'industry' => 'Example industry',
            'location' => 'Example location',
            'custom' => [],
        ];
        $primary = $this->personalization->render($this->sanitizer->sanitize($campaign->template->html_body), $contact);
        $primary = $this->appendCallToAction($primary, $campaign->template->cta_label, $campaign->template->cta_url);
        $signature = $this->personalization->render(
            $this->sanitizer->sanitize($campaign->signature_html_snapshot ?? $channel->email_signature ?? ''),
            $contact,
        );
        if (trim($signature) !== '') {
            $primary .= '<div class="marketing-email-signature" style="margin-top:24px;text-align:left">'.$signature.'</div>';
        }
        $secondary = $this->personalization->render(
            $this->sanitizer->sanitize($campaign->template->secondary_html_body ?? ''),
            $contact,
        );
        $html = $this->layoutRenderer->render(
            $primary,
            $secondary,
            $campaign->template->layout,
            (int) $campaign->template->content_width,
        );

        Mail::mailer('marketing')->to($address)->send(new MarketingCampaignMail(
            $campaign->subject ?: $campaign->template->subject,
            $html,
            $campaign->from_address ?: $channel->from_address,
            $campaign->from_name ?: $channel->from_name,
            $campaign->reply_to ?: $channel->reply_to,
        ));
    }

    private function repairMissingRecipientUnsubscribeTokens(MarketingCampaign $campaign): void
    {
        $campaign->recipients()
            ->where('status', 'failed')
            ->where(fn ($query) => $query->whereNull('unsubscribe_token')->orWhere('unsubscribe_token', ''))
            ->with('contact')
            ->chunkById(200, function (Collection $recipients): void {
                foreach ($recipients as $recipient) {
                    $contact = $recipient->contact;
                    if (! $contact) {
                        continue;
                    }

                    $token = $contact->ensureUnsubscribeToken();
                    $snapshot = $recipient->contact_snapshot ?? [];
                    $snapshot['unsubscribe_token'] = $token;

                    $recipient->forceFill([
                        'unsubscribe_token' => $token,
                        'contact_snapshot' => $snapshot,
                    ])->save();
                }
            });
    }

    private function createDirectRecipientSnapshots(MarketingCampaign $campaign): void
    {
        $emails = collect($campaign->direct_recipients ?? [])
            ->map(fn (mixed $email): string => Str::lower(trim((string) $email)))
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values();

        if ($emails->isEmpty()) {
            return;
        }

        $suppressedEmails = MarketingSuppression::query()
            ->whereIn(DB::raw('LOWER(email)'), $emails->all())
            ->pluck('email')
            ->map(fn (string $email): string => Str::lower($email))
            ->all();
        $contacts = MarketingContact::query()
            ->whereIn(DB::raw('LOWER(email)'), $emails->all())
            ->get()
            ->keyBy(fn (MarketingContact $contact): string => Str::lower($contact->email));
        $now = now();
        $rows = [];

        foreach ($emails as $email) {
            $contact = $contacts->get($email);
            if (in_array($email, $suppressedEmails, true) || ($contact && (
                $contact->subscription_status !== 'subscribed' || $contact->unsubscribed_at !== null
            ))) {
                continue;
            }

            $unsubscribeToken = $contact?->ensureUnsubscribeToken() ?? Str::random(64);
            $rows[] = [
                'campaign_id' => $campaign->id,
                'contact_id' => $contact?->id,
                'email' => $email,
                'unsubscribe_token' => $unsubscribeToken,
                'contact_snapshot' => json_encode([
                    'name' => $contact?->name,
                    'first_name' => $contact?->first_name,
                    'last_name' => $contact?->last_name,
                    'email' => $email,
                    'company' => $contact?->company,
                    'job_title' => $contact?->job_title,
                    'industry' => $contact?->industry,
                    'location' => $contact?->location,
                    'tags' => $contact?->tags,
                    'custom' => $contact?->custom_properties ?? [],
                    'unsubscribe_token' => $unsubscribeToken,
                ], JSON_THROW_ON_ERROR),
                'tracking_token' => Str::random(64),
                'status' => 'queued',
                'queued_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            MarketingCampaignRecipient::query()->insertOrIgnore($rows);
        }
    }

    private function sendRecipient(int $recipientId): void
    {
        $channel = MarketingChannel::query()->where('is_active', true)->first();
        if (! $channel) {
            MarketingCampaignRecipient::query()
                ->whereKey($recipientId)
                ->where('status', 'queued')
                ->update([
                    'status' => 'failed',
                    'last_error' => 'The active SMTP channel is unavailable.',
                    'updated_at' => now(),
                ]);

            return;
        }

        $claim = DB::transaction(function () use ($recipientId, $channel): ?array {
            $recipient = MarketingCampaignRecipient::query()->lockForUpdate()->find($recipientId);
            if (! $recipient || $recipient->status !== 'queued') {
                return null;
            }

            $contact = $recipient->contact;
            if (
                MarketingSuppression::query()->where('email', Str::lower($recipient->email))->exists()
                || ($contact && ($contact->unsubscribed_at || $contact->subscription_status !== 'subscribed'))
                || ! $recipient->unsubscribe_token
            ) {
                $recipient->forceFill([
                    'status' => $recipient->unsubscribe_token ? 'suppressed' : 'failed',
                    'last_error' => $recipient->unsubscribe_token ? null : 'Missing unsubscribe token.',
                ])->save();

                return null;
            }

            if (! $this->quota->reserve((int) $channel->daily_limit)) {
                $recipient->forceFill(['status' => 'queued'])->save();
                MarketingCampaign::query()->whereKey($recipient->campaign_id)->update([
                    'status' => 'paused',
                    'updated_at' => now(),
                ]);

                return null;
            }

            $recipient->forceFill([
                'status' => 'sending',
                'attempt_count' => $recipient->attempt_count + 1,
                'last_error' => null,
            ])->save();
            MarketingCampaign::query()
                ->whereKey($recipient->campaign_id)
                ->whereNull('started_at')
                ->update(['started_at' => now(), 'updated_at' => now()]);

            $delivery = MarketingDelivery::query()->create([
                'campaign_id' => $recipient->campaign_id,
                'contact_id' => $recipient->contact_id,
                'status' => 'sending',
                'attempted_at' => now(),
                'attempt_count' => $recipient->attempt_count,
            ]);

            return ['recipient' => $recipient, 'delivery' => $delivery];
        });

        if ($claim === null) {
            return;
        }

        /** @var MarketingCampaignRecipient $recipient */
        $recipient = $claim['recipient'];
        /** @var MarketingDelivery $delivery */
        $delivery = $claim['delivery'];
        try {
            $campaign = MarketingCampaign::query()->with('template')->findOrFail($recipient->campaign_id);
            $contact = $recipient->contact_snapshot ?? [];
            $primary = $this->personalization->render(
                $this->sanitizer->sanitize($campaign->html_snapshot ?? $campaign->template->html_body),
                $contact,
            );
            $primary = $this->appendCallToAction(
                $primary,
                $campaign->cta_label ?: $campaign->template->cta_label,
                $campaign->cta_url ?: $campaign->template->cta_url,
                $contact,
            );
            $signature = $this->personalization->render(
                $this->sanitizer->sanitize($campaign->signature_html_snapshot ?? $channel->email_signature ?? ''),
                $contact,
            );
            if (trim($signature) !== '') {
                $primary .= '<div class="marketing-email-signature" style="margin-top:24px;text-align:left">'.$signature.'</div>';
            }
            $secondary = $this->personalization->render(
                $this->sanitizer->sanitize($campaign->secondary_html_snapshot ?? $campaign->template->secondary_html_body ?? ''),
                $contact,
            );
            $html = $this->layoutRenderer->render(
                $primary,
                $secondary,
                $campaign->layout ?: $campaign->template->layout,
                (int) ($campaign->content_width ?: $campaign->template->content_width),
            );
            $html = $this->linkTracker->instrument($html, $recipient);
            if ($campaign->preview_text) {
                $previewText = $this->personalization->render($campaign->preview_text, $contact, false);
                $html = '<div style="display:none;max-height:0;overflow:hidden;opacity:0">'.e($previewText).'</div>'.$html;
            }

            $unsubscribeUrl = route('email-marketing.unsubscribe', $recipient->unsubscribe_token);
            $oneClickUnsubscribeUrl = route('email-marketing.unsubscribe-one-click', $recipient->unsubscribe_token);
            $html .= '<hr><p><a href="'.e($unsubscribeUrl).'">Unsubscribe</a></p>';
            $html .= '<img src="'.e(route('email-marketing.open', $recipient->tracking_token)).'" width="1" height="1" alt="" style="display:none!important">';
            $this->transport->configure($channel);
            $subject = $this->personalization->render(
                $campaign->subject ?: $campaign->template->subject,
                $contact,
                false,
            );
            $host = parse_url(config('app.url'), PHP_URL_HOST) ?: 'localhost';

            Mail::mailer('marketing')->to($recipient->email)->send(new MarketingCampaignMail(
                $subject,
                $html,
                $campaign->from_address ?: $channel->from_address,
                $campaign->from_name ?: $channel->from_name,
                $campaign->reply_to ?: $channel->reply_to,
                $oneClickUnsubscribeUrl,
                "marketing-{$recipient->id}@{$host}",
            ));

            $recipient->forceFill([
                'status' => 'sent',
                'sent_at' => now(),
                'provider_message_id' => "marketing-{$recipient->id}@{$host}",
                'last_error' => null,
            ])->save();
            $delivery->update([
                'status' => 'sent',
                'sent_at' => now(),
                'provider_message_id' => $recipient->provider_message_id,
                'error' => null,
            ]);
            MarketingCampaignEvent::query()->firstOrCreate(
                ['provider_event_id' => 'sent-'.$recipient->id],
                [
                    'campaign_id' => $campaign->id,
                    'recipient_id' => $recipient->id,
                    'type' => 'sent',
                    'occurred_at' => now(),
                ],
            );
        } catch (\Throwable $exception) {
            $recipient->forceFill([
                'status' => 'failed',
                'last_error' => Str::limit($exception->getMessage(), 1000),
            ])->save();
            $delivery->update([
                'status' => 'failed',
                'error' => Str::limit($exception->getMessage(), 1000),
            ]);
            report($exception);

            if ($exception instanceof TransportExceptionInterface && $recipient->attempt_count < 3) {
                $recipient->forceFill(['status' => 'queued'])->save();
                SendMarketingCampaignBatch::dispatch([$recipient->id])
                    ->onConnection('marketing_database')
                    ->onQueue('email-marketing')
                    ->delay(now()->addMinutes(2 ** $recipient->attempt_count));
            }
        }
    }

    private function refreshCampaignStatus(int $campaignId): void
    {
        $campaign = MarketingCampaign::query()->findOrFail($campaignId);
        if ($campaign->status === 'paused') {
            return;
        }

        $pending = $campaign->recipients()->whereIn('status', ['queued', 'sending'])->exists();
        if ($pending) {
            $campaign->forceFill(['status' => 'sending'])->save();

            return;
        }

        $hasFailures = $campaign->recipients()->whereIn('status', ['failed', 'bounced'])->exists();
        $campaign->forceFill([
            'status' => $hasFailures ? 'partial' : 'completed',
            'completed_at' => now(),
        ])->save();
    }

    private function appendCallToAction(
        string $html,
        ?string $label,
        ?string $url,
        array $contact = [],
    ): string {
        if (! $label || ! $url) {
            return $html;
        }

        $url = $this->personalization->render($url, $contact, false);
        if (! filter_var($url, FILTER_VALIDATE_URL) ||
            ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            return $html;
        }

        return $html.'<p style="margin:24px 0"><a href="'.e($url).'" style="display:inline-block;padding:12px 24px;background:#1abefe;color:#ffffff;text-decoration:none;border-radius:4px">'.e($label).'</a></p>';
    }
}
