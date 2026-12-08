<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_channels', function (Blueprint $table): void {
            $table->longText('email_signature')->nullable();
        });

        Schema::table('marketing_campaigns', function (Blueprint $table): void {
            $table->longText('signature_html_snapshot')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_channels', function (Blueprint $table): void {
            $table->dropColumn('email_signature');
        });
        Schema::table('marketing_campaigns', function (Blueprint $table): void {
            $table->dropColumn('signature_html_snapshot');
        });
    }
};
