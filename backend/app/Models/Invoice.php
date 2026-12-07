<?php

namespace App\Models;

use App\Support\RecordsActivity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A frozen, issued invoice (deposit / partial / final). `payload` is the
 * immutable DocumentData snapshot; the PDF renders from it on demand. Never
 * recompute the payload from live order data.
 */
class Invoice extends Model
{
    use HasFactory, RecordsActivity, SoftDeletes;

    protected $fillable = [
        'order_id',
        'revision_id',
        'invoice_number',
        'public_token',
        'type',
        'instalment_no',
        'deferred',
        'care_period',
        'payload',
        'inputs',
        'amount_total',
        'amount_paid',
        'payment_ref',
        'payment_method',
        'status',
        'void_reason',
        'issued_at',
        'due_at',
        'paid_at',
        'emailed_at',
        'emailed_to',
    ];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'inputs' => 'array',
            'instalment_no' => 'integer',
            'deferred' => 'boolean',
            'care_period' => 'date',
            'amount_total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'issued_at' => 'datetime',
            'due_at' => 'date',
            'paid_at' => 'datetime',
            'emailed_at' => 'datetime',
        ];
    }

    /** The public, token-gated PDF URL (frontend Nitro route). */
    protected $appends = ['pdf_path'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** The quotation revision whose terms produced this invoice (R1, R2 …). */
    public function revision(): BelongsTo
    {
        return $this->belongsTo(QuotationRevision::class, 'revision_id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class);
    }

    /** Payments allocated to this invoice (succeeded + refunds), the ledger view. */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function getPdfPathAttribute(): string
    {
        return "/documents/{$this->public_token}/pdf";
    }

    /**
     * Issued, unpaid and past its due date. A DEFERRED invoice (the deferred
     * balance phase) has no due date and is never overdue.
     */
    public function isOverdue(): bool
    {
        return $this->status === 'issued' && ! $this->deferred && $this->due_at !== null && $this->due_at->lt(today());
    }

    /**
     * How much of the bill is paid, for display on EVERY invoice — derived from
     * the stored status + observer-maintained paid cache, never stored:
     * `void`, `paid`, `partially_paid` (issued with money recorded) or `unpaid`.
     */
    public function paymentState(): string
    {
        return match (true) {
            $this->status === 'void' => 'void',
            $this->status === 'paid' => 'paid',
            (float) ($this->amount_paid ?? 0) > 0 => 'partially_paid',
            default => 'unpaid',
        };
    }

    /** Overdue invoices (issued, past due) — deferred ones never count. */
    public function scopeOverdue(Builder $query): Builder
    {
        // due_at is a DATE column — plain comparison is index-friendly.
        return $query->where('status', 'issued')
            ->where('deferred', false)
            ->where('due_at', '<', today()->toDateString());
    }

    /**
     * Invoices a due-soon / overdue reminder may chase: issued, dated, and not
     * the deferred balance (no due date, paid whenever the client can). Any
     * reminder sweep must start from this scope.
     */
    public function scopeChaseable(Builder $query): Builder
    {
        return $query->where('status', 'issued')
            ->where('deferred', false)
            ->whereNotNull('due_at');
    }

    /**
     * Amount-bearing fields lock once money is recorded against this invoice —
     * a paid status or any succeeded ledger row. Rewriting totals after that
     * would contradict the recorded payments and their receipts.
     */
    public function amountsLocked(): bool
    {
        return $this->status === 'paid' || $this->payments()->succeeded()->exists();
    }

    /**
     * Live paid total from the ledger — succeeded payments allocated here, net of
     * refunds. Distinct from the observer-maintained `amount_paid` cache column;
     * use this for display where the ledger is the intended source.
     */
    protected function amountPaidMyr(): Attribute
    {
        return Attribute::get(
            fn () => number_format((float) $this->payments()->succeeded()->sum('amount_myr'), 2, '.', '')
        );
    }
}
