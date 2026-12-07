<?php

namespace Tests\Unit\Analytics;

use App\Support\Analytics\UserAgentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UserAgentParserTest extends TestCase
{
    /** @return array<string, array{string, string, string, string}> */
    public static function agents(): array
    {
        return [
            'iPhone Safari' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1', 'mobile', 'Safari', 'iOS'],
            'iPad Safari' => ['Mozilla/5.0 (iPad; CPU OS 17_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 Mobile/15E148 Safari/604.1', 'tablet', 'Safari', 'iPadOS'],
            'Android Chrome phone' => ['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36', 'mobile', 'Chrome', 'Android'],
            'Android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36', 'tablet', 'Chrome', 'Android'],
            'Samsung Internet' => ['Mozilla/5.0 (Linux; Android 14; SM-A546E) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36', 'mobile', 'Samsung Internet', 'Android'],
            'Windows Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36 Edg/131.0.0.0', 'desktop', 'Edge', 'Windows'],
            'Mac Chrome' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'desktop', 'Chrome', 'macOS'],
            'Mac Firefox' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 14.1; rv:133.0) Gecko/20100101 Firefox/133.0', 'desktop', 'Firefox', 'macOS'],
            'Facebook in-app' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [FBAN/FBIOS;FBAV/470.0]', 'mobile', 'Facebook app', 'iOS'],
            'ChromeOS' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36', 'desktop', 'Chrome', 'ChromeOS'],
            'nothing' => ['', 'desktop', 'Other', 'Other'],
        ];
    }

    #[DataProvider('agents')]
    public function test_it_reads_device_browser_and_system(string $ua, string $device, string $browser, string $os): void
    {
        $this->assertSame(['device' => $device, 'browser' => $browser, 'os' => $os], UserAgentParser::parse($ua));
    }

    public function test_country_takes_only_real_two_letter_codes(): void
    {
        $this->assertSame('MY', UserAgentParser::country('MY'));
        $this->assertSame('SG', UserAgentParser::country(' sg '));
        $this->assertNull(UserAgentParser::country('XX'));
        $this->assertNull(UserAgentParser::country('T1'));
        $this->assertNull(UserAgentParser::country('MYS'));
        $this->assertNull(UserAgentParser::country(null));
    }
}
