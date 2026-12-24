<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\CashEntry;
use App\Models\Order;
use App\Models\OrderReturn;
use App\Models\Shop;
use App\Support\OrderFilters;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What a shop really earned in a month: profit on its bills, less its expenses.
 * Medicine costs count when it is sold, not when it is bought, and sales are
 * without GST. Months are the shop's calendar months, written 2026-12.
 */
class MonthlyProfitService
{
    /** Spending that is not a cost of the month, and why. */
    private const NOT_A_COST = [
        'Security deposit' => 'You get it back',
        'Furniture and equipment' => 'It lasts for years',
        'Tax' => 'GST is not part of your sales here, and income tax is paid out of profit',
    ];

    public function __construct(private BillProfitService $bills)
    {
    }

    public function forMonth(Shop $shop, string $month): array
    {
        [$from, $to] = self::days($month);
        $timed = fn ($q) => $q->where('shop_id', $shop->id)
            ->where('created_at', '>=', OrderFilters::startOfDay($from))->where('created_at', '<', OrderFilters::startOfDay($to, 1));
        // Returns count in the month they happen, as on the Orders page.
        $bills = $this->bills->summary($shop->id, $timed(Order::query()), $timed(OrderReturn::query()));

        $entries = fn (string $kind) => CashEntry::where('shop_id', $shop->id)->where('kind', $kind)
            ->whereDate('entry_on', '>=', $from)->whereDate('entry_on', '<=', $to);
        $spent = $entries(CashEntry::EXPENSE)->groupBy('category')->selectRaw('category, -SUM(amount) as total')->toBase()->get()
            ->map(fn ($e) => ['category' => $e->category, 'total' => round((float) $e->total, 2), 'why_not' => self::NOT_A_COST[$e->category] ?? null])
            ->sortByDesc('total');
        // Paying a debt back is not a cost; the interest on it is.
        $interest = round((float) $entries(CashEntry::REPAYMENT)->sum('interest'), 2);
        if ($interest > 0) {
            $spent->push(['category' => 'Loan and card interest', 'total' => $interest, 'why_not' => null]);
        }
        [$apart, $expenses] = $spent->partition(fn ($e) => $e['why_not'] !== null);
        $countDifference = round((float) $entries(CashEntry::COUNT)->sum('amount'), 2);

        $total = round($expenses->sum('total'), 2);
        $profit = round($bills['profit'] - $total + $countDifference, 2);

        return [
            'month' => $month,
            'bills' => $bills,
            'expenses' => $expenses->values(),
            'expenses_total' => $total,
            // Cash found short (negative) or extra when it was counted.
            'count_difference' => $countDifference,
            'profit' => $profit,
            'margin' => $bills['sales'] > 0 ? round($profit / $bills['sales'] * 100, 1) : null,
            'not_a_cost' => $apart->values(),
        ];
    }

    /** What stock that expired in this month, and is still here, cost to buy. */
    public function expiredStock(Shop $shop, string $month): float
    {
        [$from, $to] = self::days($month);

        return round((float) Batch::where('shop_id', $shop->id)->inStock()
            ->whereDate('expiry_date', '>=', $from)->whereDate('expiry_date', '<=', $to)
            ->whereDate('expiry_date', '<', Batch::today()->toDateString())
            ->sum(DB::raw('quantity * COALESCE(purchase_price, 0)')), 2);
    }

    /** Months with something to show, newest first; five years at most. */
    public function months(Shop $shop): array
    {
        $bill = Order::where('shop_id', $shop->id)->min('created_at');
        $entry = CashEntry::where('shop_id', $shop->id)->min('entry_on');
        $current = self::current();
        $first = min(array_filter([$bill ? substr(OrderFilters::dayOf($bill), 0, 7) : null, $entry ? substr($entry, 0, 7) : null, $current]));

        return self::back($current, 60, $first);
    }

    public static function current(): string
    {
        return Batch::today()->format('Y-m');
    }

    /** This month and the ones before it, newest first, but none before $first. */
    public static function back(string $month, int $count, string $first): array
    {
        $day = Carbon::createFromFormat('!Y-m', $month);

        return collect(range(0, $count - 1))->map(fn ($n) => $day->copy()->subMonths($n)->format('Y-m'))
            ->filter(fn ($m) => $m >= $first)->values()->all();
    }

    /** @return array{0: string, 1: string} first and last day */
    private static function days(string $month): array
    {
        $day = Carbon::createFromFormat('!Y-m', $month);

        return [$day->toDateString(), $day->endOfMonth()->toDateString()];
    }
}
