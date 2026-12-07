<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The content of each email the dashboard sends, captured as it leaves —
 * Resend keeps an email for only 30 days, this keeps it for good. One row per
 * `email_logs` row, kept apart so the log list never loads bodies. HTML and
 * text are compressed (App\Casts\CompressedText); one-time sign-in links are
 * removed before saving (App\Services\Mail\EmailBodyRedactor). Attachments
 * are listed by name and size only — the PDFs rebuild from their records.
 * Emails sent before this table existed have no row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_log_bodies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('email_log_id')->unique()->constrained('email_logs')->cascadeOnDelete();
            $table->longText('html')->nullable();
            $table->longText('text')->nullable();
            $table->json('attachments')->nullable();
            $table->boolean('redacted')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_log_bodies');
    }
};
