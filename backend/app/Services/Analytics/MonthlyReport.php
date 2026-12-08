<?php

namespace App\Services\Analytics;

use App\Models\EntityLike;
use App\Models\PageView;
use App\Models\Project;
use App\Models\SearchConsoleStat;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Locale;

/**
 * The month-by-month analytics report (docs/global/ANALYTICS.md) — the AWStats
 * shape, from two sources:
 *
 * - our visit counter (`page_views`): views, visitors, and — like AWStats —
 *   visits, made by splitting each visitor's views wherever 30 minutes pass
 *   with nothing. A visit gives the visit length, entry / exit pages, and
 *   counts where the visitor came from ONCE (the beacon repeats the landing
 *   referrer on every page of a visit, so counting views inflated it);
 * - Google Search Console (`search_console_stats`, synced nightly): clicks,
 *   impressions, CTR and weighted average position.
 *
 * The counter part of a month is cached (10 minutes for the current month, a
 * week for a finished one); the Search Console part is always read fresh,
 * because Google revises the last few days.
 */
class MonthlyReport
{
    /** 30 minutes with no page view ends a visit (AWStats' rule). */
    public const VISIT_GAP_SECONDS = 1800;

    public const TOP = 25;

    private const DURATION_BUCKETS = [
        [30, '0–30 s'],
        [120, '30 s–2 min'],
        [300, '2–5 min'],
        [900, '5–15 min'],
        [1800, '15–30 min'],
        [PHP_INT_MAX, '30 min +'],
    ];

    /** host fragment → group. AI before search: gemini.google.com is not Google search. */
    private const SOURCES = [
        'ai' => ['chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'gemini.google.com', 'copilot.microsoft.com', 'claude.ai', 'you.com', 'phind.com'],
        'search' => ['google.', 'googlequicksearchbox', 'bing.com', 'duckduckgo.com', 'yahoo.', 'yandex.', 'baidu.com', 'ecosia.org', 'search.brave.com', 'startpage.com', 'qwant.com', 'naver.com'],
        'social' => ['facebook.com', 'fb.com', 'fb.me', 'instagram.com', 'linkedin.com', 'lnkd.in', 't.co', 'x.com', 'twitter.com', 'threads.net', 'threads.com', 'tiktok.com', 'youtube.com', 'youtu.be', 'reddit.com', 'pinterest.', 'wa.me', 'whatsapp.com', 't.me', 'telegram.'],
    ];

    private const SOURCE_LABELS = [
        'direct' => 'Direct (typed, bookmarked or an app)',
        'search' => 'Search engines',
        'ai' => 'AI assistants',
        'social' => 'Social media',
        'other' => 'Other websites',
    ];

    /** @return list<array{month: string, label: string}> every month with data, newest first */
    public function months(): array
    {
        $first = collect([
            PageView::min('viewed_at'),
            SearchConsoleStat::min('date'),
        ])->filter()->map(fn ($d) => CarbonImmutable::parse($d))->min();

        $cursor = CarbonImmutable::now()->startOfMonth();
        $stop = ($first ?? $cursor)->startOfMonth();
        $months = [];
        while ($cursor->gte($stop)) {
            $months[] = ['month' => $cursor->format('Y-m'), 'label' => $cursor->format('F Y')];
            $cursor = $cursor->subMonth();
        }

        return $months;
    }

    /** @return array<string, mixed> */
    public function month(CarbonImmutable $month): array
    {
        $month = $month->startOfMonth();
        $current = $month->isSameMonth(CarbonImmutable::now());
        $counter = Cache::remember(
            "analytics:month:{$month->format('Y-m')}:v1",
            $current ? 600 : 7 * 86400,
            fn () => $this->counter($month),
        );
        $previous = Cache::remember(
            "analytics:month:{$month->subMonth()->format('Y-m')}:v1",
            7 * 86400,
            fn () => $this->counter($month->subMonth()),
        );

        return $counter + [
            'month' => $month->format('Y-m'),
            'label' => $month->format('F Y'),
            'partial' => $current,
            'previous' => $previous['summary'],
            'search' => $this->searchSummary($month) + ['previous' => $this->searchSummary($month->subMonth())],
            'liked_projects' => self::likedProjects(),
        ];
    }

    /** @return list<array<string, mixed>> the last `$count` months, oldest first */
    public function history(int $count = 12): array
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($count - 1);

        $search = SearchConsoleStat::where('search_type', 'web')->where('dimension', 'total')
            ->where('date', '>=', $start->toDateString())
            ->selectRaw("DATE_FORMAT(date, '%Y-%m') as ym, SUM(clicks) as clicks, SUM(impressions) as impressions")
            ->groupBy('ym')->get()->keyBy('ym');

        $rows = [];
        for ($i = 0; $i < $count; $i++) {
            $m = $start->addMonths($i);
            $key = $m->format('Y-m');
            $summary = Cache::remember(
                "analytics:month:{$key}:v1",
                $m->isSameMonth(CarbonImmutable::now()) ? 600 : 7 * 86400,
                fn () => $this->counter($m),
            )['summary'];

            $rows[] = [
                'month' => $key,
                'label' => $m->format('M Y'),
                'views' => $summary['views'],
                'visitors' => $summary['visitors'],
                'visits' => $summary['visits'],
                'clicks' => (int) ($search[$key]->clicks ?? 0),
                'impressions' => (int) ($search[$key]->impressions ?? 0),
            ];
        }

        return $rows;
    }

    /**
     * One Search Console breakdown for a month, top first.
     *
     * @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int, last_page: int}
     */
    public function search(CarbonImmutable $month, string $type, string $dimension, int $page, int $perPage = self::TOP): array
    {
        [$from, $to] = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];
        $base = SearchConsoleStat::where('search_type', $type)->where('dimension', $dimension)
            ->whereBetween('date', [$from, $to]);

        $total = (clone $base)->distinct()->count('key_hash');
        $rows = (clone $base)
            ->selectRaw('`key`, SUM(clicks) as clicks, SUM(impressions) as impressions, SUM(position_sum) as position_sum')
            ->groupBy('key_hash', 'key')
            ->orderByDesc('clicks')->orderByDesc('impressions')
            ->offset(($page - 1) * $perPage)->limit($perPage)
            ->get()
            ->map(fn ($r) => [
                'key' => $r->key,
                'label' => $dimension === 'country' ? self::countryName((string) $r->key) : $r->key,
                'clicks' => (int) $r->clicks,
                'impressions' => (int) $r->impressions,
                'ctr' => $r->impressions > 0 ? round($r->clicks / $r->impressions * 100, 1) : 0.0,
                'position' => $r->impressions > 0 ? round($r->position_sum / $r->impressions, 1) : null,
            ])->all();

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'last_page' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /** @return array{configured: bool, last_synced_at: ?string, latest_date: ?string, last_error: ?array} */
    public static function searchStatus(): array
    {
        return [
            'configured' => SearchConsoleClient::configured(),
            'last_synced_at' => SearchConsoleStat::max('synced_at') ? CarbonImmutable::parse(SearchConsoleStat::max('synced_at'))->toIso8601String() : null,
            'latest_date' => SearchConsoleStat::max('date') ? CarbonImmutable::parse(SearchConsoleStat::max('date'))->toDateString() : null,
            'last_error' => Cache::get(SearchConsoleSync::LAST_ERROR),
        ];
    }

    /** All-time most-liked projects (likes accumulate, so not month-bound). */
    public static function likedProjects(): array
    {
        $rows = EntityLike::where('entity_type', 'project')
            ->selectRaw('entity_id, COUNT(*) as c')
            ->groupBy('entity_id')
            ->orderByDesc('c')
            ->limit(8)
            ->get();

        if ($rows->isEmpty()) {
            return [];
        }

        $names = Project::whereIn('id', $rows->pluck('entity_id'))->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'id' => (int) $r->entity_id,
            'name' => $names[$r->entity_id] ?? "Project #{$r->entity_id}",
            'likes' => (int) $r->c,
        ])->values()->all();
    }

    public static function countryName(string $code): string
    {
        $name = class_exists(Locale::class) ? Locale::getDisplayRegion('-'.strtoupper($code), 'en') : '';

        return $name !== '' && strcasecmp($name, $code) !== 0 ? $name : strtoupper($code);
    }

    /** Which group a referrer belongs to, and its host. @return array{0: string, 1: ?string} */
    public static function classifySource(?string $referrer, array $ownHosts): array
    {
        $referrer = trim((string) $referrer);
        if ($referrer === '') {
            return ['direct', null];
        }

        $host = strtolower((string) (parse_url($referrer, PHP_URL_HOST) ?: ''));
        $host = preg_replace('/^(www|m|l|lm)\./', '', $host) ?? $host;
        if ($host === '' || in_array($host, $ownHosts, true)) {
            return ['direct', null];
        }
        // android-app://com.google.android.gm — an app id, not a website.
        $appId = str_starts_with($referrer, 'android-app://');

        foreach (self::SOURCES as $group => $fragments) {
            foreach ($fragments as $fragment) {
                if (self::hostMatches($host, $fragment, $appId)) {
                    return [$group, $host];
                }
            }
        }

        return ['other', $host];
    }

    /**
     * Whole-domain matching, so reddit.com never reads as t.co:
     * "google." = the brand on any TLD or subdomain; "bing.com" = that domain or a
     * subdomain of it; "googlequicksearchbox" = part of an Android app id.
     */
    private static function hostMatches(string $host, string $fragment, bool $appId): bool
    {
        if (! str_contains($fragment, '.')) {
            return str_contains($host, $fragment);
        }
        if ($appId) {
            return false;
        }
        if (str_ends_with($fragment, '.')) {
            return str_starts_with($host, $fragment) || str_contains($host, '.'.$fragment);
        }

        return $host === $fragment || str_ends_with($host, '.'.$fragment);
    }

    // ── Our visit counter ────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function counter(CarbonImmutable $month): array
    {
        $start = $month->startOfMonth();
        $end = $month->endOfMonth();
        $lastDay = $month->isSameMonth(CarbonImmutable::now()) ? CarbonImmutable::today() : $end->startOfDay();
        $ownHosts = $this->ownHosts();

        $views = 0;
        $visitors = [];
        $days = [];
        $hours = array_fill(0, 24, 0);
        $pages = [];
        $visits = [];

        $rows = PageView::query()
            ->whereBetween('viewed_at', [$start, $end])
            ->orderBy('ip_hash')->orderBy('viewed_at')->orderBy('id')
            ->select(['ip_hash', 'path', 'referrer', 'country', 'device', 'browser', 'os', 'viewed_at'])
            ->cursor();

        $visit = null;
        foreach ($rows as $row) {
            $at = CarbonImmutable::instance($row->viewed_at);
            $day = $at->toDateString();
            $views++;
            $visitors[$row->ip_hash] = true;
            $days[$day]['views'] = ($days[$day]['views'] ?? 0) + 1;
            $days[$day]['visitors'][$row->ip_hash] = true;
            $hours[(int) $at->format('G')]++;
            $pages[$row->path]['views'] = ($pages[$row->path]['views'] ?? 0) + 1;

            $continues = $visit !== null && $visit['ip'] === $row->ip_hash
                && $at->getTimestamp() - $visit['last'] <= self::VISIT_GAP_SECONDS;

            if ($continues) {
                $visit['last'] = $at->getTimestamp();
                $visit['exit'] = $row->path;
                $visit['pages']++;

                continue;
            }

            if ($visit !== null) {
                $visits[] = $visit;
            }
            [$group, $host] = self::classifySource($row->referrer, $ownHosts);
            $visit = [
                'ip' => $row->ip_hash, 'first' => $at->getTimestamp(), 'last' => $at->getTimestamp(), 'day' => $day,
                'entry' => $row->path, 'exit' => $row->path, 'pages' => 1, 'group' => $group, 'host' => $host,
                'country' => $row->country, 'device' => $row->device, 'browser' => $row->browser, 'os' => $row->os,
            ];
        }
        if ($visit !== null) {
            $visits[] = $visit;
        }

        return $this->summarise($start, $lastDay, $views, $visitors, $days, $hours, $pages, $visits);
    }

    /** @return array<string, mixed> */
    private function summarise(CarbonImmutable $start, CarbonImmutable $lastDay, int $views, array $visitors, array $days, array $hours, array $pages, array $visits): array
    {
        $visitCount = count($visits);
        $tally = fn (string $field, string $fallback = 'Unknown') => collect($visits)
            ->countBy(fn ($v) => $v[$field] ?: $fallback)
            ->sortDesc()->map(fn ($n, $label) => ['label' => (string) $label, 'visits' => $n])->values()->all();

        $durations = array_map(fn ($b) => ['label' => $b[1], 'visits' => 0], self::DURATION_BUCKETS);
        $visitsByDay = [];
        $totalSeconds = 0;
        foreach ($visits as $v) {
            $seconds = $v['last'] - $v['first'];
            $totalSeconds += $seconds;
            foreach (self::DURATION_BUCKETS as $i => [$limit]) {
                if ($seconds < $limit) {
                    $durations[$i]['visits']++;
                    break;
                }
            }
            $visitsByDay[$v['day']] = ($visitsByDay[$v['day']] ?? 0) + 1;
            $pages[$v['entry']]['entries'] = ($pages[$v['entry']]['entries'] ?? 0) + 1;
            $pages[$v['exit']]['exits'] = ($pages[$v['exit']]['exits'] ?? 0) + 1;
        }

        // Every day of the month up to today, zero-filled; weekday averages over those days.
        $daySeries = [];
        $weekdays = [];
        for ($d = $start; $d->lte($lastDay); $d = $d->addDay()) {
            $key = $d->toDateString();
            $daySeries[] = [
                'date' => $key,
                'views' => $days[$key]['views'] ?? 0,
                'visitors' => count($days[$key]['visitors'] ?? []),
                'visits' => $visitsByDay[$key] ?? 0,
            ];
            $w = (int) $d->format('N');
            $weekdays[$w]['days'] = ($weekdays[$w]['days'] ?? 0) + 1;
            $weekdays[$w]['views'] = ($weekdays[$w]['views'] ?? 0) + ($days[$key]['views'] ?? 0);
        }
        $weekdaySeries = [];
        foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $i => $label) {
            $w = $weekdays[$i + 1] ?? ['days' => 0, 'views' => 0];
            $weekdaySeries[] = ['label' => $label, 'views' => $w['views'], 'average' => $w['days'] ? round($w['views'] / $w['days'], 1) : 0];
        }

        $sourceGroups = collect($visits)->countBy('group');
        $sites = collect($visits)->whereNotNull('host')->countBy('host')->sortDesc()->take(15)
            ->map(fn ($n, $host) => ['host' => $host, 'group' => self::classifySource("https://{$host}", [])[0], 'visits' => $n])->values()->all();

        $countries = collect($visits)->whereNotNull('country')->countBy('country')->sortDesc()->take(self::TOP)
            ->map(fn ($n, $code) => ['code' => $code, 'label' => self::countryName((string) $code), 'visits' => $n])->values()->all();

        return [
            'summary' => [
                'views' => $views,
                'visitors' => count($visitors),
                'visits' => $visitCount,
                'pages_per_visit' => $visitCount ? round($views / $visitCount, 1) : 0,
                'avg_visit_seconds' => $visitCount ? (int) round($totalSeconds / $visitCount) : 0,
            ],
            'days' => $daySeries,
            'weekdays' => $weekdaySeries,
            'hours' => array_map(fn ($h, $n) => ['hour' => $h, 'views' => $n], array_keys($hours), $hours),
            'pages' => collect($pages)->map(fn ($p, $path) => [
                'path' => (string) $path, 'views' => $p['views'] ?? 0, 'entries' => $p['entries'] ?? 0, 'exits' => $p['exits'] ?? 0,
            ])->sortByDesc('views')->take(self::TOP)->values()->all(),
            'sources' => [
                'groups' => collect(self::SOURCE_LABELS)->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'visits' => (int) ($sourceGroups[$key] ?? 0)])->values()->all(),
                'sites' => $sites,
            ],
            'devices' => array_map(fn ($d) => ['label' => ucfirst($d['label']), 'visits' => $d['visits']], $tally('device')),
            'browsers' => $tally('browser'),
            'systems' => $tally('os'),
            'countries' => [
                'since' => ($since = PageView::whereNotNull('country')->min('viewed_at')) ? CarbonImmutable::parse($since)->toDateString() : null,
                'rows' => $countries,
                'unknown' => collect($visits)->whereNull('country')->count(),
            ],
            'durations' => $durations,
        ];
    }

    /** @return array{configured: bool, clicks: int, impressions: int, ctr: float, position: ?float} */
    private function searchSummary(CarbonImmutable $month): array
    {
        $row = SearchConsoleStat::where('search_type', 'web')->where('dimension', 'total')
            ->whereBetween('date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->selectRaw('COALESCE(SUM(clicks), 0) as clicks, COALESCE(SUM(impressions), 0) as impressions, COALESCE(SUM(position_sum), 0) as position_sum')
            ->first();

        $clicks = (int) $row->clicks;
        $impressions = (int) $row->impressions;

        return [
            'configured' => SearchConsoleClient::configured(),
            'clicks' => $clicks,
            'impressions' => $impressions,
            'ctr' => $impressions > 0 ? round($clicks / $impressions * 100, 1) : 0.0,
            'position' => $impressions > 0 ? round($row->position_sum / $impressions, 1) : null,
        ];
    }

    /** @return list<string> our own hosts — a referrer from these is not a source */
    private function ownHosts(): array
    {
        return collect([config('services.frontend.public_url'), config('services.frontend.url'), config('app.url')])
            ->filter()
            ->map(fn ($url) => preg_replace('/^www\./', '', strtolower((string) parse_url((string) $url, PHP_URL_HOST))))
            ->filter()->unique()->values()->all();
    }
}
