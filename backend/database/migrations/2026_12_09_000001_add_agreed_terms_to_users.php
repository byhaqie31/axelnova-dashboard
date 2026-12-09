<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a collaborator (users.role = 'collaborator') was agreed to be paid —
 * e.g. "RM 3,000 per landing page, 50% upfront". Free text, founder-entered on
 * Admin › Users; shown when recording their one-off payouts. Additive only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('agreed_terms')->nullable()->after('monthly_allowance_myr');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('agreed_terms');
        });
    }
};
