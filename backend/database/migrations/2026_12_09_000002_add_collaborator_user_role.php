<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Add `collaborator` to the users.role enum — an outside engineer / dev on
     * project work, paid on agreed terms (see User::ROLE_COLLABORATOR). Widening
     * only: every existing row keeps its value.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['founder', 'marketer', 'engineer', 'collaborator'])
                ->default('engineer')
                ->change();
        });
    }

    /**
     * Narrow back to the three roles. Collaborators become engineers first (the
     * narrower enum has no member for them); which rows were collaborators is
     * not recoverable, so this is not a true inverse.
     */
    public function down(): void
    {
        DB::table('users')->where('role', 'collaborator')->update(['role' => 'engineer']);

        Schema::table('users', function (Blueprint $table) {
            $table->enum('role', ['founder', 'marketer', 'engineer'])
                ->default('engineer')
                ->change();
        });
    }
};
