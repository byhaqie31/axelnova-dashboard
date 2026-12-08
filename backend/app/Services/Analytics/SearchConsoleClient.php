<?php

namespace App\Services\Analytics;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Reads Google Search Console's Search Analytics API as a service account —
 * no login screen, no Google SDK. The service account signs a short JWT with
 * its private key, trades it for an access token (cached ~50 minutes), then
 * queries `searchAnalytics/query` page by page.
 *
 * Setup (docs/global/ANALYTICS.md): a Google Cloud service account with the
 * Search Console API enabled, added as a user on the property, its JSON key in
 * GOOGLE_SEARCH_CONSOLE_CREDENTIALS and the property in GOOGLE_SEARCH_CONSOLE_PROPERTY.
 */
class SearchConsoleClient
{
    private const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';

    private const API = 'https://searchconsole.googleapis.com/webmasters/v3/sites/';

    public static function configured(): bool
    {
        return filled(config('services.google_search_console.property'))
            && filled(config('services.google_search_console.credentials'));
    }

    /**
     * Every row for one date span and set of dimensions, across pages.
     *
     * @param  list<string>  $dimensions  e.g. ['date', 'query']
     * @return list<array{keys: list<string>, clicks: float, impressions: float, position: float}>
     */
    public function query(string $type, string $from, string $to, array $dimensions): array
    {
        $limit = (int) config('services.google_search_console.row_limit', 25000);
        $url = self::API.rawurlencode((string) config('services.google_search_console.property')).'/searchAnalytics/query';
        $rows = [];
        $start = 0;

        do {
            $response = Http::withToken($this->accessToken())->timeout(60)->post($url, [
                'startDate' => $from,
                'endDate' => $to,
                'dimensions' => $dimensions,
                'type' => $type,
                // Include the last few, still-changing days; the nightly re-pull settles them.
                'dataState' => 'all',
                'rowLimit' => $limit,
                'startRow' => $start,
            ]);

            if ($response->failed()) {
                throw new RuntimeException('Search Console answered '.$response->status().': '.mb_substr($response->body(), 0, 300));
            }

            $page = $response->json('rows') ?? [];
            array_push($rows, ...$page);
            $start += $limit;
        } while (count($page) === $limit);

        return $rows;
    }

    private function accessToken(): string
    {
        return Cache::remember('search_console:token', 50 * 60, function () {
            $key = $this->credentials();
            $tokenUri = $key['token_uri'] ?? 'https://oauth2.googleapis.com/token';

            $response = Http::asForm()->timeout(30)->post($tokenUri, [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $this->jwt($key, $tokenUri),
            ]);

            if ($response->failed() || ! $response->json('access_token')) {
                throw new RuntimeException('Google refused the service account sign-in ('.$response->status().'). Check the key and that the Search Console API is enabled.');
            }

            return (string) $response->json('access_token');
        });
    }

    /** @param  array<string, mixed>  $key */
    private function jwt(array $key, string $audience): string
    {
        $now = time();
        $encode = fn (array $part) => $this->base64Url((string) json_encode($part));
        $input = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
            'iss' => $key['client_email'],
            'scope' => self::SCOPE,
            'aud' => $audience,
            'iat' => $now,
            'exp' => $now + 3600,
        ]);

        $privateKey = openssl_pkey_get_private((string) $key['private_key']);
        if ($privateKey === false || ! openssl_sign($input, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('The Search Console key could not sign in: its private_key is unreadable.');
        }

        return $input.'.'.$this->base64Url($signature);
    }

    /**
     * The service account key: the JSON itself, base64 of it, or a file path.
     *
     * @return array<string, mixed>
     */
    private function credentials(): array
    {
        $raw = trim((string) config('services.google_search_console.credentials'));

        $json = match (true) {
            str_starts_with($raw, '{') => $raw,
            is_file($raw) => (string) file_get_contents($raw),
            default => (string) base64_decode($raw, true),
        };

        $key = json_decode($json, true);
        if (! is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
            throw new RuntimeException('GOOGLE_SEARCH_CONSOLE_CREDENTIALS is not a service account key (client_email / private_key missing).');
        }

        return $key;
    }

    private function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
