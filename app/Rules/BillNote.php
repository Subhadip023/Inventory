<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/** Short enough to print on a half-A4 bill (see InvoiceSheet). */
class BillNote implements ValidationRule
{
    public const MAX_LINES = 4;

    public const MAX_LINE_LENGTH = 100;

    /** Without blank lines and spaces at the ends. */
    public static function clean(string $note): string
    {
        return collect(preg_split('/\R/u', $note))->map(fn ($line) => trim($line))->filter(fn ($line) => $line !== '')->implode("\n");
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $lines = explode("\n", (string) $value);
        if (count($lines) > self::MAX_LINES) {
            $fail('Use up to '.self::MAX_LINES.' lines, so the note fits on the bill.');
        } elseif (max(array_map('mb_strlen', $lines)) > self::MAX_LINE_LENGTH) {
            $fail('Keep each line to '.self::MAX_LINE_LENGTH.' letters, so the note fits on the bill.');
        }
    }
}
