<?php

namespace Tests\Feature\Orders;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PricingConfig;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The deferred balance phase (docs/global/PAYMENTS-LEDGER.md § Deferred balance),
 * pinned by the deal that needed it — YooLead.my (proposal AXN-2026-019): a
 * RM 10,000 build billed 5/5/5/5/80, four RM 500 phases (signing, M2, M4, live)
 * and an RM 8,000 deferred balance "Baki tertunda, dibayar daripada 30%
 * keuntungan bersih" paid off in any amounts. The dashboard never computes the
 * profit share — it holds the balance, takes payments, and shows what's left.
 */
class DeferredBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    private const DEFERRED_LABEL = 'Baki tertunda, dibayar daripada 30% keuntungan bersih';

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

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function admin(): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$this->founder->createToken('admin-spa', ['cockpit'])->plainTextToken];
    }

    private function connector(): array
    {
        $this->app['auth']->forgetGuards();

        return ['Authorization' => 'Bearer '.$this->founder->createToken('mcp-connector', ['connector:read', 'connector:draft'])->plainTextToken];
    }

    /** 5/5/5/5/80 with the last phase deferred — YooLead's schedule. */
    private static function yooLeadPhases(bool $deferred = true): array
    {
        return [
            ['label' => 'On signing', 'pct' => 5],
            ['label' => 'Milestone 2', 'pct' => 5],
            ['label' => 'Milestone 4', 'pct' => 5],
            ['label' => 'Go-live', 'pct' => 5],
            array_merge(['label' => self::DEFERRED_LABEL, 'pct' => 80], $deferred ? ['deferred' => true] : []),
        ];
    }

    private function body(float $total, array $plan): array
    {
        return [
            'name' => 'YooLead.my', 'email' => 'founder@yoolead.example',
            'document' => array_merge([
                'layout' => 'detailed',
                'payload' => ['project' => 'YooLead.my', 'sections' => [[
                    'title' => 'Build', 'rows' => [['title' => 'Platform build', 'price' => $total]], 'total' => $total,
                ]]],
            ], $plan),
        ];
    }

    private function acceptedOrder(float $total = 10000, ?array $phases = null): Order
    {
        $id = $this->postJson('/api/v1/admin/quotations', $this->body($total, [
            'payment_plan' => 'lump_sum', 'phases' => $phases ?? self::yooLeadPhases(),
        ]), $this->admin())->assertCreated()->json('data.id');
        $this->postJson("/api/v1/admin/quotations/{$id}/accept", [], $this->admin())->assertOk();

        return Order::where('quotation_id', $id)->firstOrFail();
    }

    private function issuePhase(Order $order, int $n, float $amount, array $extra = []): Invoice
    {
        $id = $this->postJson("/api/v1/admin/orders/{$order->id}/documents", array_merge(
            ['type' => 'invoice', 'invoiceType' => 'phase', 'instalmentNo' => $n, 'amount' => $amount], $extra,
        ), $this->admin())->assertCreated()->json('document.id');

        return Invoice::findOrFail($id);
    }

    private function pay(Order $order, float $amount, array $target): TestResponse
    {
        return $this->postJson("/api/v1/admin/orders/{$order->id}/payments", array_merge([
            'amount_myr' => $amount, 'method' => 'bank_transfer',
            'reference' => 'TRX-'.uniqid(), 'paid_at' => now()->toDateString(),
        ], $target), $this->admin());
    }

    /** get_order's tally — and the invariant it must always satisfy. */
    private function tally(Order $order): array
    {
        $tally = $this->getJson("/api/v1/connector/orders/{$order->order_number}", $this->connector())
            ->assertOk()->json('data.tally');

        $this->assertEqualsWithDelta(
            $tally['agreed_total_myr'],
            $tally['paid_to_date_myr'] + $tally['open_invoiced_myr'] + $tally['deferred_balance_myr'] + $tally['still_to_bill_myr'],
            0.005,
            'agreed_total = paid_to_date + open_invoiced + deferred_balance + still_to_bill',
        );
        $this->assertTrue($tally['tallies'], 'the order tallies');

        return $tally;
    }

    private function assertTally(Order $order, float $paid, float $open, float $deferred, float $toBill): array
    {
        $tally = $this->tally($order);
        $this->assertSame([$paid, $open, $deferred, $toBill], [
            (float) $tally['paid_to_date_myr'], (float) $tally['open_invoiced_myr'],
            (float) $tally['deferred_balance_myr'], (float) $tally['still_to_bill_myr'],
        ], 'paid / open invoiced / deferred balance / still to bill');

        return $tally;
    }

    private function planView(Order $order): array
    {
        return $this->getJson("/api/v1/admin/orders/{$order->id}", $this->admin())->assertOk()->json('data.payment_plan');
    }

    // ── The YooLead example, end to end ──────────────────────────────────────

    public function test_yoolead_end_to_end(): void
    {
        $order = $this->acceptedOrder();
        $this->assertSame(10000.0, (float) $order->final_amount_myr);
        $this->assertSame(500.0, $order->deposit_due_myr, 'phase 1 is the up-front figure');
        $this->assertTally($order, 0, 0, 8000, 2000);

        // The plan view: four fixed phases, then the deferred one (never "next").
        $plan = $this->planView($order);
        $this->assertSame([500.0, 500.0, 500.0, 500.0, 8000.0], array_map('floatval', array_column($plan['phases'], 'amount')));
        $this->assertSame([false, false, false, false, true], array_column($plan['phases'], 'deferred'));
        $this->assertSame(1, $plan['next_phase_no']);
        $this->assertSame(8000.0, (float) $plan['deferred']['total_myr']);
        $this->assertSame(8000.0, (float) $plan['deferred']['remaining_myr']);
        $this->assertSame(self::DEFERRED_LABEL, $plan['deferred']['name']);
        $this->assertNull($plan['deferred']['invoice'], 'not invoiced yet');

        // Four RM 500 payments (signing, M2, M4, live) — the tally holds after each.
        foreach ([1, 2, 3, 4] as $n) {
            $invoice = $this->issuePhase($order, $n, 500);
            $this->assertFalse($invoice->deferred);
            $this->assertNotNull($invoice->due_at, 'an ordinary phase is due 14 days out');
            $this->assertTally($order, ($n - 1) * 500, 500, 8000, (4 - $n) * 500);
            $this->pay($order, 500, ['invoice_id' => $invoice->id])->assertCreated();
            $this->assertTally($order, $n * 500, 0, 8000, (4 - $n) * 500);
        }
        $this->assertNull($this->planView($order)['next_phase_no'], 'the deferred phase is never "next"');
        $this->assertSame('deposit_paid', $order->fresh()->payment_status);

        // First deferred payment (RM 1,500): issues the deferred invoice, then takes the money.
        $this->assertSame(0, Invoice::where('deferred', true)->count());
        $this->pay($order, 1500, ['deferred' => true])->assertCreated();
        $deferred = Invoice::where('order_id', $order->id)->where('deferred', true)->sole();
        $this->assertSame('phase', $deferred->type);
        $this->assertSame(5, $deferred->instalment_no);
        $this->assertSame(8000.0, (float) $deferred->amount_total);
        $this->assertNull($deferred->due_at, 'the deferred balance has no due date');
        $this->assertSame('issued', $deferred->status);
        $this->assertSame('partially_paid', $deferred->paymentState());
        $this->assertTally($order, 3500, 0, 6500, 0);

        // Second deferred payment (RM 800) lands on the same invoice.
        $this->pay($order, 800, ['deferred' => true])->assertCreated();
        $this->assertSame(1, Invoice::where('deferred', true)->count(), 'no second invoice');
        $this->assertSame(2300.0, (float) $deferred->fresh()->amount_paid);
        $this->assertSame('partially_paid', $deferred->fresh()->paymentState());

        // The spec's checkpoint: balance RM 5,700, tally true, nothing overdue.
        $tally = $this->assertTally($order, 4300, 0, 5700, 0);
        $this->assertSame(0.0, (float) $tally['over_billed_myr']);
        $this->assertSame('deposit_paid', $tally['payment_status'], 'partial until the deferred balance is zero');
        $this->assertSame('deposit_paid', $order->fresh()->payment_status);

        $card = $this->planView($order)['deferred'];
        $this->assertSame(5700.0, (float) $card['remaining_myr']);
        $this->assertSame(2300.0, (float) $card['paid_myr']);
        $this->assertSame($deferred->id, $card['invoice']['id']);
        $this->assertSame([1500.0, 800.0], array_map('floatval', array_column($card['payments'], 'amount_myr')));
        $this->assertFalse($card['settled']);

        // A year on, still nothing overdue.
        Carbon::setTestNow('2027-12-07 10:00:00');
        $invoice = $this->getJson("/api/v1/admin/invoices/{$deferred->id}", $this->admin())->assertOk()->json('data');
        $this->assertFalse($invoice['is_overdue']);
        $this->assertTrue($invoice['deferred']);
        $this->assertSame('partially_paid', $invoice['payment_state']);
        $this->assertNull($invoice['due_at']);
        $this->assertSame([], $this->getJson('/api/v1/admin/invoices?status=overdue', $this->admin())->json('data'));
        $connectorInvoice = collect($this->getJson("/api/v1/connector/orders/{$order->order_number}", $this->connector())->json('data.invoices'))
            ->firstWhere('number', $deferred->invoice_number);
        $this->assertFalse($connectorInvoice['is_overdue']);
        $this->assertTrue($connectorInvoice['deferred']);

        // Paying it off: invoice paid, order paid in full, balance zero.
        $this->pay($order, 5700, ['deferred' => true])->assertCreated();
        $this->assertSame('paid', $deferred->fresh()->status);
        $this->assertSame('paid', $order->fresh()->payment_status);
        $tally = $this->assertTally($order, 10000, 0, 0, 0);
        $this->assertSame('paid', $tally['payment_status']);
        $this->assertTrue($this->planView($order)['deferred']['settled']);

        // Nothing left to settle.
        $this->pay($order, 1, ['deferred' => true])->assertStatus(422)->assertJsonValidationErrors('deferred');
    }

    public function test_a_payment_over_the_remaining_balance_is_rejected(): void
    {
        $order = $this->acceptedOrder();
        $this->pay($order, 2000, ['deferred' => true])->assertCreated();
        $deferred = Invoice::where('deferred', true)->sole();

        // RM 6,000 left — RM 6,000.01 is refused, through the deferred flag or the invoice itself.
        $this->pay($order, 6000.01, ['deferred' => true])
            ->assertStatus(422)
            ->assertJsonPath('errors.amount_myr.0', 'RM 6,000.01 is more than the RM 6,000.00 left on the deferred balance. Record RM 6,000.00 or less.');
        $this->pay($order, 6500, ['invoice_id' => $deferred->id])->assertStatus(422)->assertJsonValidationErrors('amount_myr');
        $this->assertSame(1, Payment::count(), 'nothing was recorded');
        $this->assertSame(2000.0, (float) $deferred->fresh()->amount_paid);

        // Exactly the remainder is fine.
        $this->pay($order, 6000, ['invoice_id' => $deferred->id])->assertCreated();
        $this->assertSame('paid', $deferred->fresh()->status);
    }

    public function test_an_oversized_first_payment_issues_no_invoice(): void
    {
        $order = $this->acceptedOrder();

        $this->pay($order, 8000.5, ['deferred' => true])->assertStatus(422)->assertJsonValidationErrors('amount_myr');

        $this->assertSame(0, Invoice::count(), 'the refused payment rolled the new invoice back');
        $this->assertSame(0, Payment::count());
        $this->assertTally($order, 0, 0, 8000, 2000);
    }

    public function test_moving_a_payment_onto_the_deferred_invoice_respects_the_balance(): void
    {
        $order = $this->acceptedOrder();
        $this->pay($order, 7000, ['deferred' => true])->assertCreated();
        $deferred = Invoice::where('deferred', true)->sole();

        // An unallocated RM 1,500 can't move onto a deferred invoice with RM 1,000 left …
        $this->pay($order, 1500, [])->assertCreated();
        $loose = Payment::whereNull('invoice_id')->sole();
        $this->patchJson("/api/v1/admin/payments/{$loose->id}/allocation", ['invoice_id' => $deferred->id], $this->admin())
            ->assertStatus(422)->assertJsonValidationErrors('amount_myr');

        // … but RM 1,000 can.
        $this->pay($order, 1000, [])->assertCreated();
        $fits = Payment::whereNull('invoice_id')->where('amount_myr', 1000)->sole();
        $this->patchJson("/api/v1/admin/payments/{$fits->id}/allocation", ['invoice_id' => $deferred->id], $this->admin())->assertOk();
        $this->assertSame('paid', $deferred->fresh()->status);
    }

    public function test_the_deferred_phase_invoiced_by_hand_has_no_due_date_and_is_never_overdue(): void
    {
        $order = $this->acceptedOrder();
        $phase1 = $this->issuePhase($order, 1, 500);
        // Even with a due date typed in, the deferred phase is never due.
        $deferred = $this->issuePhase($order, 5, 8000, ['dueAt' => '2026-12-21']);

        $this->assertTrue($deferred->deferred);
        $this->assertNull($deferred->due_at);
        $this->assertFalse($phase1->deferred);
        $this->assertSame('2026-12-21', $phase1->due_at->toDateString());

        // Edits keep it undated.
        $this->putJson("/api/v1/admin/invoices/{$deferred->id}", ['notes' => 'Bayar bila mampu.', 'dueAt' => '2027-01-31'], $this->admin())->assertOk();
        $this->assertNull($deferred->fresh()->due_at);
        $this->assertTrue($deferred->fresh()->deferred);

        // Months later phase 1 is overdue; the deferred balance never is.
        Carbon::setTestNow('2027-06-01 10:00:00');
        $overdue = collect($this->getJson('/api/v1/admin/invoices?status=overdue', $this->admin())->json('data'))->pluck('id');
        $this->assertEquals([$phase1->id], $overdue->all());
        $this->assertTrue($phase1->fresh()->isOverdue());
        $this->assertFalse($deferred->fresh()->isOverdue());
        $this->assertSame(1, Invoice::chaseable()->count(), 'reminders only ever chase the dated invoice');

        // Its open amount is the deferred balance, not open invoiced.
        $this->assertTally($order, 0, 500, 8000, 1500);
        $this->getJson('/api/v1/admin/invoices?status=partially_paid', $this->admin())->assertOk()->assertJsonCount(0, 'data');
        $this->pay($order, 100, ['deferred' => true])->assertCreated();
        $this->assertSame(1, Invoice::where('deferred', true)->count(), 'the payment found the hand-issued invoice');
        $this->assertEquals([$deferred->id], collect($this->getJson('/api/v1/admin/invoices?status=partially_paid', $this->admin())->json('data'))->pluck('id')->all());
    }

    public function test_an_order_without_a_deferred_phase_behaves_as_before(): void
    {
        $order = $this->acceptedOrder(10000, self::yooLeadPhases(deferred: false));
        $plan = $this->planView($order);

        $this->assertNull($plan['deferred']);
        $this->assertSame([false, false, false, false, false], array_column($plan['phases'], 'deferred'));
        $last = $this->issuePhase($order, 5, 8000);
        $this->assertFalse($last->deferred);
        $this->assertSame('2026-12-21', $last->due_at->toDateString());

        // The last phase is ordinary: it counts as open invoiced, and over-allocation is still allowed.
        $this->assertTally($order, 0, 8000, 0, 2000);
        $this->pay($order, 9000, ['invoice_id' => $last->id])->assertCreated();
        $this->pay($order, 50, ['deferred' => true])->assertStatus(422)->assertJsonValidationErrors('deferred');
    }

    // ── Revisions ────────────────────────────────────────────────────────────

    private function reviseAndAccept(Order $order, float $total, array $phases): void
    {
        $id = $order->quotation_id;
        $this->postJson("/api/v1/admin/quotations/{$id}/revisions", ['change_reason' => 'Build value revised'], $this->admin())->assertCreated();
        $this->putJson("/api/v1/admin/quotations/{$id}", $this->body($total, ['payment_plan' => 'lump_sum', 'phases' => $phases]), $this->admin())->assertOk();
        $this->postJson("/api/v1/admin/quotations/{$id}/accept", [], $this->admin())->assertOk()->assertJsonPath('order_id', $order->id);
    }

    /** YooLead after four RM 500 phases and RM 1,500 + RM 800 off the deferred balance (P = 4,300). */
    private function partlyPaidYooLead(): array
    {
        $order = $this->acceptedOrder();
        $fixed = [];
        foreach ([1, 2, 3, 4] as $n) {
            $fixed[$n] = $this->issuePhase($order, $n, 500);
            $this->pay($order, 500, ['invoice_id' => $fixed[$n]->id])->assertCreated();
        }
        $this->pay($order, 1500, ['deferred' => true])->assertCreated();
        $this->pay($order, 800, ['deferred' => true])->assertCreated();
        $deferred = Invoice::where('deferred', true)->sole();
        $this->assertTally($order, 4300, 0, 5700, 0);

        return [$order, $fixed, $deferred];
    }

    public function test_revision_nets_a_partly_paid_deferred_invoice(): void
    {
        [$order, $fixed, $r1Deferred] = $this->partlyPaidYooLead();

        // R2: the build grows to RM 12,000 on the same 5/5/5/5/80 split → 600 × 4 + 9,600 deferred.
        Carbon::setTestNow('2026-12-20 09:00:00');
        $this->reviseAndAccept($order, 12000, self::yooLeadPhases());
        $order->refresh();

        // §4.2 — paid phases kept; the part-paid deferred invoice is voided, its money carried.
        foreach ($fixed as $invoice) {
            $this->assertSame('paid', $invoice->fresh()->status);
        }
        $this->assertSame('void', $r1Deferred->fresh()->status);
        $this->assertSame('Superseded by R2 — RM 2,300.00 paid on it is carried into the new schedule', $r1Deferred->fresh()->void_reason);
        $this->assertSame(4300.0, (float) $order->amount_paid_myr, 'the ledger is untouched');

        // §4.3 — P = 4,300 settles 600 × 4 and covers 1,900 of the deferred 9,600:
        // the adjustment (RM 7,700) IS the new deferred invoice.
        $items = collect($order->schedule_netting['items'])->keyBy('key');
        $this->assertSame(['settled', 'settled', 'settled', 'settled', 'adjustment'], $items->pluck('state')->values()->all());
        $this->assertSame(1900.0, (float) $items['phase:5']['covered_myr']);

        $adjustment = Invoice::where('order_id', $order->id)->where('type', 'adjustment')->sole();
        $this->assertSame(7700.0, (float) $adjustment->amount_total);
        $this->assertTrue($adjustment->deferred);
        $this->assertNull($adjustment->due_at);
        $this->assertSame($order->current_revision_id, $adjustment->revision_id);

        $tally = $this->assertTally($order, 4300, 0, 7700, 0);
        $this->assertSame(12000.0, (float) $tally['agreed_total_myr']);

        $card = $this->planView($order)['deferred'];
        $this->assertSame(9600.0, (float) $card['total_myr']);
        $this->assertSame(1900.0, (float) $card['carried_myr']);
        $this->assertSame(1900.0, (float) $card['paid_myr']);
        $this->assertSame(7700.0, (float) $card['remaining_myr']);
        $this->assertSame($adjustment->id, $card['invoice']['id']);

        // Settling continues on the adjustment invoice, capped at what is left.
        $this->pay($order, 7700.01, ['deferred' => true])->assertStatus(422)->assertJsonValidationErrors('amount_myr');
        $this->pay($order, 1000, ['deferred' => true])->assertCreated();
        $this->assertSame(1000.0, (float) $adjustment->fresh()->amount_paid);
        $this->assertSame(1, Invoice::where('deferred', true)->where('status', '!=', 'void')->count(), 'no new phase invoice');
        $this->assertTally($order, 5300, 0, 6700, 0);
    }

    public function test_revision_away_from_a_deferred_phase_carries_its_payments(): void
    {
        [$order, , $r1Deferred] = $this->partlyPaidYooLead();

        // R2: a plain 50/50 on RM 10,000 — no deferred phase any more.
        $this->reviseAndAccept($order, 10000, [['label' => 'On acceptance', 'pct' => 50], ['label' => 'On completion', 'pct' => 50]]);
        $order->refresh();

        $this->assertSame('void', $r1Deferred->fresh()->status);
        // P = 4,300 (incl. the RM 2,300 paid on the deferred invoice) against 5,000 → RM 700 top-up, an ordinary dated invoice.
        $adjustment = Invoice::where('order_id', $order->id)->where('type', 'adjustment')->sole();
        $this->assertSame(700.0, (float) $adjustment->amount_total);
        $this->assertFalse($adjustment->deferred);
        $this->assertNotNull($adjustment->due_at);
        $this->assertNull($this->planView($order)['deferred']);
        $this->assertTally($order, 4300, 700, 0, 5000);
    }

    public function test_revision_that_settles_the_deferred_phase_leaves_no_balance(): void
    {
        [$order] = $this->partlyPaidYooLead();

        // R2: the build shrinks to RM 4,000 on 5/5/5/5/80 → 200 × 4 + 3,200 deferred; P = 4,300 overpays it.
        $this->reviseAndAccept($order, 4000, self::yooLeadPhases());
        $order->refresh();

        $this->assertSame(300.0, (float) $order->revision_flags['overpaid_myr']);
        $this->assertSame(0, Invoice::where('type', 'adjustment')->count());
        $card = $this->planView($order)['deferred'];
        $this->assertSame(0.0, (float) $card['remaining_myr']);
        $this->assertTrue($card['settled']);
        // Overpaid orders don't tally (a credit note is by hand) — but nothing is deferred.
        $tally = $this->getJson("/api/v1/connector/orders/{$order->order_number}", $this->connector())->json('data.tally');
        $this->assertSame(0.0, (float) $tally['deferred_balance_myr']);
        $this->assertSame(300.0, (float) $tally['overpaid_myr']);
    }
}
