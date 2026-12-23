<?php

namespace App\Services;

use App\Models\Purchase;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use Illuminate\Support\Collection;

/**
 * What the shop owes its suppliers. Always worked out from the bills and
 * payments, so it can't drift from them.
 *
 * Money paid along with a bill covers that bill. Everything else (later
 * payments, or money paid on a bill that was cancelled) covers the oldest
 * unpaid bills first. What is left over is an advance.
 */
class SupplierAccountService
{
    /**
     * @param  iterable<int>  $supplierIds
     * @return array{balances: array<int, float>, paid: array<int, float>} balance by supplier
     *         (positive = the shop owes them, negative = an advance) and amount covered by purchase
     */
    public function settle(iterable $supplierIds): array
    {
        $ids = collect($supplierIds)->unique()->values();
        $bills = Purchase::whereIn('supplier_id', $ids)->notCancelled()->orderBy('bill_date')->orderBy('id')
            ->get(['id', 'supplier_id', 'net_amount'])->groupBy('supplier_id');
        $payments = SupplierPayment::whereIn('supplier_id', $ids)->get(['supplier_id', 'purchase_id', 'amount'])->groupBy('supplier_id');

        $balances = $paid = [];
        foreach ($ids as $id) {
            [$balances[$id], $covered] = $this->cover($bills->get($id, collect()), $payments->get($id, collect()));
            $paid += $covered;
        }

        return ['balances' => $balances, 'paid' => $paid];
    }

    public function balance(Supplier $supplier): float
    {
        return $this->settle([$supplier->id])['balances'][$supplier->id];
    }

    /** @return array{0: float, 1: array<int, float>} */
    private function cover(Collection $bills, Collection $payments): array
    {
        $own = $payments->groupBy('purchase_id')->map(fn ($rows) => (float) $rows->sum('amount'));
        $pool = (float) $payments->sum('amount');
        $covered = [];
        foreach ($bills as $bill) {
            $covered[$bill->id] = round(min((float) $bill->net_amount, $own->get($bill->id, 0)), 2);
            $pool = round($pool - $covered[$bill->id], 2);
        }
        foreach ($bills as $bill) {
            $part = min($pool, round((float) $bill->net_amount - $covered[$bill->id], 2));
            $covered[$bill->id] = round($covered[$bill->id] + $part, 2);
            $pool = round($pool - $part, 2);
        }

        return [round((float) $bills->sum('net_amount') - (float) $payments->sum('amount'), 2), $covered];
    }
}
