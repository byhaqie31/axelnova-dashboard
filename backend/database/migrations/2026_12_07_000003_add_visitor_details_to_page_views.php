<?php

use App\Support\Analytics\UserAgentParser;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Visitor details for the monthly analytics report (docs/global/ANALYTICS.md):
 * device / browser / os, read from the user agent when a view is recorded,
 * and country, from Cloudflare's CF-IPCountry header. Existing rows get
 * device / browser / os filled from the user agent they already store; their
 * country stays null (it was never captured).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('page_views', function (Blueprint $table) {
            $table->char('country', 2)->nullable()->after('referrer');
            $table->string('device', 10)->nullable()->after('country');
            $table->string('browser', 40)->nullable()->after('device');
            $table->string('os', 40)->nullable()->after('browser');
        });

        DB::table('page_views')->select(['id', 'user_agent'])->orderBy('id')
            ->chunkById(1000, function ($rows) {
                foreach ($rows as $row) {
                    DB::table('page_views')->where('id', $row->id)->update(UserAgentParser::parse($row->user_agent));
                }
            });
    }

    public function down(): void
    {
        Schema::table('page_views', function (Blueprint $table) {
            $table->dropColumn(['country', 'device', 'browser', 'os']);
        });
    }
};
