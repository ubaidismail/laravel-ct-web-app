<?php

namespace App\Http\Controllers;

use App\Models\MarketingCampaignEvent;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingChannel;
use App\Models\MarketingContact;
use App\Models\MarketingSuppression;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class EmailMarketingController extends Controller
{
    public function unsubscribe(string $token): View
    {
        $contact = MarketingContact::query()->where('unsubscribe_token', $token)->first();
        if ($contact) {
            $this->suppressContact($contact);
        } else {
            $this->suppressDirectRecipient(
                MarketingCampaignRecipient::query()->where('unsubscribe_token', $token)->firstOrFail(),
            );
        }

        return view('email-marketing.unsubscribed');
    }

    public function unsubscribeOneClick(string $token): Response
    {
        $contact = MarketingContact::query()->where('unsubscribe_token', $token)->first();
        if ($contact) {
            $this->suppressContact($contact);
        } else {
            $this->suppressDirectRecipient(
                MarketingCampaignRecipient::query()->where('unsubscribe_token', $token)->firstOrFail(),
            );
        }

        return response()->noContent();
    }

    public function open(string $token): Response
    {
        $recipient = MarketingCampaignRecipient::query()->where('tracking_token', $token)->firstOrFail();
        $this->recordEvent($recipient, 'opened');

        return response(base64_decode('R0lGODlhAQABAAD/ACwAAAAAAQABAAACADs='), 200, [
            'Content-Type' => 'image/gif',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    public function click(Request $request, string $token): Response
    {
        $recipient = MarketingCampaignRecipient::query()->where('tracking_token', $token)->firstOrFail();
        $url = (string) $request->query('url');
        if (! filter_var($url, FILTER_VALIDATE_URL) ||
            ! in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true)) {
            abort(400, 'Invalid campaign link.');
        }

        $this->recordEvent($recipient, 'clicked', $url);

        return redirect()->away($url);
    }

    public function providerEvent(Request $request): Response
    {
        $channel = MarketingChannel::query()->where('is_active', true)->first();
        $secret = (string) $request->header('X-Marketing-Webhook-Secret');
        if (! $channel?->webhook_secret || $secret === '' || ! hash_equals($channel->webhook_secret, $secret)) {
            abort(403);
        }

        $data = $request->validate([
            'event_id' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:delivered,bounced'],
            'campaign_id' => ['required', 'integer'],
            'email' => ['required', 'email', 'max:255'],
            'occurred_at' => ['nullable', 'date'],
            'payload' => ['nullable', 'array'],
        ]);

        $recipient = MarketingCampaignRecipient::query()
            ->where('campaign_id', $data['campaign_id'])
            ->where('email', Str::lower($data['email']))
            ->firstOrFail();

        MarketingCampaignEvent::query()->firstOrCreate(
            ['provider_event_id' => $data['event_id']],
            [
                'campaign_id' => $recipient->campaign_id,
                'recipient_id' => $recipient->id,
                'type' => $data['type'],
                'occurred_at' => isset($data['occurred_at']) ? Carbon::parse($data['occurred_at']) : now(),
                'payload' => $data['payload'] ?? null,
            ],
        );

        if ($data['type'] === 'delivered' && $recipient->status === 'sent') {
            $recipient->forceFill(['status' => 'delivered', 'delivered_at' => now()])->save();
        }

        if ($data['type'] === 'bounced') {
            $recipient->forceFill(['status' => 'bounced', 'bounced_at' => now()])->save();
            if ($recipient->contact) {
                $recipient->contact->forceFill(['subscription_status' => 'bounced'])->save();
            }
            MarketingSuppression::query()->updateOrCreate(
                ['email' => Str::lower($recipient->email)],
                [
                    'contact_id' => $recipient->contact_id,
                    'reason' => 'hard_bounce',
                    'source' => 'provider_webhook',
                    'suppressed_at' => now(),
                ],
            );
        }

        return response()->noContent();
    }

    private function suppressContact(MarketingContact $contact): void
    {
        $contact->forceFill([
            'unsubscribed_at' => $contact->unsubscribed_at ?? now(),
            'subscription_status' => 'unsubscribed',
        ])->save();

        MarketingSuppression::query()->updateOrCreate(
            ['email' => Str::lower($contact->email)],
            [
                'contact_id' => $contact->id,
                'reason' => 'unsubscribe',
                'source' => 'unsubscribe_link',
                'suppressed_at' => now(),
            ],
        );

        MarketingCampaignRecipient::query()
            ->where('contact_id', $contact->id)
            ->whereIn('status', ['sent', 'delivered'])
            ->each(function (MarketingCampaignRecipient $recipient): void {
                MarketingCampaignEvent::query()->firstOrCreate(
                    ['recipient_id' => $recipient->id, 'type' => 'unsubscribed'],
                    [
                        'campaign_id' => $recipient->campaign_id,
                        'occurred_at' => now(),
                    ],
                );
            });
    }

    private function suppressDirectRecipient(MarketingCampaignRecipient $recipient): void
    {
        if ($recipient->contact) {
            $this->suppressContact($recipient->contact);

            return;
        }

        MarketingSuppression::query()->updateOrCreate(
            ['email' => Str::lower($recipient->email)],
            [
                'reason' => 'unsubscribe',
                'source' => 'unsubscribe_link',
                'suppressed_at' => now(),
            ],
        );
        MarketingCampaignEvent::query()->firstOrCreate(
            ['recipient_id' => $recipient->id, 'type' => 'unsubscribed'],
            [
                'campaign_id' => $recipient->campaign_id,
                'occurred_at' => now(),
            ],
        );
    }

    private function recordEvent(MarketingCampaignRecipient $recipient, string $type, ?string $url = null): void
    {
        MarketingCampaignEvent::query()->create([
            'campaign_id' => $recipient->campaign_id,
            'recipient_id' => $recipient->id,
            'type' => $type,
            'url' => $url,
            'occurred_at' => now(),
        ]);
    }
}
