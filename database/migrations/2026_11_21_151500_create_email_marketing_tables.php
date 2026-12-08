<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('marketing_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('email')->unique();
            $table->string('name')->nullable();
            $table->json('tags')->nullable();
            $table->string('unsubscribe_token')->unique();
            $table->timestamp('unsubscribed_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('marketing_segments', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('tags')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('subject');
            $table->longText('html_body');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('marketing_channels', function (Blueprint $table) {
            $table->id();
            $table->string('name')->default('Primary SMTP');
            $table->string('host');
            $table->unsignedSmallInteger('port')->default(587);
            $table->string('encryption')->default('tls');
            $table->string('username')->nullable();
            $table->text('password')->nullable();
            $table->string('from_address');
            $table->string('from_name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('marketing_settings', function (Blueprint $table) {
            $table->id();
            $table->string('key')->unique();
            $table->json('value')->nullable();
            $table->timestamps();
        });
        DB::table('marketing_settings')->insert([
            'key' => 'allowed_roles',
            'value' => json_encode([]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('marketing_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->foreignId('segment_id')->constrained('marketing_segments')->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('marketing_templates')->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status')->default('draft')->index();
            $table->timestamp('started_at')->nullable();
            $table->timestamps();
        });

        Schema::create('marketing_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('marketing_campaigns')->cascadeOnDelete();
            $table->foreignId('contact_id')->constrained('marketing_contacts')->cascadeOnDelete();
            $table->string('status')->default('sending')->index();
            $table->timestamp('attempted_at')->nullable()->index();
            $table->timestamp('sent_at')->nullable();
            $table->text('error')->nullable();
            $table->timestamps();
            $table->index(['campaign_id', 'contact_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('marketing_deliveries');
        Schema::dropIfExists('marketing_campaigns');
        Schema::dropIfExists('marketing_settings');
        Schema::dropIfExists('marketing_channels');
        Schema::dropIfExists('marketing_templates');
        Schema::dropIfExists('marketing_segments');
        Schema::dropIfExists('marketing_contacts');
    }
};
