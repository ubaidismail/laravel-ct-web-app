<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->string('first_name')->nullable();
            $table->string('last_name')->nullable();
            $table->string('company')->nullable();
            $table->string('job_title')->nullable();
            $table->string('industry')->nullable();
            $table->string('location')->nullable();
            $table->json('custom_properties')->nullable();
            $table->string('subscription_status')->default('subscribed')->index();
            $table->timestamp('consented_at')->nullable();
            $table->string('consent_source')->nullable();
        });

        DB::table('marketing_contacts')
            ->whereNotNull('unsubscribed_at')
            ->update(['subscription_status' => 'unsubscribed']);

        Schema::table('marketing_segments', function (Blueprint $table) {
            $table->string('type')->default('dynamic');
            $table->json('rules')->nullable();
            $table->text('description')->nullable();
        });

        DB::table('marketing_segments')
            ->whereNotNull('tags')
            ->orderBy('id')
            ->chunkById(500, function ($segments): void {
                foreach ($segments as $segment) {
                    $tags = json_decode((string) $segment->tags, true);
                    if (is_string($tags)) {
                        $tags = preg_split('/[,;|]/', $tags) ?: [];
                    }
                    if (! is_array($tags) || $tags === []) {
                        continue;
                    }

                    $conditions = array_map(
                        fn (mixed $tag): array => [
                            'field' => 'tags',
                            'operator' => 'has_tag',
                            'value' => mb_strtolower(trim((string) $tag)),
                        ],
                        $tags,
                    );

                    DB::table('marketing_segments')
                        ->where('id', $segment->id)
                        ->update([
                            'rules' => json_encode(['match' => 'all', 'conditions' => $conditions], JSON_THROW_ON_ERROR),
                        ]);
                }
            });

        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->string('preview_text')->nullable();
            $table->string('cta_label')->nullable();
            $table->string('cta_url')->nullable();
            $table->string('layout')->default('single_column');
            $table->longText('secondary_html_body')->nullable();
            $table->unsignedSmallInteger('content_width')->default(600);
        });

        Schema::table('marketing_channels', function (Blueprint $table) {
            $table->string('reply_to')->nullable();
            $table->unsignedInteger('daily_limit')->default(100);
            $table->text('webhook_secret')->nullable();
        });

        Schema::table('marketing_campaigns', function (Blueprint $table) {
            $table->string('subject')->nullable();
            $table->string('preview_text')->nullable();
            $table->string('from_name')->nullable();
            $table->string('from_address')->nullable();
            $table->string('reply_to')->nullable();
            $table->string('cta_label')->nullable();
            $table->string('cta_url')->nullable();
            $table->longText('html_snapshot')->nullable();
            $table->string('layout')->nullable();
            $table->longText('secondary_html_snapshot')->nullable();
            $table->unsignedSmallInteger('content_width')->nullable();
            $table->timestamp('scheduled_at')->nullable()->index();
            $table->timestamp('completed_at')->nullable();
            $table->unsignedInteger('planned_count')->default(0);
        });

        Schema::table('marketing_deliveries', function (Blueprint $table) {
            $table->string('provider_message_id')->nullable()->index();
            $table->unsignedSmallInteger('attempt_count')->default(1);
        });

        Schema::create('marketing_contact_property_definitions', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->string('label');
            $table->string('type')->default('text');
            $table->json('options')->nullable();
            $table->boolean('is_filterable')->default(true);
            $table->timestamps();
        });

        Schema::create('marketing_import_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_name');
            $table->string('status')->default('pending')->index();
            $table->json('field_mapping');
            $table->boolean('update_existing')->default(false);
            $table->boolean('consent_confirmed')->default(false);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('invalid_count')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('marketing_import_errors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('batch_id')->constrained('marketing_import_batches')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('email')->nullable();
            $table->json('errors');
            $table->json('row_data')->nullable();
            $table->timestamps();
            $table->index(['batch_id', 'row_number']);
        });

        Schema::create('marketing_segment_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('segment_id')->constrained('marketing_segments')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('marketing_contacts')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['segment_id', 'contact_id']);
        });

        Schema::create('marketing_campaign_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('marketing_contacts')->nullOnDelete();
            $table->string('email');
            $table->string('unsubscribe_token')->nullable();
            $table->json('contact_snapshot')->nullable();
            $table->string('tracking_token')->unique();
            $table->string('status')->default('queued')->index();
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->string('provider_message_id')->nullable()->index();
            $table->text('last_error')->nullable();
            $table->timestamp('queued_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->timestamps();
            $table->unique(['campaign_id', 'contact_id']);
            $table->index(['campaign_id', 'status']);
        });

        Schema::create('marketing_campaign_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('recipient_id')->constrained('marketing_campaign_recipients')->cascadeOnDelete();
            $table->string('provider_event_id')->nullable()->unique();
            $table->string('type')->index();
            $table->text('url')->nullable();
            $table->json('payload')->nullable();
            $table->timestamp('occurred_at')->index();
            $table->timestamps();
            $table->index(['campaign_id', 'type']);
        });

        Schema::create('marketing_suppressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->nullable()->constrained('marketing_contacts')->nullOnDelete();
            $table->string('email')->unique();
            $table->string('reason')->index();
            $table->string('source')->nullable();
            $table->timestamp('suppressed_at')->index();
            $table->timestamps();
        });

        Schema::create('marketing_send_quotas', function (Blueprint $table) {
            $table->date('send_date')->primary();
            $table->unsignedInteger('reserved_count')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_send_quotas');
        Schema::dropIfExists('marketing_suppressions');
        Schema::dropIfExists('marketing_campaign_events');
        Schema::dropIfExists('marketing_campaign_recipients');
        Schema::dropIfExists('marketing_segment_contacts');
        Schema::dropIfExists('marketing_import_errors');
        Schema::dropIfExists('marketing_import_batches');
        Schema::dropIfExists('marketing_contact_property_definitions');

        Schema::table('marketing_deliveries', function (Blueprint $table) {
            $table->dropColumn(['provider_message_id', 'attempt_count']);
        });

        Schema::table('marketing_campaigns', function (Blueprint $table) {
            $table->dropIndex(['scheduled_at']);
            $table->dropColumn([
                'subject',
                'preview_text',
                'from_name',
                'from_address',
                'reply_to',
                'cta_label',
                'cta_url',
                'html_snapshot',
                'layout',
                'secondary_html_snapshot',
                'content_width',
                'scheduled_at',
                'completed_at',
                'planned_count',
            ]);
        });

        Schema::table('marketing_channels', function (Blueprint $table) {
            $table->dropColumn(['reply_to', 'daily_limit', 'webhook_secret']);
        });

        Schema::table('marketing_templates', function (Blueprint $table) {
            $table->dropColumn([
                'preview_text',
                'cta_label',
                'cta_url',
                'layout',
                'secondary_html_body',
                'content_width',
            ]);
        });

        Schema::table('marketing_segments', function (Blueprint $table) {
            $table->dropColumn(['type', 'rules', 'description']);
        });

        Schema::table('marketing_contacts', function (Blueprint $table) {
            $table->dropIndex(['subscription_status']);
            $table->dropColumn([
                'first_name',
                'last_name',
                'company',
                'job_title',
                'industry',
                'location',
                'custom_properties',
                'subscription_status',
                'consented_at',
                'consent_source',
            ]);
        });
    }
};
