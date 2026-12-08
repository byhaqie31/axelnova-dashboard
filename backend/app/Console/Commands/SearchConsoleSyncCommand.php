<?php

namespace App\Console\Commands;

use App\Services\Analytics\SearchConsoleClient;
use App\Services\Analytics\SearchConsoleSync;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Throwable;

/**
 * Copy Google Search Console data into our database (docs/global/ANALYTICS.md).
 * Nightly (routes/console.php) it re-pulls the last 5 days, which Google keeps
 * revising. Once, after setup, import everything Google still holds:
 *   php artisan search-console:sync --from=2025-08-01
 */
class SearchConsoleSyncCommand extends Command
{
    protected $signature = 'search-console:sync
        {--days=5 : Re-pull this many days back from today}
        {--from= : Start date (Y-m-d) — for the first import}
        {--to= : End date (Y-m-d), default today}';

    protected $description = 'Copy Google Search Console performance data into search_console_stats';

    public function handle(SearchConsoleSync $sync): int
    {
        if (! SearchConsoleClient::configured()) {
            $this->info('Search Console is not connected yet (GOOGLE_SEARCH_CONSOLE_PROPERTY / _CREDENTIALS) — nothing to do.');

            return self::SUCCESS;
        }

        $to = $this->option('to') ? CarbonImmutable::parse($this->option('to')) : CarbonImmutable::today();
        $from = $this->option('from')
            ? CarbonImmutable::parse($this->option('from'))
            : $to->subDays(max(1, (int) $this->option('days')));

        // Google keeps 16 months; asking for more is refused.
        $earliest = CarbonImmutable::today()->subMonths(16)->addDay();
        if ($from->lt($earliest)) {
            $from = $earliest;
        }

        try {
            $written = $sync->run($from, $to);
        } catch (Throwable $e) {
            $this->error('Search Console sync failed: '.$e->getMessage());
            report($e);

            return self::FAILURE;
        }

        $this->info("Search Console {$from->toDateString()} → {$to->toDateString()}:");
        foreach ($written as $part => $count) {
            $this->line("  {$part}: {$count} rows");
        }

        return self::SUCCESS;
    }
}
