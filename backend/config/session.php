<?php

/*
 * Only the keys we override — Laravel merges this over the framework's own
 * config/session.php (driver, lifetime, cookie name … stay at their defaults,
 * so the session cookie keeps its name across the Laravel 13 upgrade).
 */
return [

    /*
     * Store session payloads as JSON, not PHP-serialized (Laravel 13 hardening
     * against deserialization gadget chains). Switching invalidated sessions
     * once, at the upgrade deploy — admins signed in again.
     */
    'serialization' => 'json',

];
