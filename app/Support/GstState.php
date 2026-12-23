<?php

namespace App\Support;

/** States by their GST code, the first two digits of a GSTIN. The browser reads the same list. */
final class GstState
{
    /** @return array<string, string> code => name */
    public static function all(): array
    {
        static $states;

        return $states ??= array_column(json_decode(file_get_contents(resource_path('js/data/gstStates.json')), true), 'name', 'code');
    }

    public static function name(?string $code): ?string
    {
        return self::all()[$code ?? ''] ?? null;
    }

    /** "West Bengal (19)", as GST bills show it. */
    public static function label(?string $code): ?string
    {
        $name = self::name($code);

        return $name ? "{$name} ({$code})" : null;
    }

    public static function fromGstin(?string $gstin): ?string
    {
        $code = substr((string) $gstin, 0, 2);

        return self::name($code) ? $code : null;
    }

    public static function fromName(?string $name): ?string
    {
        return array_flip(array_map('strtolower', self::all()))[strtolower(trim((string) $name))] ?? null;
    }
}
