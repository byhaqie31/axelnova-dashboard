<?php

namespace Tests\Unit\Mail;

use App\Services\Mail\EmailBodyRedactor;
use PHPUnit\Framework\TestCase;

class EmailBodyRedactorTest extends TestCase
{
    public function test_it_removes_a_token_query_parameter(): void
    {
        [$clean, $removed] = EmailBodyRedactor::scrub('<a href="https://axelnovaventures.com/team/set-password?token=Ab12Cd34">Set up</a> or paste https://axelnovaventures.com/team/set-password?token=Ab12Cd34');

        $this->assertTrue($removed);
        $this->assertStringNotContainsString('Ab12Cd34', $clean);
        $this->assertSame(2, substr_count($clean, '?token=removed'));
    }

    public function test_it_handles_an_html_escaped_ampersand(): void
    {
        [$clean, $removed] = EmailBodyRedactor::scrub('https://x.test/reset?lang=en&amp;token=Secret99&amp;a=1');

        $this->assertTrue($removed);
        $this->assertSame('https://x.test/reset?lang=en&amp;token=removed&amp;a=1', $clean);
    }

    public function test_it_keeps_client_document_and_feedback_links(): void
    {
        $content = 'https://axelnovaventures.com/documents/9f8e7d/pdf and https://axelnovaventures.com/feedback/abc123';

        $this->assertSame([$content, false], EmailBodyRedactor::scrub($content));
    }

    public function test_empty_content_passes_through(): void
    {
        $this->assertSame([null, false], EmailBodyRedactor::scrub(null));
        $this->assertSame(['', false], EmailBodyRedactor::scrub(''));
    }
}
