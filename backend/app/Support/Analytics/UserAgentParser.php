<?php

namespace App\Support\Analytics;

/**
 * Reads a browser's user-agent string into the three things the analytics page
 * shows: device (mobile / tablet / desktop), browser and operating system.
 * Deliberately small: the browsers and systems people actually use, in-app
 * browsers that matter in Malaysia (Facebook, Instagram), and "Other" for the
 * rest. Order matters — Edge, Opera and Samsung Internet all say "Chrome" too.
 */
final class UserAgentParser
{
    /** @return array{device: string, browser: string, os: string} */
    public static function parse(?string $ua): array
    {
        $ua = (string) $ua;

        return [
            'device' => self::device($ua),
            'browser' => self::browser($ua),
            'os' => self::os($ua),
        ];
    }

    private static function device(string $ua): string
    {
        if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) || (preg_match('/Android/i', $ua) && ! preg_match('/Mobile/i', $ua))) {
            return 'tablet';
        }
        if (preg_match('/Mobi|iPhone|iPod|Android|Windows Phone/i', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }

    private static function browser(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/FBAN|FBAV|FB_IAB/', $ua) => 'Facebook app',
            (bool) preg_match('/Instagram/', $ua) => 'Instagram app',
            (bool) preg_match('/Edg(e|A|iOS)?\//', $ua) => 'Edge',
            (bool) preg_match('/OPR\/|Opera/', $ua) => 'Opera',
            (bool) preg_match('/SamsungBrowser/', $ua) => 'Samsung Internet',
            (bool) preg_match('/CriOS|Chrome\//', $ua) => 'Chrome',
            (bool) preg_match('/FxiOS|Firefox\//', $ua) => 'Firefox',
            (bool) preg_match('/Version\/[\d.]+.*Safari\//', $ua) => 'Safari',
            default => 'Other',
        };
    }

    private static function os(string $ua): string
    {
        return match (true) {
            (bool) preg_match('/iPad/', $ua) => 'iPadOS',
            (bool) preg_match('/iPhone|iPod/', $ua) => 'iOS',
            (bool) preg_match('/Android/', $ua) => 'Android',
            (bool) preg_match('/Windows/', $ua) => 'Windows',
            (bool) preg_match('/CrOS/', $ua) => 'ChromeOS',
            (bool) preg_match('/Macintosh|Mac OS X/', $ua) => 'macOS',
            (bool) preg_match('/Linux/', $ua) => 'Linux',
            default => 'Other',
        };
    }

    /**
     * The visitor's country from Cloudflare's CF-IPCountry header — a two-letter
     * code, or null for unknown ("XX"), Tor ("T1") or anything malformed.
     */
    public static function country(?string $header): ?string
    {
        $code = strtoupper(trim((string) $header));

        return preg_match('/^[A-Z]{2}$/', $code) && ! in_array($code, ['XX', 'T1'], true) ? $code : null;
    }
}
