<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

class HsnGstRate extends Model
{
    protected $fillable = ['hsn_prefix', 'gst_rate', 'description', 'effective_from'];

    protected $casts = [
        'gst_rate' => 'float',
        'effective_from' => 'date:Y-m-d',
    ];

    /** Digits only, e.g. "3004 90 99" -> "30049099". */
    public static function normalize(?string $hsn): string
    {
        return preg_replace('/\D/', '', (string) $hsn);
    }

    /**
     * The rule for an HSN code on a date: longest matching prefix, latest effective date.
     */
    public static function ruleFor(?string $hsn, ?string $date = null): ?self
    {
        $hsn = self::normalize($hsn);
        if ($hsn === '') {
            return null;
        }

        $prefixes = [];
        for ($i = strlen($hsn); $i >= 2; $i--) {
            $prefixes[] = substr($hsn, 0, $i);
        }

        return self::pick(self::whereIn('hsn_prefix', $prefixes)->get(), $hsn, $date);
    }

    /**
     * Same choice as ruleFor() but from rules already loaded, for checking many products at once.
     */
    public static function pick(\Illuminate\Support\Collection $rules, ?string $hsn, ?string $date = null): ?self
    {
        $hsn = self::normalize($hsn);
        if ($hsn === '') {
            return null;
        }
        $date ??= Carbon::today()->toDateString();

        return $rules
            ->filter(fn (self $r) => str_starts_with($hsn, $r->hsn_prefix) && $r->effective_from->toDateString() <= $date)
            ->sortByDesc(fn (self $r) => sprintf('%02d|%s', strlen($r->hsn_prefix), $r->effective_from->toDateString()))
            ->first();
    }

    public static function suggest(?string $hsn, ?string $date = null): ?float
    {
        return self::ruleFor($hsn, $date)?->gst_rate;
    }
}
