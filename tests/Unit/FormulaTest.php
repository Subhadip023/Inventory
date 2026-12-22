<?php

namespace Tests\Unit;

use App\Models\PricingFormula;
use App\Support\Pricing\Formula;
use App\Support\Pricing\FormulaException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FormulaTest extends TestCase
{
    private const TIERED = '=ROUND(IF(MRP/Cost >= 6, Cost*1.35, IF(MRP/Cost >= 3, Cost*1.18, Cost*1.10)) * 2, 0) / 2';

    public static function results(): array
    {
        return [
            ['2 + 3 * 4', 14.0], ['(2 + 3) * 4', 20.0], ['10 - 4 - 3', 3.0], ['100 / 10 / 2', 5.0],
            ['-2 * -3', 6.0], ['--2', 2.0], ['10 - -2', 12.0], ['200 * 10%', 20.0], ['.5 * 4', 2.0],
            ['mrp + Cost + GST', 180.0], ['MRP_EX_GST', 100.0],
            ['IF(2 > 1, 10, 20)', 10.0], ['IF(2 < 1, 10, 20)', 20.0], ['IF(1 <> 1, 1, 2)', 2.0], ['IF(1 = 1, 1, 2)', 1.0],
            ['IF(0.3/0.1 >= 3, 1, 2)', 1.0], ['IF(0.1+0.2 > 0.3, 1, 2)', 2.0],
            ['IF(AND(1 < 2, 2 < 3), 1, 0)', 1.0], ['IF(OR(1 > 2, 2 > 3), 1, 0)', 0.0],
            ['IF(1 = 1, 5, 1/0)', 5.0], // the other side is not worked out
            ['MIN(3, 1, 2)', 1.0], ['MAX(3, 1, 2)', 3.0],
            ['ROUND(2.345, 2)', 2.35], ['ROUND(2.5)', 3.0], ['ROUND(1234, -2)', 1200.0],
            ['ROUNDUP(2.301, 1)', 2.4], ['ROUNDUP(1.1*30)', 33.0], ['ROUNDDOWN(2.39, 1)', 2.3], ['ROUNDUP(-2.1)', -3.0],
        ];
    }

    #[DataProvider('results')]
    public function test_works_out(string $formula, float $expected): void
    {
        $values = ['MRP' => 105.0, 'COST' => 70.0, 'GST' => 5.0, 'MRP_EX_GST' => 100.0];
        $this->assertEqualsWithDelta($expected, Formula::parse($formula)->evaluate($values), 1e-9);
    }

    public static function mistakes(): array
    {
        return array_map(fn ($f) => [$f], [
            '', '=', '1 +', '* 2', '(1 + 2', '1 + 2)', '1 2', 'PRICE * 2', 'IF(1, 2)', 'ROUND()', 'ROUND(1, 2, 3)', 'MIN',
            'COST > 5', 'AND(1, 1)', '1 < 2 < 3', 'COST; 1', '"text"', '1..2', 'COST ^ 2', '₹5',
            'phpinfo()', 'system(1)', '`id`', '$x', 'COST->delete()', 'App\Models\User', '__construct(1)',
            str_repeat('(', 200).'1'.str_repeat(')', 200), str_repeat('1+', 300).'1',
        ]);
    }

    #[DataProvider('mistakes')]
    public function test_rejects(string $formula): void
    {
        $this->expectException(FormulaException::class);
        Formula::parse($formula);
    }

    public static function rates(): array
    {
        return [
            'tier 35%' => [self::TIERED, 105, 15, 20.5],
            'tier 18%' => [self::TIERED, 105, 30, 35.5],
            'exactly 3 is the 18% tier' => [self::TIERED, 105, 35, 41.5],
            'tier 10%' => [self::TIERED, 105, 70, 77.0],
            'capped at MRP without GST' => [self::TIERED, 105, 95, 100.0],
            'rounded below cost is still used' => [self::TIERED, 3, 1.10, 1.0],
            'rounded to zero is not usable' => [self::TIERED, 0.5, 0.2, null],
            'no cost' => [self::TIERED, 105, null, null],
            'zero cost' => [self::TIERED, 105, 0, null],
            'no MRP needed, so no cap' => ['COST * 1.1', null, 95, 104.5],
            'negative' => ['COST - MRP', 105, 70, null],
            'divides by zero' => ['COST / (MRP - 105)', 105, 70, null],
            'too large to bill' => ['COST * 99999999', null, 70, null],
        ];
    }

    #[DataProvider('rates')]
    public function test_rate_for_a_batch(string $formula, ?float $mrp, ?float $cost, ?float $expected): void
    {
        $this->assertSame($expected, (new PricingFormula(['expression' => $formula]))->rateFor($mrp, $cost, 5));
    }
}
