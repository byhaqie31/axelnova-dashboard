<?php

namespace App\Services\Quoting;

use App\Models\Invoice;
use App\Models\Order;
use App\Models\Payment;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * The DEFERRED phase of a lump sum billed by phase (docs/global/PAYMENTS-LEDGER.md
 * § Deferred balance): the last phase, marked `deferred` on the quotation, is a
 * balance the client pays off in any amounts, whenever they can. The dashboard
 * never calculates it from anything (a "30% of net profit" clause is wording on
 * paper) — it holds the balance, takes payments of any size and shows what's left.
 *
 *   • Its invoice (`invoices.deferred`) has no due date, is never overdue and is
 *     left out of reminders. Recording the first payment issues it.
 *   • A payment above what is left on it is refused.
 *   • The order's tally counts its unpaid part as `deferred_balance_myr` — not as
 *     open invoiced — whether it is invoiced yet or not.
 *   • A revision nets it like any other phase (ScheduleNetting): money already
 *     paid on a superseded deferred invoice is carried into paid-to-date, and if
 *     the netting lands inside the new deferred phase its adjustment invoice is
 *     the new deferred invoice.
 *
 * Reads only — the ledger (PaymentService → PaymentObserver) stays the only
 * writer of paid amounts.
 */
final class DeferredBalance
{
    /**
     * Live invoices billing the deferred phase on the order's CURRENT revision:
     * the phase invoice, or the revision's adjustment invoice when the netting
     * landed inside the deferred phase.
     *
     * @return Collection<int, Invoice>
     */
    public static function liveInvoices(Order $order): Collection
    {
        return $order->currentInvoices()
            ->filter(fn (Invoice $i) => (bool) $i->deferred)
            ->sortBy('issued_at')
            ->values();
    }

    /**
     * What is left to pay on the deferred phase, invoiced or not: the unpaid part
     * of its live invoice(s), or — before any is issued — the phase amount less
     * whatever a revision's netting already covered. 0 without a deferred phase.
     */
    public static function remaining(Order $order): float
    {
        $plan = $order->paymentPlan();
        $n = $plan->deferredPhaseNo();
        if ($n === null) {
            return 0.0;
        }

        $live = self::liveInvoices($order);
        if ($live->isNotEmpty()) {
            return round(max(0.0, $live->sum(fn (Invoice $i) => (float) $i->amount_total - (float) ($i->amount_paid ?? 0))), 2);
        }

        return round(max(0.0, $plan->deferredAmount() - self::carried($order, $n)), 2);
    }

    /**
     * The order page's balance card / the connector's view of the deferred
     * phase, or null when the order's plan has none.
     *
     * @return array<string, mixed>|null
     */
    public static function view(Order $order): ?array
    {
        $plan = $order->paymentPlan();
        $n = $plan->deferredPhaseNo();
        if ($n === null) {
            return null;
        }

        $live = self::liveInvoices($order);
        $ids = $live->pluck('id')->all();
        $carried = self::carried($order, $n);
        $remaining = self::remaining($order);
        $paidOnInvoices = round($live->sum(fn (Invoice $i) => (float) ($i->amount_paid ?? 0)), 2);
        $open = $live->firstWhere('status', 'issued');
        $ref = fn (?Invoice $i): ?array => $i ? [
            'id' => $i->id,
            'number' => $i->invoice_number,
            'status' => $i->status,
            'amount_total' => (float) $i->amount_total,
            'amount_paid' => (float) ($i->amount_paid ?? 0),
            'payment_state' => $i->paymentState(),
        ] : null;

        $payments = $ids === [] ? collect() : ($order->relationLoaded('payments') ? $order->payments : $order->payments()->get())
            ->filter(fn (Payment $p) => in_array($p->invoice_id, $ids, true))
            ->sortBy('paid_at')
            ->values();
        $numbers = $live->pluck('invoice_number', 'id');

        return [
            'n' => $n,
            // "Phase 5 of 5 · Baki tertunda, …" and the label exactly as authored.
            'label' => $plan->phaseLabel($n),
            'name' => $plan->phases()[$n - 1]['label'],
            'total_myr' => $plan->deferredAmount(),
            // Covered by payments made before a revision (netting), not by payments on this phase's invoice.
            'carried_myr' => $carried,
            'paid_myr' => round($carried + $paidOnInvoices, 2),
            'remaining_myr' => $remaining,
            'settled' => $remaining < 0.005,
            // The invoice that takes the next payment (issued), else the last one billed.
            'invoice' => $ref($open ?? $live->last()),
            'invoices' => $live->map($ref)->all(),
            'payments' => $payments->map(fn (Payment $p) => [
                'id' => $p->id,
                'payment_number' => $p->payment_number,
                'type' => $p->type->value,
                'status' => $p->status->value,
                'method' => $p->method->value,
                'amount_myr' => (float) $p->amount_myr,
                'reference' => $p->reference,
                'paid_at' => $p->paid_at?->toISOString(),
                'invoice_number' => $numbers->get($p->invoice_id),
            ])->all(),
        ];
    }

    /**
     * The invoice a payment "against the deferred balance" lands on: its open
     * invoice, or — on the first payment — a newly issued one for what is left.
     * Refuses an order without a deferred phase, a balance already paid off and
     * an amount above what is left. Call inside the payment's transaction, so a
     * refused payment never leaves a freshly issued invoice behind.
     */
    public static function invoiceForPayment(Order $order, float $amount): Invoice
    {
        $order->unsetRelation('invoices');
        $plan = $order->paymentPlan();
        $n = $plan->deferredPhaseNo();
        if ($n === null) {
            throw ValidationException::withMessages([
                'deferred' => 'This order has no deferred balance — allocate the payment to one of its invoices instead.',
            ]);
        }

        $remaining = self::remaining($order);
        if ($remaining < 0.005) {
            throw ValidationException::withMessages([
                'deferred' => 'The deferred balance is already paid off — there is nothing left to settle.',
            ]);
        }
        self::assertAmount($amount, $remaining);

        $open = self::liveInvoices($order)->firstWhere('status', 'issued');
        if ($open) {
            return $open;
        }

        // The first payment against the deferred phase issues its invoice.
        $input = ['invoiceType' => 'phase', 'instalmentNo' => $n, 'amount' => $remaining];
        DocumentIssuer::assertPlanFits($order, $input);
        $invoice = DocumentIssuer::issueInvoice($order, $input);
        $invoice->logActivity('invoice.issued', [
            'invoice_number' => $invoice->invoice_number,
            'order_number' => $order->order_number,
            'reason' => 'deferred_first_payment',
        ]);

        return $invoice;
    }

    /**
     * Refuse money above what is left on a deferred invoice (recording a payment
     * on it, or moving a payment onto it). Ordinary invoices are untouched — an
     * over-allocation there is still allowed, as before.
     */
    public static function assertFits(Invoice $invoice, float $amount): void
    {
        if (! $invoice->deferred) {
            return;
        }

        $left = round(max(0.0, (float) $invoice->amount_total - (float) $invoice->payments()->succeeded()->sum('amount_myr')), 2);
        if ($left < 0.005) {
            throw ValidationException::withMessages([
                'invoice_id' => "{$invoice->invoice_number} is the deferred balance and it is already paid off.",
            ]);
        }
        self::assertAmount($amount, $left);
    }

    private static function assertAmount(float $amount, float $left): void
    {
        if (round($amount, 2) - $left > 0.004) {
            throw ValidationException::withMessages([
                'amount_myr' => 'RM '.PaymentPlan::fmt($amount).' is more than the RM '.PaymentPlan::fmt($left)
                    .' left on the deferred balance. Record RM '.PaymentPlan::fmt($left).' or less.',
            ]);
        }
    }

    /** What a revision's netting already covered of the deferred phase (0 when never netted). */
    private static function carried(Order $order, int $n): float
    {
        return round((float) ($order->nettedItem("phase:{$n}")['covered_myr'] ?? 0), 2);
    }
}
