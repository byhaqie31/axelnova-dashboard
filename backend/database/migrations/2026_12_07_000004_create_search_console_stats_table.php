<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Our copy of Google Search Console's performance data (docs/global/ANALYTICS.md),
 * filled nightly by `search-console:sync`. One row per day × search type × one
 * breakdown: the day's `total`, or one `query` / `page` / `country` / `device`.
 * Google keeps 16 months; this keeps everything it has ever copied.
 *
 * `position_sum` is Google's average position × impressions, so averages over
 * any span stay correctly weighted: SUM(position_sum) / SUM(impressions).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('search_console_stats', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('search_type', 10);   // web | discover
            $table->string('dimension', 10);     // total | query | page | country | device
            $table->string('key', 1000)->nullable(); // the query, page URL, country code or device; null for total
            $table->char('key_hash', 40);        // sha1(key) — the unique index can't cover a long string
            $table->unsignedInteger('clicks')->default(0);
            $table->unsignedInteger('impressions')->default(0);
            $table->double('position_sum')->default(0);
            $table->timestamp('synced_at')->nullable();

            $table->unique(['date', 'search_type', 'dimension', 'key_hash'], 'sc_stats_unique');
            $table->index(['search_type', 'dimension', 'date'], 'sc_stats_lookup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_console_stats');
    }
};
