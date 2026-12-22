<?php

namespace App\Support;

use Closure;

/**
 * GST slabs for goods after the rate rationalisation of 22 Sep 2025.
 * The general 12% and 28% slabs were removed. 0.25% and 3% remain for special goods.
 */
final class Gst
{
    public const SLABS = [0, 0.25, 3, 5, 18, 40];

    /** GSTIN: 2-digit state code, then 13 letters or digits. */
    public const GSTIN_REGEX = '/^[0-9]{2}[A-Z0-9]{13}$/';

    public const GSTIN_MESSAGE = 'GSTIN must be 15 characters, e.g. 19ABCDE1234F1Z5.';

    public static function isSlab(mixed $value): bool
    {
        if (! is_numeric($value)) {
            return false;
        }
        foreach (self::SLABS as $slab) {
            if (abs((float) $value - $slab) < 0.0001) {
                return true; // "5", "5.0" and "5.00" are all 5%
            }
        }

        return false;
    }

    /** Trimmed and upper-cased GSTIN, or null when blank. */
    public static function normalizeGstin(mixed $value): ?string
    {
        $gstin = is_scalar($value) ? strtoupper(trim((string) $value)) : '';

        return $gstin === '' ? null : $gstin;
    }

    /** Validation rule: the value must be a current slab. */
    public static function slabRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (! self::isSlab($value)) {
                $fail('Use a current GST slab: '.implode('%, ', self::SLABS).'%.');
            }
        };
    }
}
