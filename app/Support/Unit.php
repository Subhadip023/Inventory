<?php

namespace App\Support;

/** What one unit of stock is. A bill must say "10 Strip", not just "10". */
final class Unit
{
    public const ALL = ['Strip', 'Tablet', 'Capsule', 'Bottle', 'Tube', 'Vial', 'Ampoule', 'Sachet', 'Packet', 'Box', 'Piece'];

    /** Used until the shop picks one for the product. */
    private const BY_CATEGORY = [
        'tablet' => 'Strip', 'capsule' => 'Strip',
        'syrup' => 'Bottle', 'suspension' => 'Bottle', 'drops' => 'Bottle', 'lotion' => 'Bottle',
        'ointment' => 'Tube', 'gel' => 'Tube', 'cream' => 'Tube',
        'injection' => 'Vial', 'powder' => 'Packet',
    ];

    public static function forCategory(?string $category): string
    {
        return self::BY_CATEGORY[strtolower(trim((string) $category))] ?? 'Piece';
    }
}
