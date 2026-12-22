/**
 * Client-side preview of App\Services\BillCalculator and the FEFO allocation in
 * OrderController. The server recalculates everything; this only shows the
 * cashier what the bill will be. Keep the two in sync.
 */

/** Round half away from zero to 2 decimals, like PHP round($x, 2). */
export const round2 = (x) => {
    const sign = x < 0 ? -1 : 1;
    return (sign * Math.round(Number(`${Math.abs(x)}e2`))) / 100;
};

/** Split a quantity across batches in the given (FEFO) order. */
export function allocate(batches, quantity) {
    const parts = [];
    let remaining = quantity;
    for (const batch of batches) {
        if (remaining <= 0) break;
        const take = Math.min(remaining, batch.quantity);
        if (take > 0) parts.push({ batch, quantity: take });
        remaining -= take;
    }
    return { parts, shortBy: Math.max(0, remaining) };
}

export function lineAmounts(rate, quantity, gstRate, discountPercent, pricesIncludeTax) {
    const gross = round2(rate * quantity);
    const discount = round2((gross * discountPercent) / 100);
    const afterDiscount = gross - discount;

    let taxable;
    let tax;
    let total;
    if (pricesIncludeTax) {
        total = round2(afterDiscount);
        taxable = round2((total * 100) / (100 + gstRate));
        tax = round2(total - taxable);
    } else {
        taxable = round2(afterDiscount);
        tax = round2((taxable * gstRate) / 100);
        total = round2(taxable + tax);
    }
    return { gross, discount, taxable, tax, total };
}

/** Same rule as BillProfitService::losesMoney. An unknown cost never counts as a loss. */
export const losesMoney = (taxable, quantity, unitCost) =>
    unitCost !== null && unitCost !== undefined && taxable < round2(unitCost * quantity);

export function billTotals(lines) {
    const sum = (key) => round2(lines.reduce((s, l) => s + l[key], 0));
    const exact = sum('total');
    const net = Math.sign(exact) * Math.round(Math.abs(exact));
    return {
        subTotal: sum('gross'),
        discount: sum('discount'),
        taxable: sum('taxable'),
        tax: sum('tax'),
        roundOff: round2(net - exact),
        net,
    };
}
