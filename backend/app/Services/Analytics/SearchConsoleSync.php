<?php

namespace App\Services\Analytics;

use App\Models\SearchConsoleStat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Copies Search Console data into `search_console_stats`. For each search type
 * (web, discover) and breakdown, it fetches the span and REPLACES those days —
 * so re-pulling the last few days (Google revises them for ~3 days) settles
 * them without duplicates. Run nightly by the scheduler; the first run imports
 * the 16 months Google still holds (`search-console:sync --from=…`).
 */
class SearchConsoleSync
{
    public const LAST_ERROR = 'search_console:last_error';

    public function __construct(private readonly SearchConsoleClient $client) {}

    /** @return array<string, int> rows written per "type:dimension" */
    public function run(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $written = [];

        try {
            foreach (SearchConsoleStat::DIMENSIONS as $type => $dimensions) {
                foreach ($dimensions as $dimension) {
                    $written["{$type}:{$dimension}"] = $this->copy($type, $dimension, $from, $to);
                }
            }
            Cache::forget(self::LAST_ERROR);
        } catch (Throwable $e) {
            Cache::forever(self::LAST_ERROR, ['message' => mb_substr($e->getMessage(), 0, 500), 'at' => now()->toIso8601String()]);
            throw $e;
        }

        return $written;
    }

    private function copy(string $type, string $dimension, CarbonImmutable $from, CarbonImmutable $to): int
    {
        $dims = $dimension === 'total' ? ['date'] : ['date', $dimension];
        $rows = $this->client->query($type, $from->toDateString(), $to->toDateString(), $dims);
        $now = now();

        $records = array_map(function (array $row) use ($type, $dimension, $now) {
            $key = $dimension === 'total' ? null : mb_substr((string) ($row['keys'][1] ?? ''), 0, 1000);
            $impressions = (int) round($row['impressions'] ?? 0);

            return [
                'date' => $row['keys'][0],
                'search_type' => $type,
                'dimension' => $dimension,
                'key' => $key,
                'key_hash' => sha1((string) $key),
                'clicks' => (int) round($row['clicks'] ?? 0),
                'impressions' => $impressions,
                'position_sum' => (float) ($row['position'] ?? 0) * $impressions,
                'synced_at' => $now,
            ];
        }, $rows);

        // Merge rows that land on one key — a page URL or query longer than the
        // 1,000 characters we keep could otherwise collide on the unique index.
        $merged = [];
        foreach ($records as $r) {
            $k = $r['date'].'|'.$r['key_hash'];
            if (isset($merged[$k])) {
                $merged[$k]['clicks'] += $r['clicks'];
                $merged[$k]['impressions'] += $r['impressions'];
                $merged[$k]['position_sum'] += $r['position_sum'];
            } else {
                $merged[$k] = $r;
            }
        }
        $records = array_values($merged);

        DB::transaction(function () use ($type, $dimension, $from, $to, $records) {
            SearchConsoleStat::where('search_type', $type)->where('dimension', $dimension)
                ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->delete();

            foreach (array_chunk($records, 500) as $chunk) {
                SearchConsoleStat::insert($chunk);
            }
        });

        return count($records);
    }
}
