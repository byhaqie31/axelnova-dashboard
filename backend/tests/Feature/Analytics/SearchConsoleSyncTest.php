<?php

namespace Tests\Feature\Analytics;

use App\Models\SearchConsoleStat;
use App\Models\User;
use App\Services\Analytics\SearchConsoleSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Google Search Console → search_console_stats (docs/global/ANALYTICS.md): a
 * service-account sign-in (a signed JWT traded for a token), every breakdown
 * copied per search type, days REPLACED on a re-pull, and the admin's search
 * breakdowns read from our copy.
 */
class SearchConsoleSyncTest extends TestCase
{
    use RefreshDatabase;

    private string $publicKey;

    /** @var list<array<string, mixed>> */
    private array $queries = [];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-15 06:00:00');

        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkey_export($key, $privatePem);
        $this->publicKey = openssl_pkey_get_details($key)['key'];

        config([
            'services.google_search_console.property' => 'sc-domain:axelnovaventures.com',
            'services.google_search_console.credentials' => base64_encode(json_encode([
                'type' => 'service_account',
                'client_email' => 'reader@axelnova-analytics.iam.gserviceaccount.com',
                'private_key' => $privatePem,
                'token_uri' => 'https://oauth2.googleapis.com/token',
            ])),
        ]);
        Cache::forget('search_console:token');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** Fake Google: a token, then rows per dimension (one day, a couple of keys). */
    private function fakeGoogle(?callable $rows = null): void
    {
        $rows ??= function (array $body): array {
            $dimension = $body['dimensions'][1] ?? 'total';
            $keys = match ($dimension) {
                'query' => ['aircond service', 'axel nova'],
                'page' => ['https://axelnovaventures.com/', 'https://axelnovaventures.com/blog/x'],
                'country' => ['mys', 'sgp'],
                'device' => ['MOBILE', 'DESKTOP'],
                default => [null],
            };

            return array_map(fn ($k) => [
                'keys' => array_values(array_filter(['2026-12-12', $k])),
                'clicks' => 3, 'impressions' => 40, 'ctr' => 0.075, 'position' => 8.5,
            ], $keys);
        };

        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'searchconsole.googleapis.com/*' => function (Request $request) use ($rows) {
                $this->queries[] = $request->data();

                return Http::response(['rows' => $rows($request->data())]);
            },
        ]);
    }

    public function test_it_signs_in_as_the_service_account(): void
    {
        $this->fakeGoogle();
        $this->artisan('search-console:sync')->assertSuccessful();

        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://oauth2.googleapis.com/token') {
                return false;
            }
            [$head, $claims, $sig] = explode('.', $request['assertion']);
            $decode = fn (string $part) => base64_decode(strtr($part, '-_', '+/'));
            $payload = json_decode($decode($claims), true);

            return $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && openssl_verify("{$head}.{$claims}", $decode($sig), $this->publicKey, OPENSSL_ALGO_SHA256) === 1
                && $payload['iss'] === 'reader@axelnova-analytics.iam.gserviceaccount.com'
                && $payload['scope'] === 'https://www.googleapis.com/auth/webmasters.readonly'
                && $payload['aud'] === 'https://oauth2.googleapis.com/token';
        });
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://searchconsole.googleapis.com/webmasters/v3/sites/sc-domain%3Aaxelnovaventures.com/searchAnalytics/query')
            && $r->hasHeader('Authorization', 'Bearer ya29.test'));
    }

    public function test_it_copies_every_breakdown_for_web_and_discover(): void
    {
        $this->fakeGoogle();
        $this->artisan('search-console:sync')->assertSuccessful();

        // web: total + query + page + country + device; discover: no query.
        $this->assertSame(9, count($this->queries));
        $this->assertSame(['date', 'query'], $this->queries[1]['dimensions']);
        $this->assertSame('all', $this->queries[0]['dataState']);
        $this->assertSame('2026-12-10', $this->queries[0]['startDate']);
        $this->assertSame(0, SearchConsoleStat::where('search_type', 'discover')->where('dimension', 'query')->count());

        $row = SearchConsoleStat::where('search_type', 'web')->where('dimension', 'query')->where('key', 'aircond service')->sole();
        $this->assertSame(['2026-12-12', 3, 40], [$row->date->toDateString(), $row->clicks, $row->impressions]);
        $this->assertEquals(340, $row->position_sum); // 8.5 × 40
        $this->assertNotNull($row->synced_at);
    }

    public function test_it_reads_every_page_of_a_big_answer(): void
    {
        config(['services.google_search_console.row_limit' => 2]);
        $this->fakeGoogle(fn (array $body) => ($body['dimensions'][1] ?? null) !== 'query' ? [] : match ($body['startRow']) {
            0 => [
                ['keys' => ['2026-12-12', 'q1'], 'clicks' => 1, 'impressions' => 10, 'position' => 2],
                ['keys' => ['2026-12-12', 'q2'], 'clicks' => 1, 'impressions' => 10, 'position' => 2],
            ],
            2 => [['keys' => ['2026-12-12', 'q3'], 'clicks' => 1, 'impressions' => 10, 'position' => 2]],
            default => [],
        });

        app(SearchConsoleSync::class)->run(Carbon::parse('2026-12-10')->toImmutable(), Carbon::parse('2026-12-15')->toImmutable());

        $this->assertSame(3, SearchConsoleStat::where('search_type', 'web')->where('dimension', 'query')->count());
    }

    public function test_rows_that_land_on_one_key_are_merged(): void
    {
        $long = str_repeat('a', 1000);
        $this->fakeGoogle(fn (array $body) => ($body['dimensions'][1] ?? null) !== 'page' ? [] : [
            ['keys' => ['2026-12-12', "https://x.my/{$long}1"], 'clicks' => 1, 'impressions' => 10, 'position' => 2],
            ['keys' => ['2026-12-12', "https://x.my/{$long}2"], 'clicks' => 2, 'impressions' => 10, 'position' => 4],
        ]);

        app(SearchConsoleSync::class)->run(Carbon::parse('2026-12-10')->toImmutable(), Carbon::parse('2026-12-15')->toImmutable());

        $row = SearchConsoleStat::where('search_type', 'web')->where('dimension', 'page')->sole();
        $this->assertSame([3, 20], [$row->clicks, $row->impressions]);
        $this->assertEquals(60, $row->position_sum);
    }

    public function test_a_re_pull_replaces_its_days_and_keeps_the_rest(): void
    {
        SearchConsoleStat::create([
            'date' => '2026-12-12', 'search_type' => 'web', 'dimension' => 'query', 'key' => 'stale guess',
            'key_hash' => sha1('stale guess'), 'clicks' => 99, 'impressions' => 99, 'position_sum' => 99,
        ]);
        SearchConsoleStat::create([
            'date' => '2026-11-01', 'search_type' => 'web', 'dimension' => 'query', 'key' => 'old month',
            'key_hash' => sha1('old month'), 'clicks' => 5, 'impressions' => 50, 'position_sum' => 250,
        ]);
        $this->fakeGoogle();

        $this->artisan('search-console:sync')->assertSuccessful();

        $this->assertNull(SearchConsoleStat::where('key', 'stale guess')->first());
        $this->assertNotNull(SearchConsoleStat::where('key', 'old month')->first());
    }

    public function test_without_a_key_it_does_nothing_and_says_so(): void
    {
        config(['services.google_search_console.credentials' => null]);
        Http::fake();

        $this->artisan('search-console:sync')
            ->expectsOutputToContain('not connected yet')
            ->assertSuccessful();
        Http::assertNothingSent();
    }

    public function test_a_refusal_fails_the_run_and_is_shown_to_the_admin(): void
    {
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test']),
            'searchconsole.googleapis.com/*' => Http::response(['error' => ['message' => 'User does not have sufficient permission']], 403),
        ]);

        $this->artisan('search-console:sync')->assertFailed();

        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;
        $status = $this->getJson('/api/v1/admin/analytics/search', ['Authorization' => "Bearer {$token}"])->json('status');
        $this->assertTrue($status['configured']);
        $this->assertStringContainsString('403', $status['last_error']['message']);
    }

    public function test_the_admin_reads_a_breakdown_for_a_month(): void
    {
        foreach ([
            ['2026-12-01', 'query', 'aircond service', 4, 100, 6.0],
            ['2026-12-02', 'query', 'aircond service', 6, 100, 10.0],
            ['2026-12-02', 'query', 'axel nova', 9, 20, 1.0],
            ['2026-11-30', 'query', 'aircond service', 50, 500, 3.0], // last month
            ['2026-12-02', 'country', 'mys', 15, 200, 7.0],
        ] as [$date, $dimension, $key, $clicks, $impressions, $position]) {
            SearchConsoleStat::create([
                'date' => $date, 'search_type' => 'web', 'dimension' => $dimension, 'key' => $key, 'key_hash' => sha1($key),
                'clicks' => $clicks, 'impressions' => $impressions, 'position_sum' => $position * $impressions,
            ]);
        }
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;
        $headers = ['Authorization' => "Bearer {$token}"];

        $res = $this->getJson('/api/v1/admin/analytics/search?month=2026-12&type=web&dimension=query', $headers)->assertOk();
        $this->assertSame([
            ['key' => 'aircond service', 'label' => 'aircond service', 'clicks' => 10, 'impressions' => 200, 'ctr' => 5, 'position' => 8],
            ['key' => 'axel nova', 'label' => 'axel nova', 'clicks' => 9, 'impressions' => 20, 'ctr' => 45, 'position' => 1],
        ], $res->json('rows'));
        $res->assertJsonPath('total', 2)->assertJsonPath('last_page', 1);

        $this->getJson('/api/v1/admin/analytics/search?month=2026-12&dimension=country', $headers)
            ->assertJsonPath('rows.0.label', 'Malaysia');

        // Discover has no search words.
        $this->getJson('/api/v1/admin/analytics/search?type=discover&dimension=query', $headers)->assertUnprocessable();
    }
}
