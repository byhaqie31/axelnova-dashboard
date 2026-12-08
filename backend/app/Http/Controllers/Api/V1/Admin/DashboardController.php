<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailLog;
use App\Models\Feedback;
use App\Models\Inquiry;
use App\Models\Invoice;
use App\Models\Order;
use App\Models\PageView;
use App\Models\Quotation;
use App\Models\Referral;
use App\Services\Quoting\QuotationIndexQuery;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * The dashboard landing payloads.
 *
 * - counts(): one request of COUNTs / SUMs for the overview card — replaces the
 *   old pattern of fetching full paginated lists just to read `meta.total`.
 * - next(): "What's next" — every item that needs the founder's hand, most
 *   urgent first (overdue money, late deliveries, expiring quotes, unanswered
 *   inquiries …), each linking to the record to act on.
 */
class DashboardController extends Controller
{
    /** How far ahead "due soon" looks. */
    private const SOON_DAYS = 7;

    /** A draft untouched this long is nudged. */
    private const STALE_DRAFT_DAYS = 3;

    private const TONE_RANK = ['danger' => 0, 'warning' => 1, 'info' => 2];

    /** counts() is cached briefly; bump the suffix when its shape changes. */
    public const COUNTS_CACHE_KEY = 'admin:dashboard:counts:v2';

    public function counts(): JsonResponse
    {
        $data = Cache::remember(self::COUNTS_CACHE_KEY, 60, function () {
            $open = Invoice::where('status', 'issued')->where('deferred', false);
            $unpaid = 'COALESCE(SUM(GREATEST(amount_total - COALESCE(amount_paid, 0), 0)), 0)';

            return [
                // One row per quotation FAMILY, however many revisions it has — so a
                // revised quote counts once everywhere below.
                'quotations_total' => Quotation::count(),
                'quotations_draft' => Quotation::where('status', 'draft')->count(),
                // Out with the client, waiting for a yes or no.
                'quotations_sent' => Quotation::where('status', 'sent')->count(),
                // Conversion: families whose current revision is accepted, over every
                // family that has gone out to a client (sent / accepted / rejected / expired).
                'quotations_accepted' => $accepted = Quotation::where('status', 'accepted')->count(),
                'quotations_decided' => $decided = Quotation::whereIn('status', ['sent', 'accepted', 'rejected', 'expired'])->count(),
                'quotations_conversion_pct' => $decided > 0 ? round($accepted / $decided * 100, 1) : null,
                'quotations_revised' => (new QuotationIndexQuery(revisedAfterAcceptance: true))->builder()->count(),
                'referrals_active' => Referral::where('status', '!=', 'rejected')->count(),
                'orders_total' => Order::count(),
                'orders_active' => Order::whereIn('status', ['pending', 'in_progress'])->count(),
                // Sales inquiries only; leads from /collaborations are counted apart
                // (they live under Partners › Collaborations).
                'inquiries_new' => Inquiry::where('status', 'new')->whereNotIn('origin', Inquiry::COLLAB_ORIGINS)->count(),
                'collab_enquiries_new' => Inquiry::where('status', 'new')->whereIn('origin', Inquiry::COLLAB_ORIGINS)->count(),
                // Same window as analytics overview range=7 (subDays(range - 1)).
                'views_7d' => PageView::where('viewed_at', '>=', now()->subDays(6)->startOfDay())->count(),
                // Money waiting on issued invoices (deferred balances apart, below).
                'invoices_open' => (clone $open)->count(),
                'invoices_open_myr' => round((float) (clone $open)->selectRaw("{$unpaid} as v")->value('v'), 2),
                'invoices_overdue' => Invoice::query()->overdue()->count(),
                'invoices_overdue_myr' => round((float) Invoice::query()->overdue()->selectRaw("{$unpaid} as v")->value('v'), 2),
                // Agreed, paid off over time (PAYMENTS-LEDGER § Deferred balance).
                'deferred_balance_myr' => round($this->deferredOrders()->sum(fn (Order $o) => $o->deferredBalanceMyr()), 2),
            ];
        });

        return response()->json($data);
    }

    /**
     * GET /api/v1/admin/dashboard/next — what needs doing, most urgent first
     * (danger → warning → info, then soonest date). Each item:
     * {key, group: money|sales|other, tone, kind, title, detail, amount_myr, date, url}.
     * Not cached: it is the to-do list, and every query is small and limited.
     */
    public function next(): JsonResponse
    {
        $items = collect()
            ->merge($this->overdueInvoices())
            ->merge($this->invoicesDueSoon())
            ->merge($this->deliveriesDue())
            ->merge($this->emailProblems())
            ->merge($this->newInquiries())
            ->merge($this->quotesAwaitingReply())
            ->merge($this->staleDrafts())
            ->merge($this->feedbackToReview())
            ->merge($this->deferredBalances())
            ->sortBy([
                fn (array $a, array $b) => self::TONE_RANK[$a['tone']] <=> self::TONE_RANK[$b['tone']],
                fn (array $a, array $b) => ($a['date'] ?? '9999') <=> ($b['date'] ?? '9999'),
            ])
            ->values();

        return response()->json([
            'items' => $items->all(),
            'counts' => [
                'all' => $items->count(),
                'money' => $items->where('group', 'money')->count(),
                'sales' => $items->where('group', 'sales')->count(),
                'other' => $items->where('group', 'other')->count(),
            ],
        ]);
    }

    // ── Money ────────────────────────────────────────────────────────────────

    private function overdueInvoices(): Collection
    {
        return Invoice::query()->overdue()->with('order.client:id,name')
            ->orderBy('due_at')->limit(20)->get()
            ->map(fn (Invoice $i) => $this->item(
                "invoice-overdue-{$i->id}", 'money', 'danger', 'Overdue invoice',
                $i->order?->client?->name ?? $i->invoice_number,
                "{$i->invoice_number} · was due {$this->day($i->due_at)}, {$this->ago($i->due_at)}",
                $this->unpaid($i), $i->due_at, "/admin/invoices/{$i->id}",
            ));
    }

    private function invoicesDueSoon(): Collection
    {
        return Invoice::where('status', 'issued')->where('deferred', false)
            ->whereBetween('due_at', [today()->toDateString(), today()->addDays(self::SOON_DAYS)->toDateString()])
            ->with('order.client:id,name')->orderBy('due_at')->limit(20)->get()
            ->map(fn (Invoice $i) => $this->item(
                "invoice-due-{$i->id}", 'money', 'warning', 'Invoice due',
                $i->order?->client?->name ?? $i->invoice_number,
                "{$i->invoice_number} · due {$this->day($i->due_at)} ({$this->ago($i->due_at)})",
                $this->unpaid($i), $i->due_at, "/admin/invoices/{$i->id}",
            ));
    }

    private function deferredBalances(): Collection
    {
        return $this->deferredOrders()
            ->map(fn (Order $o) => [$o, $o->deferredBalanceMyr()])
            ->filter(fn (array $pair) => $pair[1] > 0)
            ->take(10)
            ->map(fn (array $pair) => $this->item(
                "deferred-{$pair[0]->id}", 'money', 'info', 'Deferred balance',
                $pair[0]->client?->name ?? $pair[0]->order_number,
                "{$pair[0]->order_number} · paid off as it comes in, no due date",
                $pair[1], null, "/admin/orders/{$pair[0]->id}",
            ))
            ->values();
    }

    // ── Sales ────────────────────────────────────────────────────────────────

    private function newInquiries(): Collection
    {
        return Inquiry::where('status', 'new')->latest()->limit(15)->get()
            ->map(function (Inquiry $q) {
                $collab = $q->isCollaboration();
                // Unanswered for more than two days is a warning; fresher ones are info.
                $tone = $q->created_at->lt(now()->subDays(2)) ? 'warning' : 'info';

                return $this->item(
                    "inquiry-{$q->id}", 'sales', $tone, $collab ? 'Collaboration lead' : 'New inquiry',
                    $q->company ? "{$q->name} · {$q->company}" : $q->name,
                    trim(($q->project_type ? "{$q->project_type} · " : '')."received {$this->ago($q->created_at)}"),
                    null, $q->created_at, $collab ? "/admin/collaborations/enquiries/{$q->id}" : "/admin/inquiries/{$q->id}",
                );
            });
    }

    private function quotesAwaitingReply(): Collection
    {
        $horizon = today()->addDays(self::SOON_DAYS)->endOfDay();

        return Quotation::where('status', 'sent')->orderBy('expires_at')->limit(50)->get()
            ->filter(fn (Quotation $q) => $q->validUntil()->lte($horizon))
            ->take(15)
            ->map(function (Quotation $q) {
                $until = $q->validUntil();
                $past = $until->isPast();

                return $this->item(
                    "quote-{$q->id}", 'sales', $past ? 'danger' : 'warning', 'Quote awaiting reply',
                    $q->company ? "{$q->name} · {$q->company}" : (string) $q->name,
                    $past
                        ? "{$q->reference_code} · expired {$this->ago($until)}, follow up or revise"
                        : "{$q->reference_code} · expires {$this->day($until)} ({$this->ago($until)})",
                    $q->finalAmount(), $until, "/admin/quotations/{$q->id}",
                );
            })
            ->values();
    }

    private function staleDrafts(): Collection
    {
        return Quotation::where('status', 'draft')
            ->where('updated_at', '<=', now()->subDays(self::STALE_DRAFT_DAYS))
            ->oldest('updated_at')->limit(10)->get()
            ->map(fn (Quotation $q) => $this->item(
                "draft-{$q->id}", 'sales', 'info', 'Draft quotation',
                $q->company ? "{$q->name} · {$q->company}" : (string) ($q->name ?: $q->reference_code),
                "{$q->reference_code} · last edited {$this->ago($q->updated_at)}, finish and send",
                null, $q->updated_at, "/admin/quotations/{$q->id}",
            ));
    }

    // ── Other ────────────────────────────────────────────────────────────────

    private function deliveriesDue(): Collection
    {
        return Order::whereIn('status', ['pending', 'in_progress'])
            ->whereNotNull('due_at')
            ->where('due_at', '<=', today()->addDays(self::SOON_DAYS)->toDateString())
            ->with('client:id,name')->orderBy('due_at')->limit(15)->get()
            ->map(function (Order $o) {
                $late = $o->due_at->lt(today());

                return $this->item(
                    "delivery-{$o->id}", 'other', $late ? 'danger' : 'warning', $late ? 'Delivery late' : 'Delivery due',
                    $o->client?->name ?? $o->order_number,
                    "{$o->order_number} · ".($late ? "was due {$this->day($o->due_at)}, {$this->ago($o->due_at)}" : "due {$this->day($o->due_at)} ({$this->ago($o->due_at)})"),
                    null, $o->due_at, "/admin/orders/{$o->id}",
                );
            });
    }

    private function emailProblems(): Collection
    {
        $count = EmailLog::whereIn('status', EmailLog::PROBLEMS)
            ->where('status_changed_at', '>=', now()->subDays(30))->count();

        if ($count === 0) {
            return collect();
        }

        return collect([$this->item(
            'email-problems', 'other', 'danger', 'Email problem',
            $count === 1 ? '1 email bounced or failed' : "{$count} emails bounced or failed",
            'In the last 30 days. Check the address, then send it again',
            null, null, '/admin/emails?status=problems',
        )]);
    }

    private function feedbackToReview(): Collection
    {
        return Feedback::where('status', 'pending')->whereNotNull('submitted_at')
            ->oldest('submitted_at')->limit(10)->get()
            ->map(fn (Feedback $f) => $this->item(
                "feedback-{$f->id}", 'other', 'info', 'Feedback to review',
                (string) ($f->name ?: $f->reference_code),
                "Submitted {$this->ago($f->submitted_at)}, approve it before it can be published",
                null, $f->submitted_at, "/admin/feedback/{$f->id}",
            ));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * Live orders, for the deferred balance — deferredBalanceMyr() is 0 at once
     * for any plan without a deferred phase. Order volume is small (tens), so
     * this stays a PHP pass rather than a JSON query on the plan.
     */
    private function deferredOrders(): Collection
    {
        return Order::where('status', '!=', 'cancelled')->with('client:id,name')->get();
    }

    /** @return array<string, mixed> */
    private function item(
        string $key, string $group, string $tone, string $kind, string $title, string $detail,
        ?float $amount, ?CarbonInterface $date, string $url,
    ): array {
        return [
            'key' => $key,
            'group' => $group,
            'tone' => $tone,
            'kind' => $kind,
            'title' => $title,
            'detail' => $detail,
            'amount_myr' => $amount !== null ? round($amount, 2) : null,
            'date' => $date?->toDateString(),
            'url' => $url,
        ];
    }

    private function unpaid(Invoice $i): float
    {
        return max(0, (float) $i->amount_total - (float) ($i->amount_paid ?? 0));
    }

    private function day(CarbonInterface $date): string
    {
        return $date->format('j M');
    }

    /** "today", "tomorrow", "in 3 days", "yesterday", "4 days ago" — app time (Asia/Kuala_Lumpur). */
    private function ago(CarbonInterface $date): string
    {
        $days = (int) round(today()->diffInDays($date->copy()->startOfDay(), false));

        return match (true) {
            $days === 0 => 'today',
            $days === 1 => 'tomorrow',
            $days === -1 => 'yesterday',
            $days > 1 => "in {$days} days",
            default => abs($days).' days ago',
        };
    }
}
