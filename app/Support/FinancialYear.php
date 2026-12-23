<?php

namespace App\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** India's financial year, April to March, on the shop's calendar. */
final class FinancialYear
{
    /** 1 April of the year $date falls in. $date is a calendar date. */
    public static function start(CarbonInterface $date): Carbon
    {
        return Carbon::create($date->month >= 4 ? $date->year : $date->year - 1, 4, 1);
    }

    /** "26-27" for a moment as the database has it (UTC). */
    public static function label(CarbonInterface $moment): string
    {
        $start = self::start($moment->copy()->setTimezone(config('app.business_timezone', 'Asia/Kolkata')));

        return $start->format('y').'-'.$start->addYear()->format('y');
    }
}
