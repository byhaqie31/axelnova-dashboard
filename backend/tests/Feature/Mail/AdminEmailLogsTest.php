<?php

namespace Tests\Feature\Mail;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * GET /api/v1/admin/emails — the per-record "Emails" panel's feed (spec §5.9):
 * filter by a record (related_type + related_id) or by an address, newest
 * first, 25 a page, founder-only. With neither it is the /admin/emails page:
 * every email ever sent, narrowed by status / route / audience / search.
 */
class AdminEmailLogsTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, string> */
    private function founder(): array
    {
        $token = User::factory()->founder()->create()->createToken('admin-spa', ['cockpit'])->plainTextToken;

        return ['Authorization' => "Bearer {$token}"];
    }

    private function log(array $attrs = []): EmailLog
    {
        return EmailLog::create($attrs + [
            'type' => 'invoice.sent', 'audience' => 'client', 'related_type' => 'invoice', 'related_id' => 7,
            'to_email' => 'client@example.com', 'subject' => 'Invoice', 'route' => 'resend', 'status' => 'sent',
            'sent_at' => now(), 'status_changed_at' => now(),
        ]);
    }

    public function test_it_lists_a_records_emails_newest_first(): void
    {
        $older = $this->log(['sent_at' => now()->subDay()]);
        $newer = $this->log(['status' => 'bounced', 'status_detail' => 'mailbox does not exist', 'provider_id' => 're_123']);
        $this->log(['related_id' => 8]);

        $res = $this->getJson('/api/v1/admin/emails?related_type=invoice&related_id=7', $this->founder())->assertOk();

        $this->assertSame([$newer->id, $older->id], array_column($res->json('data'), 'id'));
        $res->assertJsonPath('data.0.type_label', 'Invoice')
            ->assertJsonPath('data.0.status', 'bounced')
            ->assertJsonPath('data.0.status_label', 'Bounced')
            ->assertJsonPath('data.0.status_detail', 'mailbox does not exist')
            ->assertJsonPath('data.0.route', 'resend')
            ->assertJsonPath('data.0.resend_url', 'https://resend.com/emails/re_123')
            ->assertJsonPath('data.0.triggered_by', null)
            ->assertJsonPath('data.1.resend_url', null);
    }

    public function test_it_counts_problems_across_every_page(): void
    {
        $this->log(['status' => 'bounced']);
        $this->log(['status' => 'complained']);
        $this->log(['status' => 'failed', 'sent_at' => now()->subYear(), 'created_at' => now()->subYear()]);
        $this->log(['status' => 'bounced', 'related_id' => 8]);
        foreach (range(1, 25) as $i) {
            $this->log(['status' => 'delivered']);
        }

        // The oldest failure is off the first page, but the sidebar card still warns about it.
        $this->getJson('/api/v1/admin/emails?related_type=invoice&related_id=7', $this->founder())
            ->assertOk()
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 28)
            ->assertJsonPath('meta.problems', 3);
    }

    public function test_only_resend_routed_rows_link_to_resend(): void
    {
        $this->log(['route' => 'hostinger', 'provider_id' => 'queued']);

        $this->getJson('/api/v1/admin/emails?related_type=invoice&related_id=7', $this->founder())
            ->assertJsonPath('data.0.resend_url', null);
    }

    public function test_it_lists_everything_sent_to_an_address(): void
    {
        $this->log(['to_email' => 'aisyah@example.com', 'related_type' => 'quotation', 'related_id' => 1, 'type' => 'quotation.sent']);
        $this->log(['to_email' => 'aisyah@example.com']);
        $this->log(['to_email' => 'someone@example.com']);

        $this->getJson('/api/v1/admin/emails?email=aisyah@example.com', $this->founder())
            ->assertOk()
            ->assertJsonCount(2, 'data');
    }

    public function test_it_names_who_triggered_the_send(): void
    {
        $user = User::factory()->founder()->create(['name' => 'Qie']);
        $this->log(['triggered_by' => $user->id]);

        $this->getJson('/api/v1/admin/emails?related_type=invoice&related_id=7', $this->founder())
            ->assertJsonPath('data.0.triggered_by.name', 'Qie');
    }

    public function test_it_pages_by_25(): void
    {
        foreach (range(1, 27) as $i) {
            $this->log();
        }

        $this->getJson('/api/v1/admin/emails?related_type=invoice&related_id=7', $this->founder())
            ->assertJsonCount(25, 'data')
            ->assertJsonPath('meta.total', 27);
    }

    public function test_without_a_record_or_address_it_lists_every_email(): void
    {
        $first = $this->log(['created_at' => now()->subMonths(3), 'sent_at' => now()->subMonths(3)]);
        $this->log(['related_type' => 'quotation', 'related_id' => 1, 'to_email' => 'other@example.com']);
        $this->log(['related_type' => null, 'related_id' => null, 'audience' => 'admin', 'to_email' => 'owner@example.com']);

        $res = $this->getJson('/api/v1/admin/emails', $this->founder())
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.first_sent_at', $first->created_at->toIso8601String());

        // The last-created row is first; it has no record to link to.
        $res->assertJsonPath('data.0.related', null)
            ->assertJsonPath('data.1.related', ['type' => 'quotation', 'id' => 1]);
    }

    public function test_it_rejects_an_unknown_record_type_or_filter(): void
    {
        $this->getJson('/api/v1/admin/emails?related_type=spaceship&related_id=1', $this->founder())->assertUnprocessable();
        $this->getJson('/api/v1/admin/emails?related_type=invoice', $this->founder())->assertUnprocessable();
        $this->getJson('/api/v1/admin/emails?status=lost', $this->founder())->assertUnprocessable();
        $this->getJson('/api/v1/admin/emails?route=gmail', $this->founder())->assertUnprocessable();
    }

    public function test_it_filters_by_status_route_audience_and_search(): void
    {
        $this->log(['status' => 'delivered', 'subject' => 'Invoice AXNI-2026-0014']);
        $this->log(['status' => 'bounced', 'route' => 'hostinger', 'to_name' => 'Aisyah']);
        $this->log(['status' => 'failed', 'route' => null, 'audience' => 'team', 'to_email' => 'ali@example.com']);
        $this->log(['status' => 'complained', 'audience' => 'partner']);

        $count = fn (string $query) => count($this->getJson("/api/v1/admin/emails?{$query}", $this->founder())->assertOk()->json('data'));

        $this->assertSame(1, $count('status=delivered'));
        $this->assertSame(3, $count('status=problems'));
        $this->assertSame(1, $count('route=hostinger'));
        $this->assertSame(1, $count('audience=team'));
        $this->assertSame(1, $count('search=AXNI-2026'));
        $this->assertSame(1, $count('search=aisyah'));
        $this->assertSame(1, $count('search=ali@'));
        // LIKE wildcards are matched literally, not as "anything".
        $this->assertSame(0, $count('search=%25'));
    }

    public function test_route_split_and_problems_ignore_the_status_pill(): void
    {
        $this->log(['status' => 'delivered']);
        $this->log(['status' => 'delivered']);
        $this->log(['status' => 'bounced', 'route' => 'hostinger']);
        $this->log(['status' => 'failed', 'route' => null]);

        $this->getJson('/api/v1/admin/emails?status=delivered', $this->founder())
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.routes', ['resend' => 2, 'hostinger' => 1])
            ->assertJsonPath('meta.problems', 2);
    }

    public function test_it_stops_linking_to_resend_once_resend_has_dropped_the_email(): void
    {
        $this->log(['provider_id' => 're_old', 'sent_at' => now()->subDays(31), 'created_at' => now()->subDays(31)]);
        $this->log(['provider_id' => 're_new', 'sent_at' => now()->subDays(29), 'created_at' => now()->subDays(29)]);

        $this->getJson('/api/v1/admin/emails', $this->founder())
            ->assertJsonPath('data.0.resend_url', 'https://resend.com/emails/re_new')
            ->assertJsonPath('data.1.resend_url', null);
    }

    public function test_it_is_founder_only(): void
    {
        $this->getJson('/api/v1/admin/emails?email=a@example.com')->assertUnauthorized();

        $team = User::factory()->engineer()->create()->createToken('team-spa', ['workspace'])->plainTextToken;
        $this->getJson('/api/v1/admin/emails?email=a@example.com', ['Authorization' => "Bearer {$team}"])->assertForbidden();
    }
}
