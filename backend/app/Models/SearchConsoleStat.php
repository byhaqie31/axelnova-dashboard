<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One day of Search Console data for one breakdown — see the migration and SearchConsoleSync. */
class SearchConsoleStat extends Model
{
    public $timestamps = false;

    public const TYPES = ['web', 'discover'];

    /** Breakdowns copied per search type. Discover has no search words. */
    public const DIMENSIONS = [
        'web' => ['total', 'query', 'page', 'country', 'device'],
        'discover' => ['total', 'page', 'country', 'device'],
    ];

    protected $fillable = ['date', 'search_type', 'dimension', 'key', 'key_hash', 'clicks', 'impressions', 'position_sum', 'synced_at'];

    protected function casts(): array
    {
        return ['date' => 'date', 'synced_at' => 'datetime'];
    }
}
