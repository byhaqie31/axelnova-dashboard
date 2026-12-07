<?php

namespace Tests\Feature\Mail;

use App\Mail\InvoiceMail;
use App\Mail\TeamWelcomeMail;
use App\Models\AccessToken;
use App\Models\EmailLog;
use App\Models\EmailLogBody;
use App\Models\Order;
use App\Models\User;
use App\Services\Auth\AccessLinks;
use App\Services\Quoting\DocumentIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The content of each email is saved as it leaves (EmailLogger::storeBody),
 * compressed, with one-time sign-in links removed and attachments listed by
 * name — and read back through GET /api/v1/admin/emails/{id}/content.
 */
class EmailContentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'array']);
    }

    /** @return array<string, string> */
    private function founder(): array
    {
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function lastSent(): Email
    {
        return app('mailer')->getSymfonyTransport()->messages()->last()->getOriginalMessage();
    }

    private function sendInvoice(): EmailLog
    {
        $invoice = DocumentIssuer::issueInvoice(Order::factory()->create(), ['amount' => 1300])->load('order.quotation');
        Mail::to('client@example.com')->send(new InvoiceMail($invoice, '%PDF-1.4 fake pdf bytes'));

        return EmailLog::sole();
    }

    public function test_a_sent_email_keeps_its_content_compressed(): void
    {
        $log = $this->sendInvoice();
        $body = $log->body;

        $this->assertNotNull($body);
        $this->assertSame((string) $this->lastSent()->getHtmlBody(), $body->html);
        $this->assertSame((string) $this->lastSent()->getTextBody(), $body->text);
        $this->assertFalse($body->redacted);

        // Stored deflated, not as readable HTML.
        $raw = DB::table('email_log_bodies')->where('id', $body->id)->value('html');
        $this->assertStringNotContainsString('<html', $raw);
        $this->assertLessThan(strlen($body->html), strlen($raw));
    }

    public function test_attachments_are_listed_not_stored(): void
    {
        $log = $this->sendInvoice();
        $number = $log->relatedRecord()->invoice_number;

        // assertEquals: a MySQL JSON column doesn't keep key order.
        $this->assertEquals(
            [['name' => "{$number}.pdf", 'type' => 'application/pdf', 'size' => strlen('%PDF-1.4 fake pdf bytes')]],
            $log->body->attachments,
        );
    }

    public function test_one_time_sign_in_links_are_removed_before_saving(): void
    {
        $user = User::factory()->engineer()->create();
        $url = app(AccessLinks::class)->issue($user, AccessToken::SETUP);
        $token = substr($url, strpos($url, 'token=') + 6);

        Mail::to($user->email)->send(new TeamWelcomeMail($user, $url));

        // The teammate's email still carries the working link…
        $this->assertStringContainsString($token, (string) $this->lastSent()->getHtmlBody());

        // …but the saved copy doesn't.
        $body = EmailLog::sole()->body;
        $this->assertTrue($body->redacted);
        $this->assertStringNotContainsString($token, $body->html);
        $this->assertStringNotContainsString($token, (string) $body->text);
        $this->assertStringContainsString('token=removed', $body->html);
    }

    public function test_the_admin_reads_the_saved_content(): void
    {
        $log = $this->sendInvoice();
        $headers = $this->founder();

        $this->getJson('/api/v1/admin/emails', $headers)->assertJsonPath('data.0.has_content', true);

        $this->getJson("/api/v1/admin/emails/{$log->id}/content", $headers)
            ->assertOk()
            ->assertJsonPath('data.id', $log->id)
            ->assertJsonPath('data.html', $log->body->html)
            ->assertJsonPath('data.text', $log->body->text)
            ->assertJsonPath('data.redacted', false)
            ->assertJsonCount(1, 'data.attachments');
    }

    public function test_an_email_sent_before_capture_has_only_its_record(): void
    {
        $log = EmailLog::create([
            'type' => 'invoice.sent', 'audience' => 'client', 'to_email' => 'client@example.com',
            'subject' => 'Invoice', 'route' => 'resend', 'status' => 'delivered', 'sent_at' => now()->subMonths(2),
        ]);
        $headers = $this->founder();

        $this->getJson('/api/v1/admin/emails', $headers)->assertJsonPath('data.0.has_content', false);
        $this->getJson("/api/v1/admin/emails/{$log->id}/content", $headers)
            ->assertNotFound()
            ->assertJsonPath('message', 'This email was sent before the dashboard started saving email content, so only its record is kept.');
    }

    public function test_failing_to_save_the_content_never_loses_the_log_row(): void
    {
        EmailLogBody::creating(fn () => throw new RuntimeException('disk full'));

        $log = $this->sendInvoice();

        $this->assertSame('sent', $log->status);
        $this->assertNull($log->body);
    }

    public function test_the_content_is_founder_only(): void
    {
        $log = $this->sendInvoice();

        $this->getJson("/api/v1/admin/emails/{$log->id}/content")->assertUnauthorized();

        $team = User::factory()->engineer()->create()->createToken('team-spa', ['workspace'])->plainTextToken;
        $this->getJson("/api/v1/admin/emails/{$log->id}/content", ['Authorization' => "Bearer {$team}"])->assertForbidden();
    }
}
