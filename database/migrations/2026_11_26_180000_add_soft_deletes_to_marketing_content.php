<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('marketing_templates', function (Blueprint $table): void {
            $table->softDeletes();
        });

        Schema::table('marketing_segments', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('marketing_templates', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });

        Schema::table('marketing_segments', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
