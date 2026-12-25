<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Casts\Attribute;

/**
 * The "Other" row is stored in English and shown in the visitor's language.
 */
trait HasOtherName
{
    protected function name(): Attribute
    {
        return Attribute::get(fn (?string $value, array $attributes) => ($attributes['is_other'] ?? false)
            ? __(self::OTHER_LABEL)
            : $value);
    }
}
