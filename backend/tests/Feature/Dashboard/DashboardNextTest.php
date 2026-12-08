<?php

namespace Tests\Feature\Dashboard;

use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Models\EmailLog;
use App\Models\Feedback;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PricingConfig;
use App\Models\Quotation;
use App\Models\User;
use App\Services\Quoting\DocumentIssuer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * GET /api/v1/admin/dashboard/next — the dashboard's "What's next": everything
 * that needs the founder's hand, most urgent first, each linking to its record.
 * Plus the money figures the overview card reads from /dashboard/counts.
 */
class DashboardNextTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-07 10:00:00');
        PricingConfig::factory()->create([
            'config' => ['currency' => 'MYR', 'valid_for_days' => 30, 'rush_multiplier' => 1.20,
                'base_packages' => [], 'modifiers' => [], 'addons' => []],
        ]);
        $this->founder = User::factory()->founder()->create();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function admin(): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$this->founder->createToken('admin-spa', ['cockpit'])->plainTextToken];
    }

    private function invoiceDue(string $due, float $amount = 1300): Invoice
    {
        $invoice = DocumentIssuer::issueInvoice(Order::factory()->create(), ['amount' => $amount]);
        $invoice->forceFill(['due_at' => $due])->saveQuietly();

        return $invoice;
    }

    private function inquiry(array $attrs = []): Inquiry
    {
        return Inquiry::create($attrs + [
            'name' => 'Aisyah', 'email' => 'aisyah@example.com', 'message' => 'Hello.',
            'source' => 'web', 'status' => 'new', 'project_type' => 'Website',
        ]);
    }

    /** @return array<string, array<string, mixed>> items keyed by `key` */
    private function next(): array
    {
        $items = $this->getJson('/api/v1/admin/dashboard/next', $this->admin())->assertOk()->json('items');

        return collect($items)->keyBy('key')->all();
    }

    public function test_an_overdue_invoice_leads_with_what_is_left_to_pay(): void
    {
        $invoice = $this->invoiceDue('2026-12-03');

        $item = $this->next()["invoice-overdue-{$invoice->id}"];
        $this->assertSame('money', $item['group']);
        $this->assertSame('danger', $item['tone']);
        $this->assertSame('Overdue invoice', $item['kind']);
        $this->assertSame("{$invoice->invoice_number} · was due 3 Dec, 4 days ago", $item['detail']);
        $this->assertEquals(1300, $item['amount_myr']);
        $this->assertSame("/admin/invoices/{$invoice->id}", $item['url']);
    }

    public function test_an_invoice_due_this_week_is_a_warning_and_a_later_one_waits(): void
    {
        $soon = $this->invoiceDue('2026-12-10');
        $later = $this->invoiceDue('2026-12-30');

        $items = $this->next();
        $this->assertSame('warning', $items["invoice-due-{$soon->id}"]['tone']);
        $this->assertStringContainsString('due 10 Dec (in 3 days)', $items["invoice-due-{$soon->id}"]['detail']);
        $this->assertArrayNotHasKey("invoice-due-{$later->id}", $items);
    }

    public function test_inquiries_go_amber_once_unanswered_for_two_days(): void
    {
        $fresh = $this->inquiry();
        $old = $this->inquiry(['name' => 'Ben', 'company' => 'Ben Co']);
        $old->forceFill(['created_at' => now()->subDays(3)])->saveQuietly();
        $collab = $this->inquiry(['origin' => 'collaboration']);
        $this->inquiry(['status' => 'reviewing']);

        $items = $this->next();
        $this->assertSame('info', $items["inquiry-{$fresh->id}"]['tone']);
        $this->assertSame('Website · received today', $items["inquiry-{$fresh->id}"]['detail']);
        $this->assertSame('warning', $items["inquiry-{$old->id}"]['tone']);
        $this->assertSame('Ben · Ben Co', $items["inquiry-{$old->id}"]['title']);
        $this->assertSame('Collaboration lead', $items["inquiry-{$collab->id}"]['kind']);
        $this->assertSame("/admin/collaborations/enquiries/{$collab->id}", $items["inquiry-{$collab->id}"]['url']);
        $this->assertCount(3, array_filter(array_keys($items), fn ($k) => str_starts_with($k, 'inquiry-')));
    }

    public function test_quotes_awaiting_a_reply_surface_as_they_near_expiry(): void
    {
        $soon = Quotation::factory()->create(['status' => 'sent', 'expires_at' => '2026-12-10 23:59:59']);
        $lapsed = Quotation::factory()->create(['status' => 'sent', 'expires_at' => '2026-12-05 23:59:59']);
        $later = Quotation::factory()->create(['status' => 'sent', 'expires_at' => '2027-01-20 23:59:59']);

        $items = $this->next();
        $this->assertSame('warning', $items["quote-{$soon->id}"]['tone']);
        $this->assertStringContainsString('expires 10 Dec (in 3 days)', $items["quote-{$soon->id}"]['detail']);
        $this->assertSame('danger', $items["quote-{$lapsed->id}"]['tone']);
        $this->assertStringContainsString('expired 2 days ago, follow up or revise', $items["quote-{$lapsed->id}"]['detail']);
        $this->assertArrayNotHasKey("quote-{$later->id}", $items);
    }

    public function test_a_draft_left_alone_for_three_days_is_nudged(): void
    {
        $stale = Quotation::factory()->create(['status' => 'draft']);
        Quotation::whereKey($stale->id)->toBase()->update(['updated_at' => now()->subDays(5)]);
        $fresh = Quotation::factory()->create(['status' => 'draft']);

        $items = $this->next();
        $this->assertSame('Draft quotation', $items["draft-{$stale->id}"]['kind']);
        $this->assertStringContainsString('last edited 5 days ago', $items["draft-{$stale->id}"]['detail']);
        $this->assertArrayNotHasKey("draft-{$fresh->id}", $items);
    }

    public function test_deliveries_due_or_late_and_finished_work_drops_out(): void
    {
        $late = Order::factory()->create();
        $late->forceFill(['status' => 'in_progress', 'due_at' => '2026-12-01'])->saveQuietly();
        $soon = Order::factory()->create();
        $soon->forceFill(['status' => 'pending', 'due_at' => '2026-12-09'])->saveQuietly();
        $done = Order::factory()->create();
        $done->forceFill(['status' => 'completed', 'due_at' => '2026-12-01'])->saveQuietly();

        $items = $this->next();
        $this->assertSame(['danger', 'Delivery late'], [$items["delivery-{$late->id}"]['tone'], $items["delivery-{$late->id}"]['kind']]);
        $this->assertSame(['warning', 'Delivery due'], [$items["delivery-{$soon->id}"]['tone'], $items["delivery-{$soon->id}"]['kind']]);
        $this->assertArrayNotHasKey("delivery-{$done->id}", $items);
    }

    public function test_email_problems_are_one_item_pointing_at_the_emails_page(): void
    {
        foreach (['bounced', 'failed', 'delivered'] as $status) {
            EmailLog::create([
                'type' => 'invoice.sent', 'audience' => 'client', 'to_email' => 'c@example.com',
                'subject' => 'Invoice', 'status' => $status, 'status_changed_at' => now()->subDay(),
            ]);
        }

        $item = $this->next()['email-problems'];
        $this->assertSame('2 emails bounced or failed', $item['title']);
        $this->assertSame('/admin/emails?status=problems', $item['url']);
    }

    public function test_submitted_feedback_waits_for_review(): void
    {
        $submitted = Feedback::create([
            'reference_code' => 'AXNF-2026-0001', 'public_token' => str_repeat('a', 40),
            'name' => 'Hana', 'status' => 'pending', 'submitted_at' => now()->subDay(),
        ]);
        $requested = Feedback::create([
            'reference_code' => 'AXNF-2026-0002', 'public_token' => str_repeat('b', 40),
            'name' => 'Iman', 'status' => 'pending',
        ]);

        $items = $this->next();
        $this->assertSame('Hana', $items["feedback-{$submitted->id}"]['title']);
        $this->assertArrayNotHasKey("feedback-{$requested->id}", $items);
    }

    public function test_most_urgent_first_and_counted_by_group(): void
    {
        $this->inquiry();                     // sales · info
        $this->invoiceDue('2026-12-10');      // money · warning
        $overdue = $this->invoiceDue('2026-12-01'); // money · danger

        $res = $this->getJson('/api/v1/admin/dashboard/next', $this->admin())->assertOk();

        $this->assertSame(['danger', 'warning', 'info'], array_column($res->json('items'), 'tone'));
        $this->assertSame("invoice-overdue-{$overdue->id}", $res->json('items.0.key'));
        $res->assertJsonPath('counts', ['all' => 3, 'money' => 2, 'sales' => 1, 'other' => 0]);
    }

    public function test_the_overview_counts_carry_the_money_waiting(): void
    {
        $this->invoiceDue('2026-12-01', 500);  // overdue
        $this->invoiceDue('2026-12-20', 700);  // open, not yet due
        Quotation::factory()->create(['status' => 'sent', 'expires_at' => '2027-01-20']);
        Cache::forget(DashboardController::COUNTS_CACHE_KEY);

        $this->getJson('/api/v1/admin/dashboard/counts', $this->admin())
            ->assertOk()
            ->assertJsonPath('invoices_open', 2)
            ->assertJsonPath('invoices_overdue', 1)
            ->assertJsonPath('quotations_sent', 1)
            ->assertJsonPath('deferred_balance_myr', 0);

        $counts = $this->getJson('/api/v1/admin/dashboard/counts', $this->admin())->json();
        $this->assertEquals(1200, $counts['invoices_open_myr']);
        $this->assertEquals(500, $counts['invoices_overdue_myr']);
    }

    public function test_it_is_founder_only(): void
    {
        $this->getJson('/api/v1/admin/dashboard/next')->assertUnauthorized();

        $team = User::factory()->engineer()->create()->createToken('team-spa', ['workspace'])->plainTextToken;
        $this->getJson('/api/v1/admin/dashboard/next', ['Authorization' => "Bearer {$team}"])->assertForbidden();
    }
}
