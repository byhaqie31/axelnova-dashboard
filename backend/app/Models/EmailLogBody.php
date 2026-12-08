<?php

namespace App\Models;

use App\Casts\CompressedText;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What an email said, as it left (EmailLogger::recordSent). One per log row,
 * only for emails sent once content capture went live. `redacted` = a
 * one-time sign-in link was removed before saving (EmailBodyRedactor).
 */
class EmailLogBody extends Model
{
    protected $fillable = ['email_log_id', 'html', 'text', 'attachments', 'redacted'];

    protected $casts = [
        'html' => CompressedText::class,
        'text' => CompressedText::class,
        'attachments' => 'array',
        'redacted' => 'boolean',
    ];

    public function emailLog(): BelongsTo
    {
        return $this->belongsTo(EmailLog::class);
    }
}
