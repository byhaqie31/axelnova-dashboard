<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Deferred balance phase (docs/global/PAYMENTS-LEDGER.md § Deferred balance).
 * A lump sum billed by phase may defer its LAST phase: a balance the client
 * pays off in any amounts, whenever they can. The phase flag itself lives on
 * the quotation document (`document.phases[n].deferred`, JSON); this column
 * marks the invoice that bills it — issued with no due date, never overdue,
 * left out of reminders, and refusing a payment above what is left on it.
 *
 * Additive: every existing invoice reads `false` and behaves exactly as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->boolean('deferred')->default(false)->after('instalment_no');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('deferred');
        });
    }
};
