<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('marketing_channels', 'email_signature')) {
            Schema::table('marketing_channels', function (Blueprint $table): void {
                $table->longText('email_signature')->nullable();
            });
        }

        if (Schema::hasColumn('marketing_templates', 'signature_html_body')) {
            $savedSignature = DB::table('marketing_templates')
                ->whereNotNull('signature_html_body')
                ->where('signature_html_body', '!=', '')
                ->orderByDesc('updated_at')
                ->value('signature_html_body');
            $channel = DB::table('marketing_channels')->where('is_active', true)->first();
            if ($savedSignature && $channel && ! $channel->email_signature) {
                DB::table('marketing_channels')->where('id', $channel->id)->update([
                    'email_signature' => $savedSignature,
                ]);
            }

            Schema::table('marketing_templates', function (Blueprint $table): void {
                $table->dropColumn('signature_html_body');
            });
        }

        if (! Schema::hasColumn('marketing_campaigns', 'direct_recipients')) {
            Schema::table('marketing_campaigns', function (Blueprint $table): void {
                $table->json('direct_recipients')->nullable();
            });
        }

        Schema::table('marketing_campaigns', function (Blueprint $table): void {
            $table->foreignId('segment_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_campaigns', function (Blueprint $table): void {
            $table->dropColumn('direct_recipients');
        });
    }
};
