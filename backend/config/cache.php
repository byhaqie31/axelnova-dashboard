<?php

/*
 * Only the keys we override — Laravel merges this over the framework's own
 * config/cache.php (store, stores, prefix … stay at their defaults).
 */
return [

    /*
     * Never unserialize PHP objects from the cache (Laravel 13 hardening against
     * deserialization gadget chains). Cache plain arrays / scalars only: an
     * Eloquent model, Collection or Carbon written here comes back unusable.
     * Regression-tested in tests/Feature/Support/CachedValuesTest.php.
     */
    'serializable_classes' => false,

];
