<?php

namespace Tests\Unit\Analytics;

use App\Services\Analytics\MonthlyReport;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SourceClassifierTest extends TestCase
{
    /** @return array<string, array{?string, string, ?string}> */
    public static function referrers(): array
    {
        return [
            'none' => [null, 'direct', null],
            'our own site' => ['https://www.axelnovaventures.com/services', 'direct', null],
            'google' => ['https://www.google.com/', 'search', 'google.com'],
            'google malaysia' => ['https://www.google.com.my/', 'search', 'google.com.my'],
            'google app' => ['android-app://com.google.android.googlequicksearchbox/', 'search', 'com.google.android.googlequicksearchbox'],
            'gmail app is not search' => ['android-app://com.google.android.gm/', 'other', 'com.google.android.gm'],
            'bing' => ['https://www.bing.com/', 'search', 'bing.com'],
            'chatgpt' => ['https://chatgpt.com/', 'ai', 'chatgpt.com'],
            'gemini is ai, not google search' => ['https://gemini.google.com/app', 'ai', 'gemini.google.com'],
            'facebook mobile' => ['https://m.facebook.com/', 'social', 'facebook.com'],
            'facebook link shim' => ['https://l.facebook.com/l.php?u=x', 'social', 'facebook.com'],
            'reddit is not t.co' => ['https://www.reddit.com/r/malaysia', 'social', 'reddit.com'],
            'box.com is not x.com' => ['https://app.box.com/s/abc', 'other', 'app.box.com'],
            'another site' => ['https://trlabs.my/partners', 'other', 'trlabs.my'],
        ];
    }

    #[DataProvider('referrers')]
    public function test_it_groups_a_referrer(?string $referrer, string $group, ?string $host): void
    {
        $this->assertSame([$group, $host], MonthlyReport::classifySource($referrer, ['axelnovaventures.com']));
    }
}
