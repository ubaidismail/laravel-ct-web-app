<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('articles', 'slug')) {
            Schema::table('articles', function (Blueprint $table) {
                $table->string('slug')->nullable()->after('title');
            });
        }

        $usedSlugs = [];
        $rows = DB::table('articles')->orderBy('id')->get(['id', 'title', 'slug']);
        foreach ($rows as $row) {
            $base = Str::slug((string) ($row->slug ?: $row->title));
            if ($base === '') {
                $base = 'article-' . $row->id;
            }
            $candidate = $base;
            $suffix = 2;
            while (in_array($candidate, $usedSlugs, true)) {
                $candidate = $base . '-' . $suffix;
                $suffix++;
            }
            $usedSlugs[] = $candidate;

            DB::table('articles')
                ->where('id', $row->id)
                ->update(['slug' => $candidate]);
        }

        Schema::table('articles', function (Blueprint $table) {
            $table->string('slug')->nullable(false)->unique()->change();
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('articles', 'slug')) {
            Schema::table('articles', function (Blueprint $table) {
                $table->dropUnique(['slug']);
                $table->dropColumn('slug');
            });
        }
    }
};
