<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores a long string deflated and base64-encoded in a text column — an
 * email's HTML shrinks to a fraction of its size. Null stays null.
 */
class CompressedText implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $raw = base64_decode((string) $value, true);
        $text = $raw === false ? false : @gzinflate($raw);

        return $text === false ? null : $text;
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value === null ? null : base64_encode((string) gzdeflate((string) $value, 9));
    }
}
