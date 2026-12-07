<?php

namespace Tests\Feature\Analytics;

use App\Models\PageView;
use App\Models\SearchConsoleStat;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * The month-by-month analytics report (docs/global/ANALYTICS.md): our visit
 * counter split into visits the AWStats way (30 minutes of silence ends one),
 * sources counted once per visit, and Google's figures alongside.
 */
class MonthlyReportTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1';

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 10:00:00');
        config(['services.frontend.public_url' => 'https://axelnovaventures.com']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): array
    {
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function pageView(string $ip, string $at, string $path = '/', ?string $referrer = null, array $extra = []): void
    {
        PageView::create($extra + [
            'path' => $path, 'ip_hash' => str_pad($ip, 64, '0'), 'user_agent' => 'x', 'referrer' => $referrer,
            'device' => 'desktop', 'browser' => 'Chrome', 'os' => 'macOS', 'viewed_at' => $at,
        ]);
    }

    public function test_views_split_into_visits_after_thirty_quiet_minutes(): void
    {
        // Visitor A: a 5-page Google visit (10 minutes), then back 2 hours later for one page.
        $this->pageView('a', '2026-12-01 09:00:00', '/', 'https://www.google.com/');
        $this->pageView('a', '2026-12-01 09:02:00', '/services', 'https://www.google.com/');
        $this->pageView('a', '2026-12-01 09:05:00', '/services/websites', 'https://www.google.com/');
        $this->pageView('a', '2026-12-01 09:08:00', '/work', 'https://www.google.com/');
        $this->pageView('a', '2026-12-01 09:10:00', '/quote', 'https://www.google.com/');
        $this->pageView('a', '2026-12-01 11:10:00', '/blog');
        // Visitor B: one page from Facebook on a phone, in Malaysia.
        $this->pageView('b', '2026-12-02 21:30:00', '/', 'https://m.facebook.com/', ['device' => 'mobile', 'browser' => 'Safari', 'os' => 'iOS', 'country' => 'MY']);
        // Last month — not in December's numbers.
        $this->pageView('c', '2026-11-30 23:00:00', '/');

        $res = $this->getJson('/api/v1/admin/analytics/report?month=2026-12', $this->admin())->assertOk();

        $res->assertJsonPath('summary', [
            'views' => 7, 'visitors' => 2, 'visits' => 3, 'pages_per_visit' => 2.3,
            // (600 + 0 + 0) seconds over 3 visits
            'avg_visit_seconds' => 200,
        ]);

        // Google sent ONE visit, not five views.
        $groups = collect($res->json('sources.groups'))->pluck('visits', 'key');
        $this->assertSame(['direct' => 1, 'search' => 1, 'ai' => 0, 'social' => 1, 'other' => 0], $groups->all());

        $pages = collect($res->json('pages'))->keyBy('path');
        $this->assertSame(['path' => '/', 'views' => 2, 'entries' => 2, 'exits' => 1], $pages['/']);
        $this->assertSame(1, $pages['/quote']['exits']);

        $durations = collect($res->json('durations'))->pluck('visits', 'label');
        $this->assertSame(2, $durations['0–30 s']);
        $this->assertSame(1, $durations['5–15 min']);

        $this->assertSame([['label' => 'Desktop', 'visits' => 2], ['label' => 'Mobile', 'visits' => 1]], $res->json('devices'));
        $this->assertSame('Malaysia', $res->json('countries.rows.0.label'));
        $this->assertSame(2, $res->json('countries.unknown'));
        $this->assertSame('2026-12-02', $res->json('countries.since'));
    }

    public function test_days_weekdays_and_hours_are_filled_through_today(): void
    {
        $this->pageView('a', '2026-12-01 09:00:00');
        $this->pageView('b', '2026-12-08 09:30:00');

        $res = $this->getJson('/api/v1/admin/analytics/report?month=2026-12', $this->admin())->assertOk();

        // 1 Dec … 15 Dec (today), zero-filled.
        $this->assertCount(15, $res->json('days'));
        $this->assertSame(['date' => '2026-12-01', 'views' => 1, 'visitors' => 1, 'visits' => 1], $res->json('days.0'));
        // Three Tuesdays so far (1st, 8th, today the 15th), two views → 0.7 a Tuesday.
        $tue = collect($res->json('weekdays'))->firstWhere('label', 'Tue');
        $this->assertSame(['label' => 'Tue', 'views' => 2, 'average' => 0.7], $tue);
        $this->assertSame(2, $res->json('hours.9.views'));
        $res->assertJsonPath('partial', true)->assertJsonPath('label', 'December 2026');
    }

    public function test_the_previous_month_comes_along_for_comparison(): void
    {
        $this->pageView('a', '2026-11-10 09:00:00');
        $this->pageView('b', '2026-11-11 09:00:00');
        $this->pageView('a', '2026-12-01 09:00:00');

        $this->getJson('/api/v1/admin/analytics/report?month=2026-12', $this->admin())
            ->assertJsonPath('summary.visitors', 1)
            ->assertJsonPath('previous.visitors', 2);
    }

    public function test_google_figures_are_summed_with_a_weighted_position(): void
    {
        foreach ([['2026-12-01', 10, 100, 5.0], ['2026-12-02', 30, 300, 15.0]] as [$date, $clicks, $impressions, $position]) {
            SearchConsoleStat::create([
                'date' => $date, 'search_type' => 'web', 'dimension' => 'total', 'key' => null, 'key_hash' => sha1(''),
                'clicks' => $clicks, 'impressions' => $impressions, 'position_sum' => $position * $impressions,
            ]);
        }

        $this->getJson('/api/v1/admin/analytics/report?month=2026-12', $this->admin())
            ->assertJsonPath('search.clicks', 40)
            ->assertJsonPath('search.impressions', 400)
            ->assertJsonPath('search.ctr', 10)
            // (5×100 + 15×300) / 400 = 12.5 — not the plain average of 10.
            ->assertJsonPath('search.position', 12.5)
            ->assertJsonPath('search.configured', false);
    }

    public function test_history_lists_twelve_months_oldest_first(): void
    {
        $this->pageView('a', '2026-12-01 09:00:00');
        $this->pageView('a', '2026-06-01 09:00:00');

        $months = $this->getJson('/api/v1/admin/analytics/history', $this->admin())->assertOk()->json('months');

        $this->assertCount(12, $months);
        $this->assertSame('2026-01', $months[0]['month']);
        $this->assertSame(['month' => '2026-12', 'label' => 'Dec 2026', 'views' => 1, 'visitors' => 1, 'visits' => 1, 'clicks' => 0, 'impressions' => 0], $months[11]);
        $this->assertSame(1, collect($months)->firstWhere('month', '2026-06')['views']);
    }

    public function test_the_month_list_starts_at_the_first_data(): void
    {
        $this->pageView('a', '2026-10-05 09:00:00');

        $this->getJson('/api/v1/admin/analytics/report', $this->admin())
            ->assertJsonPath('month', '2026-12')
            ->assertJsonPath('months', [
                ['month' => '2026-12', 'label' => 'December 2026'],
                ['month' => '2026-11', 'label' => 'November 2026'],
                ['month' => '2026-10', 'label' => 'October 2026'],
            ]);
    }

    public function test_a_future_or_malformed_month_is_refused(): void
    {
        $this->getJson('/api/v1/admin/analytics/report?month=2027-01', $this->admin())->assertUnprocessable();
        $this->getJson('/api/v1/admin/analytics/report?month=December', $this->admin())->assertUnprocessable();
    }

    public function test_it_is_founder_only(): void
    {
        $this->getJson('/api/v1/admin/analytics/report')->assertUnauthorized();

        $team = User::factory()->engineer()->create()->createToken('team-spa', ['workspace'])->plainTextToken;
        $this->getJson('/api/v1/admin/analytics/report', ['Authorization' => "Bearer {$team}"])->assertForbidden();
    }

    public function test_tracking_records_country_and_the_visitors_device(): void
    {
        $this->withHeaders(['User-Agent' => self::PHONE, 'CF-IPCountry' => 'MY'])
            // No referrer key at all — used to be a 500.
            ->postJson('/api/v1/track/page-view', ['path' => '/services'])
            ->assertNoContent();

        $view = PageView::sole();
        $this->assertSame(['MY', 'mobile', 'Safari', 'iOS'], [$view->country, $view->device, $view->browser, $view->os]);
    }
}
