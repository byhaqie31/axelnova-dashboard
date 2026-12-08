<?php

namespace App\Services\Mail;

/**
 * Scrubs secrets out of an email before its content is saved. Today that is
 * the one-time sign-in link (App\Services\Auth\AccessLinks — set-up and reset
 * links for teammates, partners and the founder): they carry `?token=…`, and
 * the Phase 2 rule is that nobody at Axel Nova can ever see or use one. Any
 * `token` query parameter is replaced, so a future link of the same shape is
 * covered too. Client document and feedback links (path tokens the admin
 * already shows) are kept.
 */
final class EmailBodyRedactor
{
    public const PLACEHOLDER = 'removed';

    private const TOKEN_PARAM = '/([?&](?:amp;)?token=)[^&"\'\s<>#]+/i';

    /** @return array{0: ?string, 1: bool} the scrubbed content, and whether anything was removed */
    public static function scrub(?string $content): array
    {
        if ($content === null || $content === '') {
            return [$content, false];
        }

        $count = 0;
        $clean = preg_replace(self::TOKEN_PARAM, '${1}'.self::PLACEHOLDER, $content, -1, $count);

        return [$clean ?? $content, $count > 0];
    }
}
