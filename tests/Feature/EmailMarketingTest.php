<?php

namespace Tests\Feature;

use App\Jobs\PrepareMarketingCampaign;
use App\Jobs\SendMarketingCampaignBatch;
use App\Mail\MarketingCampaignMail;
use App\Models\MarketingCampaign;
use App\Models\MarketingCampaignRecipient;
use App\Models\MarketingChannel;
use App\Models\MarketingContact;
use App\Models\MarketingContactPropertyDefinition;
use App\Models\MarketingSegment;
use App\Models\MarketingSetting;
use App\Models\MarketingSuppression;
use App\Models\MarketingTemplate;
use App\Models\User;
use App\Services\MarketingAiWriter;
use App\Services\MarketingCampaignSender;
use App\Services\MarketingContactImporter;
use App\Services\MarketingCustomerImporter;
use App\Services\MarketingPersonalization;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class EmailMarketingTest extends TestCase
{
    use RefreshDatabase;

    public function test_tags_are_normalized_when_stored_as_a_json_string(): void
    {
        $contact = new MarketingContact;
        $contact->setRawAttributes(['tags' => json_encode('Customer, Active')]);

        $this->assertSame(['customer', 'active'], $contact->tags);
    }

    public function test_marketing_roles_can_access_only_the_marketing_pages(): void
    {
        $admin = $this->makeUser('admin');
        $customer = $this->makeUser('customer');

        $this->actingAs($admin)->get('/marketing-overview')->assertOk();
        $this->actingAs($customer)->get('/marketing-overview')->assertRedirect('/customer');

        MarketingSetting::query()->updateOrCreate(
            ['key' => 'allowed_roles'],
            ['value' => ['customer']],
        );

        $this->actingAs($customer)->get('/marketing-overview')->assertOk();
        $this->actingAs($customer)->get('/send-campaign')->assertOk();
        $this->actingAs($customer)->get('/')->assertRedirect('/customer');
    }

    public function test_csv_import_maps_columns_validates_addresses_and_records_row_errors(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'marketing-contacts-');
        file_put_contents($path, "Primary email,Given name,Company\nada@example.com,Ada,Acme\ninvalid,Ada,Acme\nada@example.com,Duplicate,Acme\n");

        try {
            $result = app(MarketingContactImporter::class)->import(
                $path,
                ['email' => 'Primary email', 'first_name' => 'Given name', 'company' => 'Company'],
                ['consent_confirmed' => true, 'update_existing' => true],
            );
        } finally {
            unlink($path);
        }

        $contact = MarketingContact::query()->where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame('Ada', $contact->first_name);
        $this->assertSame('Acme', $contact->company);
        $this->assertSame('subscribed', $contact->subscription_status);
        $this->assertNotNull($contact->consented_at);
        $this->assertSame(1, $result['created']);
        $this->assertSame(2, $result['invalid']);
        $this->assertSame(3, $result['total']);
        $this->assertSame(2, $result['batch']->errors()->count());
    }

    public function test_excel_import_uses_user_selected_field_mapping(): void
    {
        $basePath = tempnam(sys_get_temp_dir(), 'marketing-contacts-');
        $path = $basePath.'.xlsx';
        unlink($basePath);
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getActiveSheet()->fromArray([
            ['Contact address', 'First', 'Organization'],
            ['grace@example.com', 'Grace', 'Analytical Engines'],
        ]);
        (new Xlsx($spreadsheet))->save($path);

        try {
            $result = app(MarketingContactImporter::class)->import(
                $path,
                ['email' => 'Contact address', 'first_name' => 'First', 'company' => 'Organization'],
                ['consent_confirmed' => true, 'update_existing' => false],
            );
        } finally {
            unlink($path);
        }

        $this->assertSame(1, $result['created']);
        $this->assertDatabaseHas('marketing_contacts', [
            'email' => 'grace@example.com',
            'first_name' => 'Grace',
            'company' => 'Analytical Engines',
        ]);
    }

    public function test_contact_import_fills_first_name_from_full_name_when_not_mapped_separately(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'marketing-contacts-');
        file_put_contents($path, "Email,Full name\nada@example.com,Ada Lovelace\n");

        try {
            app(MarketingContactImporter::class)->import(
                $path,
                ['email' => 'Email', 'name' => 'Full name'],
                ['consent_confirmed' => true],
            );
        } finally {
            unlink($path);
        }

        $contact = MarketingContact::query()->where('email', 'ada@example.com')->firstOrFail();
        $this->assertSame('Ada Lovelace', $contact->name);
        $this->assertSame('Ada', $contact->first_name);
    }

    public function test_personalization_uses_the_first_word_of_full_name_when_first_name_is_missing(): void
    {
        $rendered = app(MarketingPersonalization::class)->render(
            'Hello {{first_name}} — {{name}}',
            ['name' => 'Ada Lovelace', 'first_name' => null],
        );

        $this->assertSame('Hello Ada — Ada Lovelace', $rendered);
    }

    public function test_import_does_not_restore_suppressed_contacts(): void
    {
        MarketingSuppression::query()->create([
            'email' => 'opted-out@example.com',
            'reason' => 'unsubscribe',
            'source' => 'test',
            'suppressed_at' => now(),
        ]);
        $path = tempnam(sys_get_temp_dir(), 'marketing-contacts-');
        file_put_contents($path, "email,name\nopted-out@example.com,Contact\n");

        try {
            $result = app(MarketingContactImporter::class)->import(
                $path,
                null,
                ['consent_confirmed' => true],
            );
        } finally {
            unlink($path);
        }

        $this->assertSame(1, $result['skipped']);
        $this->assertDatabaseMissing('marketing_contacts', ['email' => 'opted-out@example.com']);
    }

    public function test_existing_customers_can_be_imported_as_contacts_only_after_consent_confirmation(): void
    {
        $customer = $this->makeUser('customer');
        $customer->forceFill([
            'name' => 'Existing Customer',
            'company' => 'Customer Co',
        ])->save();
        $this->makeUser('customer', 'suppressed-customer@example.test');
        MarketingSuppression::query()->create([
            'email' => 'suppressed-customer@example.test',
            'reason' => 'unsubscribe',
            'source' => 'test',
            'suppressed_at' => now(),
        ]);
        $this->makeUser('admin');

        try {
            app(MarketingCustomerImporter::class)->importSubscribedCustomers(false);
            $this->fail('Customer import should require consent confirmation.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseMissing('marketing_contacts', ['email' => 'customer@example.test']);
        }

        $result = app(MarketingCustomerImporter::class)->importSubscribedCustomers(true);

        $this->assertSame(['created' => 1, 'skipped' => 1], $result);
        $this->assertDatabaseHas('marketing_contacts', [
            'email' => 'customer@example.test',
            'name' => 'Existing Customer',
            'first_name' => 'Existing',
            'company' => 'Customer Co',
            'subscription_status' => 'subscribed',
            'consent_source' => 'existing_customer_import',
        ]);
        $this->assertDatabaseMissing('marketing_contacts', ['email' => 'suppressed-customer@example.test']);
        $this->assertDatabaseMissing('marketing_contacts', ['email' => 'admin@example.test']);

        $contact = MarketingContact::query()->where('email', 'customer@example.test')->firstOrFail();
        $contact->forceFill([
            'first_name' => null,
            'subscription_status' => 'unsubscribed',
            'unsubscribed_at' => now(),
        ])->save();
        $rerun = app(MarketingCustomerImporter::class)->importSubscribedCustomers(true);

        $this->assertSame(['created' => 0, 'skipped' => 2], $rerun);
        $this->assertSame('Existing', $contact->fresh()->first_name);
        $this->assertSame('unsubscribed', $contact->fresh()->subscription_status);
    }

    public function test_test_email_is_delivered_to_the_address_entered_by_the_user(): void
    {
        Mail::fake();
        $channel = $this->makeChannel(100);
        $template = MarketingTemplate::query()->create([
            'name' => 'Test message',
            'subject' => 'Campaign preview',
            'html_body' => '<p>Campaign preview</p>',
        ]);
        $campaign = new MarketingCampaign([
            'subject' => 'Campaign preview',
            'from_name' => $channel->from_name,
            'from_address' => $channel->from_address,
        ]);
        $campaign->setRelation('template', $template);

        app(MarketingCampaignSender::class)->sendTest($campaign, 'preview-recipient@example.test');

        Mail::assertSent(
            MarketingCampaignMail::class,
            fn (MarketingCampaignMail $mail): bool => $mail->hasTo('preview-recipient@example.test'),
        );
    }

    public function test_deleted_templates_and_segments_are_soft_deleted_without_breaking_campaign_relations(): void
    {
        $template = MarketingTemplate::query()->create([
            'name' => 'Reusable template',
            'subject' => 'Reusable subject',
            'html_body' => '<p>Reusable body</p>',
        ]);
        $segment = MarketingSegment::query()->create([
            'name' => 'Reusable segment',
            'type' => 'dynamic',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Existing campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
        ]);

        $template->delete();
        $segment->delete();

        $this->assertSoftDeleted('marketing_templates', ['id' => $template->id]);
        $this->assertSoftDeleted('marketing_segments', ['id' => $segment->id]);
        $this->assertTrue($campaign->fresh()->template->trashed());
        $this->assertTrue($campaign->fresh()->segment->trashed());
    }

    public function test_ai_writer_returns_a_sanitized_email_draft_from_the_configured_provider(): void
    {
        config([
            'services.marketing_ai.key' => 'test-api-key',
            'services.marketing_ai.endpoint' => 'https://router.huggingface.co/v1/chat/completions',
            'services.marketing_ai.model' => 'test-model',
        ]);
        Http::fake([
            'router.huggingface.co/*' => Http::response([
                'choices' => [[
                    'message' => [
                        'content' => json_encode([
                            'subject' => 'A useful update',
                            'html' => '<p>Hello</p><script>alert(1)</script>',
                        ]),
                    ],
                ]],
            ]),
        ]);

        $draft = app(MarketingAiWriter::class)->generateEmail('Write a friendly product update.');

        $this->assertSame('A useful update', $draft['subject']);
        $this->assertStringContainsString('<p>Hello</p>', $draft['html']);
        $this->assertStringNotContainsString('<script', $draft['html']);
        Http::assertSent(fn (Request $request): bool => $request->hasHeader('Authorization', 'Bearer test-api-key')
            && $request['model'] === 'test-model'
            && $request['messages'][1]['content'] === 'Write a friendly product update.');
    }

    public function test_dynamic_and_static_segments_filter_subscribed_contacts(): void
    {
        MarketingContactPropertyDefinition::query()->create([
            'key' => 'company_size',
            'label' => 'Company size',
            'type' => 'number',
            'is_filterable' => true,
        ]);
        $first = $this->makeContact('first@example.test', [
            'industry' => 'Technology',
            'custom_properties' => ['company_size' => 50],
            'tags' => ['customer'],
        ]);
        $second = $this->makeContact('second@example.test', [
            'industry' => 'Retail',
            'custom_properties' => ['company_size' => 10],
        ]);
        $unsubscribed = $this->makeContact('unsubscribed@example.test', [
            'industry' => 'Technology',
            'unsubscribed_at' => now(),
            'subscription_status' => 'unsubscribed',
        ]);

        $dynamic = MarketingSegment::query()->create([
            'name' => 'Technology customers',
            'type' => 'dynamic',
            'rules' => [
                'match' => 'all',
                'conditions' => [
                    ['field' => 'industry', 'operator' => 'equals', 'value' => 'Technology'],
                    ['field' => 'custom_properties.company_size', 'operator' => 'greater_than', 'value' => 20],
                ],
            ],
        ]);
        $this->assertSame([$first->id], $dynamic->contactsQuery()->pluck('id')->all());

        $orSegment = MarketingSegment::query()->create([
            'name' => 'Technology or retail',
            'type' => 'dynamic',
            'rules' => [
                'match' => 'any',
                'conditions' => [
                    ['field' => 'industry', 'operator' => 'equals', 'value' => 'Technology'],
                    ['field' => 'industry', 'operator' => 'equals', 'value' => 'Retail'],
                ],
            ],
        ]);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $orSegment->contactsQuery()->pluck('id')->all());
        $this->assertNotContains($unsubscribed->id, $orSegment->contactsQuery()->pluck('id')->all());

        $static = MarketingSegment::query()->create([
            'name' => 'Selected group',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $static->staticContacts()->sync([$first->id, $unsubscribed->id]);
        $this->assertSame([$first->id], $static->contactsQuery()->pluck('id')->all());
    }

    public function test_campaign_uses_background_jobs_and_respects_daily_quota_and_suppression(): void
    {
        Mail::fake();
        Queue::fake();
        $admin = $this->makeUser('admin');
        $this->makeChannel(100);
        $template = MarketingTemplate::query()->create([
            'name' => 'Update',
            'subject' => 'Hello {{first_name}}',
            'html_body' => '<p>Hello {{first_name}}</p>',
        ]);
        $segment = MarketingSegment::query()->create([
            'name' => 'All subscribers',
            'type' => 'dynamic',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Test campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
            'created_by' => $admin->id,
        ]);

        foreach (range(1, 102) as $index) {
            $this->makeContact("contact{$index}@example.test", [
                'name' => "Contact {$index}",
                'first_name' => "Contact {$index}",
                'unsubscribed_at' => $index === 102 ? now() : null,
                'subscription_status' => $index === 102 ? 'unsubscribed' : 'subscribed',
            ]);
        }

        $sender = app(MarketingCampaignSender::class);
        $sender->queue($campaign);
        Queue::assertPushed(PrepareMarketingCampaign::class);

        $sender->prepare($campaign->id);
        Queue::assertPushed(SendMarketingCampaignBatch::class, 26);
        Queue::assertPushedOn('email-marketing', SendMarketingCampaignBatch::class);
        $recipientIds = MarketingCampaignRecipient::query()->orderBy('id')->pluck('id')->all();
        $this->assertCount(101, $recipientIds);
        $this->assertSame(101, MarketingCampaignRecipient::query()->whereNotNull('unsubscribe_token')->where('unsubscribe_token', '!=', '')->count());
        $sender->processBatch($recipientIds);

        $this->assertSame(100, MarketingCampaignRecipient::query()->where('status', 'sent')->count());
        $this->assertSame(1, MarketingCampaignRecipient::query()->where('status', 'queued')->count());
        $this->assertSame('paused', $campaign->fresh()->status);
        $this->assertSame(100, MarketingCampaignRecipient::query()->where('campaign_id', $campaign->id)->where('status', 'sent')->count());
        Mail::assertSent(MarketingCampaignMail::class, 100);
    }

    public function test_scheduled_campaign_stays_scheduled_and_queues_delayed_recipient_jobs(): void
    {
        Queue::fake();
        $this->makeChannel(100);
        $contact = $this->makeContact('scheduled@example.test');
        $segment = MarketingSegment::query()->create([
            'name' => 'Scheduled audience',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $segment->staticContacts()->sync([$contact->id]);
        $template = MarketingTemplate::query()->create([
            'name' => 'Scheduled update',
            'subject' => 'Scheduled',
            'html_body' => '<p>Scheduled</p>',
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Scheduled campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
            'scheduled_at' => now()->addHour(),
        ]);

        $sender = app(MarketingCampaignSender::class);
        $sender->queue($campaign);
        $sender->prepare($campaign->id);

        $this->assertSame('scheduled', $campaign->fresh()->status);
        $this->assertSame(1, $campaign->fresh()->planned_count);
    }

    public function test_resuming_a_campaign_repairs_missing_recipient_unsubscribe_tokens(): void
    {
        Queue::fake();
        $this->makeChannel(100);
        $contact = $this->makeContact('repair-token@example.test');
        $segment = MarketingSegment::query()->create([
            'name' => 'Token repair audience',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $segment->staticContacts()->sync([$contact->id]);
        $template = MarketingTemplate::query()->create([
            'name' => 'Token repair email',
            'subject' => 'Token repair',
            'html_body' => '<p>Token repair</p>',
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Token repair campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
            'status' => 'partial',
        ]);
        $recipient = MarketingCampaignRecipient::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'email' => $contact->email,
            'unsubscribe_token' => null,
            'contact_snapshot' => ['name' => $contact->name],
            'tracking_token' => Str::random(64),
            'status' => 'failed',
            'last_error' => 'Missing unsubscribe token.',
        ]);

        $sender = app(MarketingCampaignSender::class);
        $sender->queue($campaign);

        $recipient->refresh();
        $this->assertSame($contact->unsubscribe_token, $recipient->unsubscribe_token);
        $this->assertSame($contact->unsubscribe_token, $recipient->contact_snapshot['unsubscribe_token']);
        $this->assertSame('queued', $recipient->status);
        Queue::assertPushed(PrepareMarketingCampaign::class);
    }

    public function test_unsubscribe_creates_a_suppression_and_open_tracking_records_an_event(): void
    {
        $contact = $this->makeContact('unsubscribe@example.test');
        $segment = MarketingSegment::query()->create([
            'name' => 'Tracking audience',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $segment->staticContacts()->sync([$contact->id]);
        $template = MarketingTemplate::query()->create([
            'name' => 'Tracking email',
            'subject' => 'Tracking',
            'html_body' => '<p>Tracking</p>',
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Tracking campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
        ]);
        $recipient = MarketingCampaignRecipient::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'email' => $contact->email,
            'unsubscribe_token' => $contact->unsubscribe_token,
            'tracking_token' => Str::random(64),
            'status' => 'sent',
        ]);

        $this->get(route('email-marketing.unsubscribe', $contact->unsubscribe_token))->assertOk();
        $this->assertDatabaseHas('marketing_suppressions', ['email' => $contact->email, 'reason' => 'unsubscribe']);
        $this->get(route('email-marketing.open', $recipient->tracking_token))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/gif');
        $this->assertDatabaseHas('marketing_campaign_events', [
            'campaign_id' => $campaign->id,
            'recipient_id' => $recipient->id,
            'type' => 'opened',
        ]);
    }

    public function test_provider_webhook_updates_delivery_and_suppresses_bounces(): void
    {
        $this->makeChannel(100, 'webhook-secret');
        $contact = $this->makeContact('bounce@example.test');
        $segment = MarketingSegment::query()->create([
            'name' => 'Bounce audience',
            'type' => 'static',
            'rules' => ['match' => 'all', 'conditions' => []],
        ]);
        $segment->staticContacts()->sync([$contact->id]);
        $template = MarketingTemplate::query()->create([
            'name' => 'Bounce email',
            'subject' => 'Bounce',
            'html_body' => '<p>Bounce</p>',
        ]);
        $campaign = MarketingCampaign::query()->create([
            'name' => 'Bounce campaign',
            'segment_id' => $segment->id,
            'template_id' => $template->id,
        ]);
        $recipient = MarketingCampaignRecipient::query()->create([
            'campaign_id' => $campaign->id,
            'contact_id' => $contact->id,
            'email' => $contact->email,
            'unsubscribe_token' => $contact->unsubscribe_token,
            'tracking_token' => Str::random(64),
            'status' => 'sent',
        ]);

        $this->postJson(route('email-marketing.provider-events'), [
            'event_id' => 'provider-event-1',
            'type' => 'bounced',
            'campaign_id' => $campaign->id,
            'email' => $contact->email,
        ], ['X-Marketing-Webhook-Secret' => 'webhook-secret'])->assertNoContent();

        $this->assertSame('bounced', $recipient->fresh()->status);
        $this->assertSame('bounced', $contact->fresh()->subscription_status);
        $this->assertDatabaseHas('marketing_suppressions', ['email' => $contact->email, 'reason' => 'hard_bounce']);
    }

    private function makeChannel(int $dailyLimit, ?string $webhookSecret = null): MarketingChannel
    {
        return MarketingChannel::query()->create([
            'host' => 'smtp.example.test',
            'port' => 587,
            'encryption' => 'tls',
            'from_address' => 'news@example.test',
            'from_name' => 'Example',
            'daily_limit' => $dailyLimit,
            'webhook_secret' => $webhookSecret,
            'is_active' => true,
        ]);
    }

    private function makeContact(string $email, array $attributes = []): MarketingContact
    {
        return MarketingContact::query()->create(array_merge([
            'name' => 'Test Contact',
            'email' => $email,
            'tags' => [],
            'unsubscribe_token' => Str::random(64),
        ], $attributes));
    }

    private function makeUser(string $role, ?string $email = null): User
    {
        return User::query()->create([
            'user_role' => $role,
            'name' => ucfirst($role),
            'email' => $email ?? "{$role}@example.test",
            'password' => 'password',
            'address' => 'Test address',
            'project' => 'Test project',
            'total_amount_paid' => 0,
            'currency' => 'USD',
            'company' => 'Test company',
            'pass_for_admin_view' => 'not-used',
            'created_at' => now()->toDateTimeString(),
            'updated_at' => now()->toDateTimeString(),
        ]);
    }
}
