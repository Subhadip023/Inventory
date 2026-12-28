import React, { useEffect, useMemo, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import Select from 'react-select';
import { Button, TextInput } from 'flowbite-react';
import { HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import FormSelect from '@/Components/Form/FormSelect';
import { allocate, billTotals, lineAmounts, losesMoney, MAX_DISCOUNT, round2, shareDiscount } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';

const emptyRow = () => ({ productId: null, quantity: 1 });

const expiryShort = (date) => (date ? `${date.slice(5, 7)}/${date.slice(2, 4)}` : 'no exp');

const SummaryRow = ({ label, value, strong = false, tone = '' }) => (
    <div className={`flex justify-between py-1 ${strong ? 'text-lg font-bold border-t border-slate-300 dark:border-slate-600 mt-1 pt-2' : 'text-sm'} ${tone}`}>
        <span>{label}</span>
        <span className="font-mono">{value}</span>
    </div>
);

const Create = ({ products, customers, pricesIncludeTax, shopType, isWholesale = false, gstRegistered = true, wholesaleMargin = 0, pricesFromCost = false, usesFormula = false, canOverrideCredit = false, canManageProfit = false, copy = null }) => {
    const [rows, setRows] = useState(copy?.items.length ? copy.items.map((i) => ({ productId: i.product_id, quantity: i.quantity })) : [emptyRow()]);
    const [customerId, setCustomerId] = useState(copy?.customer_id ?? null);
    const [discount, setDiscount] = useState(String(copy?.discount ?? 0));
    const [discountType, setDiscountType] = useState(copy?.discount_type ?? 'percent');
    const [paid, setPaid] = useState('');
    const [paidTouched, setPaidTouched] = useState(false);
    const [mode, setMode] = useState('cash');
    const [reference, setReference] = useState('');
    const [overrideCredit, setOverrideCredit] = useState(false);
    const [approveBelowCost, setApproveBelowCost] = useState(false);

    const form = useForm({});

    const productById = useMemo(() => Object.fromEntries(products.map((p) => [p.id, p])), [products]);
    const customer = customers.find((c) => c.id === customerId) || null;
    const inRupees = discountType === 'amount';
    const discountGiven = Math.min(inRupees ? Infinity : MAX_DISCOUNT, round2(Math.max(0, Number(discount) || 0)));

    // Price every row the way the server will: FEFO batches, each at its own rate.
    const unpriced = rows.map((row) => {
        const product = productById[row.productId];
        if (!product) return { row, product: null, parts: [], shortBy: 0, missingPrice: false };
        const qty = Math.max(0, Math.floor(Number(row.quantity) || 0));
        const { parts, shortBy } = allocate(product.batches, qty);
        const missingPrice = parts.some((p) => p.batch.rate === null);
        return { row, product, parts, shortBy, missingPrice, qty };
    });
    const grossOf = (p) => round2(p.batch.rate * p.quantity);
    const gross = unpriced.flatMap((r) => (r.missingPrice ? [] : r.parts.map(grossOf)));
    // Never below zero on screen; too large a discount is refused below.
    const shares = inRupees ? shareDiscount(gross, Math.min(discountGiven, round2(gross.reduce((s, g) => s + g, 0)))) : [];
    let next = 0;
    const priced = unpriced.map((r) => ({
        ...r,
        lines: r.missingPrice ? [] : r.parts.map((p) => lineAmounts(p.batch.rate, p.quantity, r.product.gst_rate, discountGiven, pricesIncludeTax, shares[next++])),
    }));

    const totals = billTotals(priced.flatMap((p) => p.lines));
    // Money the customer already has with the shop covers the bill first.
    const advance = customer ? Math.max(0, -customer.balance) : 0;
    const toPay = round2(Math.max(0, totals.net - advance));
    const paidAmount = paidTouched ? round2(Number(paid) || 0) : toPay;
    // More than the bill pays off the customer's earlier bills.
    const owed = customer?.owed ?? 0;
    const forThisBill = Math.min(paidAmount, totals.net);
    const forOldBills = round2(paidAmount - forThisBill);
    const due = round2(totals.net - forThisBill);
    const fromAdvance = Math.min(advance, Math.max(0, due));

    // Keep "paid" following the total until the cashier edits it.
    useEffect(() => {
        if (!paidTouched) setPaid(totals.net ? toPay.toFixed(2) : '');
    }, [totals.net, toPay, paidTouched]);

    const problems = [];
    priced.forEach(({ product, shortBy, missingPrice }) => {
        if (product && shortBy > 0) problems.push(`${product.name}: only ${product.batches.reduce((s, b) => s + b.quantity, 0)} in stock.`);
        if (product && missingPrice) problems.push(`${product.name}: a batch has no ${isWholesale ? 'wholesale rate or ' : 'selling price or '}MRP.`);
    });
    if (forOldBills > owed) {
        problems.push(owed > 0
            ? `Paid amount is more than ${customer.name} owes: ${formatCurrency(totals.net)} for this bill and ${formatCurrency(owed)} for earlier ones.`
            : 'Paid amount is more than the bill total.');
    }
    if (inRupees && totals.subTotal > 0 && discountGiven > round2((totals.subTotal * MAX_DISCOUNT) / 100)) problems.push(`The discount is more than ${MAX_DISCOUNT}% of the bill.`);
    if (isWholesale && !customer) problems.push('Wholesale bills need a customer. Select the buyer.');
    if (isWholesale && customer && !customer.dl_number) problems.push(`${customer.name} has no drug licence number. Add it on their customer page first.`);
    if (!isWholesale && !customer && due > 0) problems.push('Select a customer to bill on credit. Guest bills must be paid in full.');

    // Same rule as the server: credit_ceiling is null when credit is unlimited.
    const newBalance = customer ? round2(customer.balance + due) : 0;
    const ceiling = customer ? customer.credit_ceiling : null;
    const overCredit = Boolean(customer) && due > 0 && ceiling !== null && newBalance > ceiling;
    if (overCredit && !(canOverrideCredit && overrideCredit)) {
        problems.push(
            ceiling > 0
                ? `Over ${customer.name}'s credit limit. Take more payment now${canOverrideCredit ? ', or approve below' : ', or ask the owner to approve'}.`
                : `${customer.name} has no credit. Take full payment${canOverrideCredit ? ', or approve below' : ', or ask the owner to approve'}.`
        );
    }

    // Costs are only sent to people who may see profit; for others the server checks on save.
    const soldLines = priced.flatMap(({ product, parts, lines }) =>
        lines.map((line, i) => ({ name: product.name, ...parts[i], taxable: line.taxable }))
    );
    const losses = soldLines
        .filter((l) => losesMoney(l.taxable, l.quantity, l.batch.cost))
        .map((l) => ({ ...l, loss: round2(l.batch.cost * l.quantity - l.taxable) }));
    const costUnknown = soldLines.some((l) => l.batch.cost === null);
    const profit = round2(soldLines.reduce((s, l) => s + l.taxable - round2((l.batch.cost ?? 0) * l.quantity), 0));
    if (losses.length > 0 && !approveBelowCost) problems.push('Something on this bill sells below cost. Lower the discount, or approve below.');

    const filledRows = priced.filter((p) => p.product && p.qty > 0);
    const canSave = filledRows.length > 0 && problems.length === 0 && !form.processing;

    const setRow = (index, patch) => setRows((rs) => rs.map((r, i) => (i === index ? { ...r, ...patch } : r)));
    const addRow = () => setRows((rs) => [...rs, emptyRow()]);
    const removeRow = (index) => setRows((rs) => (rs.length === 1 ? [emptyRow()] : rs.filter((_, i) => i !== index)));

    const usedIds = rows.map((r) => r.productId).filter(Boolean);
    const optionsFor = (row) =>
        products
            .filter((p) => !usedIds.includes(p.id) || p.id === row.productId)
            .map((p) => ({
                value: p.id,
                label: `${p.name}${p.manufacturer ? ` · ${p.manufacturer}` : ''}`,
                stock: p.batches.reduce((s, b) => s + b.quantity, 0),
            }));

    // Wholesalers may only supply licensed buyers, so there is no guest sale.
    const customerOptions = [
        ...(isWholesale ? [] : [{ value: null, label: 'Guest (cash sale)' }]),
        ...customers.map((c) => ({
            value: c.id,
            label: [c.name, c.phone, isWholesale ? (c.dl_number ? `DL ${c.dl_number}` : 'no DL') : null].filter(Boolean).join(' · '),
        })),
    ];

    const save = () => {
        form.transform(() => ({
            customer_id: customerId,
            customer_request_id: customerId === copy?.customer_id ? copy?.request?.id ?? null : null,
            items: filledRows.map(({ row, qty }) => ({ product: { value: row.productId }, quantity: qty })),
            discount_type: discountType,
            discount: discountGiven,
            paid_amount: paidAmount,
            payment_mode: mode,
            payment_reference: reference || null,
            override_credit: overCredit && overrideCredit,
            approve_below_cost: losses.length > 0 && approveBelowCost,
        }));
        form.post(route('orders.store'), { preserveScroll: true });
    };

    return (
        <DashboardLayout head="New Bill">
            <CardContainer className="w-full">
                <div className="flex flex-wrap items-center justify-between gap-2 mt-4 mb-6">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">New Bill</h1>
                        <div className="text-sm text-slate-500 dark:text-slate-400">
                            {shopType} shop · {gstRegistered ? `prices ${pricesIncludeTax ? 'include GST' : 'exclude GST (GST added on top)'}` : 'GST not charged'} · stock is taken from the earliest-expiring batch first
                            {!isWholesale && usesFormula && <> · batches without a selling price are billed at the shop's pricing formula</>}
                            {isWholesale && <> · batches without a wholesale rate are billed at {usesFormula ? "the shop's pricing formula" : pricesFromCost ? "the shop's markup on cost" : `MRP less GST and ${wholesaleMargin}%`}</>}
                        </div>
                        {!gstRegistered && (
                            <div className="mt-1 text-sm text-amber-600 dark:text-amber-400">
                                This shop has no GSTIN, so no GST is charged. GST paid on purchases cannot be claimed back: check that your rates cover it.
                            </div>
                        )}
                    </div>
                    <Link href={route('orders.index')} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">Back to orders</Link>
                </div>

                {copy && (
                    <div className="mb-6 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-800 dark:border-blue-800 dark:bg-blue-900/30 dark:text-blue-300">
                        {copy.order_id
                            ? <>Copied from Bill {copy.bill_no}. Fix what was wrong, then save. Prices are today's.</>
                            : <>For phone order {copy.request.number}. Check it, then save. What you leave out stays waiting.</>}
                        {copy.request?.note && <div>Note: {copy.request.note}</div>}
                        {copy.promised?.length > 0 && <div>Price promised: {copy.promised.map((p) => `${p.name} ${formatCurrency(p.promised_price)}`).join(', ')}. The bill uses your shop's prices.</div>}
                        {copy.missing.length > 0 && <div className="font-semibold">{copy.order_id ? 'Not copied (no sellable stock)' : 'Not enough stock, left out'}: {copy.missing.join(', ')}</div>}
                        {copy.request && customerId !== copy.customer_id && <div className="font-semibold text-red-600 dark:text-red-400">You changed the customer, so this bill won't count for the phone order.</div>}
                    </div>
                )}

                {/* Customer */}
                <div className="mb-6 max-w-md">
                    <label htmlFor="customer" className="block mb-2 text-sm font-medium text-slate-900 dark:text-white">Customer</label>
                    <Select
                        inputId="customer"
                        options={customerOptions}
                        value={customerOptions.find((o) => o.value === customerId) || null}
                        onChange={(o) => setCustomerId(o.value)}
                        placeholder={isWholesale ? 'Search buyer (required)...' : 'Search customer...'}
                        classNamePrefix="react-select"
                    />
                    {customer && isWholesale && (
                        <div className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                            Drug licence:{' '}
                            {customer.dl_number ? (
                                <span className="font-mono font-semibold">{customer.dl_number}</span>
                            ) : (
                                <Link href={route('customers.show', customer.id)} className="font-semibold text-red-600 dark:text-red-400 underline">missing, add it</Link>
                            )}
                        </div>
                    )}
                    {customer && (
                        <div className="mt-2 text-sm text-slate-600 dark:text-slate-300">
                            Current balance:{' '}
                            <span className={customer.balance > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'font-semibold text-green-600 dark:text-green-400'}>
                                {formatCurrency(Math.abs(customer.balance))} {customer.balance > 0 ? 'due' : customer.balance < 0 ? 'advance' : ''}
                            </span>
                            {customer.credit_ceiling === null
                                ? null
                                : customer.credit_ceiling > 0
                                  ? <> · Credit limit {formatCurrency(customer.credit_ceiling)}</>
                                  : <> · No credit (pay in full)</>}
                        </div>
                    )}
                    {customer?.interstate && (
                        <div className={`mt-2 text-sm ${gstRegistered ? 'text-slate-600 dark:text-slate-300' : 'text-red-600 dark:text-red-400'}`}>
                            {gstRegistered
                                ? <>Buyer is in {customer.state}: this bill charges IGST.</>
                                : <>Buyer is in {customer.state}. Selling goods to another state needs GST registration, and this shop has no GSTIN.</>}
                        </div>
                    )}
                    {customer && isWholesale && !customer.state && (
                        <div className="mt-2 text-sm text-amber-700 dark:text-amber-400">
                            No state saved, so this bill is made as a sale in your own state.{' '}
                            <Link href={route('customers.show', customer.id)} className="underline">Add their state</Link> if that is wrong.
                        </div>
                    )}
                    {products.length === 0 && (
                        <div className="mt-3 text-sm text-amber-700 dark:text-amber-400">
                            No sellable stock. <Link href={route('batches.index')} className="underline">Add stock batches</Link> first.
                        </div>
                    )}
                </div>

                {/* Items */}
                <div className="overflow-x-auto">
                    {/* On a phone each line is a small card; from lg up it is a table. */}
                    <table className="block w-full text-sm lg:table">
                        <thead className="hidden lg:table-header-group">
                            <tr className="border-b border-slate-200 dark:border-slate-700 text-left text-xs uppercase text-slate-500 dark:text-slate-400">
                                <th className="py-2 pr-2 w-[34%]">Product</th>
                                <th className="py-2 px-2 w-24">Qty</th>
                                <th className="py-2 px-2">Batch · Exp · Rate</th>
                                <th className="py-2 px-2 text-right">GST</th>
                                <th className="py-2 px-2 text-right">Amount</th>
                                <th className="py-2 pl-2 w-10" />
                            </tr>
                        </thead>
                        <tbody className="block lg:table-row-group">
                            {priced.map(({ row, product, parts, lines, shortBy }, index) => {
                                const stock = product ? product.batches.reduce((s, b) => s + b.quantity, 0) : 0;
                                const amount = lines.reduce((s, l) => s + l.total, 0);
                                return (
                                    <tr key={index} className="relative flex flex-wrap items-start gap-x-3 border-b border-slate-200 py-2 align-top dark:border-slate-700 lg:table-row">
                                        <td className="block w-full py-2 pr-9 lg:table-cell lg:w-auto lg:pr-2">
                                            <Select
                                                aria-label="Product"
                                                options={optionsFor(row)}
                                                value={optionsFor(row).find((o) => o.value === row.productId) || null}
                                                onChange={(o) => setRow(index, { productId: o.value })}
                                                formatOptionLabel={(o, { context }) =>
                                                    context === 'menu' ? (
                                                        <div className="flex justify-between gap-2">
                                                            <span>{o.label}</span>
                                                            <span className="text-xs text-slate-500 dark:text-slate-400">{o.stock} in stock</span>
                                                        </div>
                                                    ) : (
                                                        o.label
                                                    )
                                                }
                                                placeholder="Search product..."
                                                classNamePrefix="react-select"
                                                menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                                styles={{ menuPortal: (base) => ({ ...base, zIndex: 50 }) }}
                                            />
                                        </td>
                                        <td className="block w-24 py-2 lg:table-cell lg:px-2">
                                            <TextInput
                                                aria-label="Quantity"
                                                type="number"
                                                min={1}
                                                max={stock || undefined}
                                                value={row.quantity}
                                                color={shortBy > 0 ? 'failure' : 'gray'}
                                                onChange={(e) => setRow(index, { quantity: e.target.value })}
                                                onKeyDown={(e) => {
                                                    if (e.key === 'Enter') {
                                                        e.preventDefault();
                                                        addRow();
                                                    }
                                                }}
                                            />
                                            {product && <div className={`mt-1 text-xs ${shortBy > 0 ? 'text-red-600 dark:text-red-400' : 'text-slate-500 dark:text-slate-400'}`}>of {stock} {product.unit}</div>}
                                        </td>
                                        <td className="block min-w-0 grow basis-[calc(100%-6.75rem)] py-2 font-mono text-xs leading-6 lg:table-cell lg:px-2">
                                            {parts.length === 0 && <span className="text-slate-400">—</span>}
                                            {parts.map(({ batch, quantity }) => (
                                                <div key={batch.id}>
                                                    {batch.batch_no} · {expiryShort(batch.expiry_date)} · {quantity} ×{' '}
                                                    {batch.rate === null ? <span className="text-red-600 dark:text-red-400">no price</span> : formatCurrency(batch.rate)}
                                                    {batch.below_cost && <span className="ml-1 text-red-600 dark:text-red-400">below cost</span>}
                                                    {['cost_plus_markup', 'custom_formula'].includes(batch.rate_source) && (
                                                        <span className="ml-1 text-amber-600 dark:text-amber-400" title={`No ${isWholesale ? 'wholesale rate' : 'selling price'} on this batch: worked out by the shop's pricing method`}>est.</span>
                                                    )}
                                                    {batch.rate_source === 'mrp_less_margin' && (
                                                        <span className="ml-1 text-amber-600 dark:text-amber-400" title={`No wholesale rate on this batch: MRP without GST, less ${wholesaleMargin}%`}>est.</span>
                                                    )}
                                                </div>
                                            ))}
                                        </td>
                                        <td className="block w-24 font-mono text-xs leading-6 lg:table-cell lg:w-auto lg:px-2 lg:py-2 lg:text-right">
                                            {product && <><span className="lg:hidden">GST </span>{product.gst_rate}%</>}
                                        </td>
                                        <td className="ml-auto block text-right font-mono font-semibold leading-6 lg:table-cell lg:px-2 lg:py-2">{lines.length ? formatCurrency(amount) : ''}</td>
                                        <td className="absolute right-0 top-2 lg:static lg:table-cell lg:py-2 lg:pl-2">
                                            <button type="button" onClick={() => removeRow(index)} title="Remove line" className="mt-4 lg:mt-2 text-slate-400 hover:text-red-600">
                                                <HiTrash className="h-5 w-5" />
                                            </button>
                                        </td>
                                    </tr>
                                );
                            })}
                        </tbody>
                    </table>
                </div>

                {usedIds.length < products.length && (
                    <Button color="light" size="sm" className="mt-3" onClick={addRow}>
                        <HiPlus className="mr-1 h-4 w-4" /> Add product
                    </Button>
                )}

                {/* Totals & payment */}
                <div className="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-2">
                    <div className="space-y-4">
                        <div className="grid grid-cols-2 gap-4">
                            <div>
                                <label htmlFor="discount" className="block mb-2 text-sm font-medium text-slate-900 dark:text-white">Bill discount</label>
                                <div className="flex gap-1">
                                    <TextInput id="discount" className="min-w-0 grow" type="number" min={0} max={inRupees ? undefined : MAX_DISCOUNT} value={discount} onChange={(e) => setDiscount(e.target.value)} />
                                    {/* Back to 0 on a change: 10% must not turn into ₹10. */}
                                    <select
                                        aria-label="Discount in"
                                        value={discountType}
                                        onChange={(e) => {
                                            setDiscountType(e.target.value);
                                            setDiscount('0');
                                        }}
                                        className="rounded-lg border-gray-300 bg-gray-50 py-2 pl-2 pr-8 text-sm text-slate-900 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                                    >
                                        <option value="percent">%</option>
                                        <option value="amount">₹</option>
                                    </select>
                                </div>
                            </div>
                            <div>
                                <label htmlFor="paid" className="block mb-2 text-sm font-medium text-slate-900 dark:text-white">Amount paid now (₹)</label>
                                <TextInput
                                    id="paid"
                                    type="number"
                                    min={0}
                                    value={paid}
                                    onChange={(e) => {
                                        setPaidTouched(true);
                                        setPaid(e.target.value);
                                    }}
                                />
                                {paidTouched && (
                                    <button type="button" className="mt-1 text-xs text-blue-600 dark:text-blue-400 hover:underline" onClick={() => setPaidTouched(false)}>
                                        Pay full amount
                                    </button>
                                )}
                                {owed > 0 && (
                                    <button
                                        type="button"
                                        className="mt-1 block text-left text-xs text-blue-600 dark:text-blue-400 hover:underline"
                                        onClick={() => {
                                            setPaidTouched(true);
                                            setPaid(round2(totals.net + owed).toFixed(2));
                                        }}
                                    >
                                        Pay old bills too ({formatCurrency(round2(totals.net + owed))})
                                    </button>
                                )}
                            </div>
                            <FormSelect
                                id="payment_mode"
                                label="Payment mode"
                                options={[{ id: 'cash', name: 'Cash' }, { id: 'online', name: 'Online / UPI' }]}
                                value={mode}
                                onChange={(e) => setMode(e.target.value)}
                            />
                            <div className="my-2">
                                <label className="block mb-2 text-sm font-medium text-slate-900 dark:text-white">Reference (optional)</label>
                                <TextInput value={reference} placeholder="UPI / txn ID" onChange={(e) => setReference(e.target.value)} />
                            </div>
                        </div>

                        {problems.length > 0 && (
                            <ul className="rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300 list-disc list-inside">
                                {problems.map((p) => <li key={p}>{p}</li>)}
                            </ul>
                        )}
                        {overCredit && (
                            <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                                {ceiling > 0
                                    ? <>This bill takes {customer.name} to {formatCurrency(newBalance)}, over their credit limit of {formatCurrency(ceiling)}.</>
                                    : <>{customer.name} has no credit limit, so this bill must be paid in full ({formatCurrency(due)} is unpaid).</>}
                                {canOverrideCredit ? (
                                    <label className="mt-2 flex items-center gap-2 font-semibold">
                                        <input
                                            type="checkbox"
                                            className="rounded border-amber-400 text-amber-600 dark:text-amber-400 focus:ring-amber-500"
                                            checked={overrideCredit}
                                            onChange={(e) => setOverrideCredit(e.target.checked)}
                                        />
                                        Approve going over the limit (recorded on the bill)
                                    </label>
                                ) : (
                                    <div className="mt-1">Only the shop owner can approve this.</div>
                                )}
                            </div>
                        )}
                        {losses.length > 0 && (
                            <div className="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                                <ul>
                                    {losses.map((l) => (
                                        <li key={l.batch.id}>
                                            {l.name} (batch {l.batch.batch_no}): you lose {formatCurrency(l.loss)}. Cost {formatCurrency(l.batch.cost)} each, sold at {formatCurrency(l.taxable / l.quantity)} after discount, without GST.
                                        </li>
                                    ))}
                                </ul>
                                <label className="mt-2 flex items-center gap-2 font-semibold">
                                    <input
                                        type="checkbox"
                                        className="rounded border-amber-400 text-amber-600 dark:text-amber-400 focus:ring-amber-500"
                                        checked={approveBelowCost}
                                        onChange={(e) => setApproveBelowCost(e.target.checked)}
                                    />
                                    Approve selling below cost (recorded on the bill)
                                </label>
                            </div>
                        )}
                        {Object.values(form.errors).length > 0 && (
                            <ul className="text-sm text-red-600 dark:text-red-400 list-disc list-inside">
                                {Object.values(form.errors).map((e) => <li key={e}>{e}</li>)}
                            </ul>
                        )}
                    </div>

                    <div className="rounded-lg border border-slate-200 dark:border-slate-700 p-4 text-slate-800 dark:text-slate-100">
                        <SummaryRow label="Sub total" value={formatCurrency(totals.subTotal)} />
                        {totals.discount > 0 && <SummaryRow label={inRupees ? 'Discount' : `Discount (${discountGiven}%)`} value={`− ${formatCurrency(totals.discount)}`} />}
                        <SummaryRow label="Taxable value" value={formatCurrency(totals.taxable)} tone="text-slate-500 dark:text-slate-400" />
                        <SummaryRow
                            label={`${customer?.interstate ? 'IGST' : 'GST'}${pricesIncludeTax ? ' (included)' : ''}`}
                            value={formatCurrency(totals.tax)}
                            tone="text-slate-500 dark:text-slate-400"
                        />
                        {totals.roundOff !== 0 && <SummaryRow label="Round off" value={formatCurrency(totals.roundOff)} />}
                        <SummaryRow label="Net total" value={formatCurrency(totals.net)} strong />
                        <SummaryRow label={forOldBills > 0 ? 'Paid for this bill' : 'Paid now'} value={formatCurrency(forThisBill)} tone="text-green-600 dark:text-green-400" />
                        {forOldBills > 0 && <SummaryRow label="Paid for old bills" value={formatCurrency(forOldBills)} tone="text-green-600 dark:text-green-400" />}
                        {forOldBills > 0 && forOldBills <= owed && <SummaryRow label="Still owed on old bills" value={formatCurrency(round2(owed - forOldBills))} tone="font-semibold" />}
                        {fromAdvance > 0 && <SummaryRow label="From customer's advance" value={formatCurrency(fromAdvance)} tone="text-green-600 dark:text-green-400" />}
                        {round2(due - fromAdvance) > 0 && <SummaryRow label="Due (added to customer balance)" value={formatCurrency(round2(due - fromAdvance))} tone="text-red-600 dark:text-red-400 font-semibold" />}

                        {canManageProfit && soldLines.length > 0 && (
                            <div className="mt-2 border-t border-dashed border-slate-300 pt-2 dark:border-slate-600">
                                <SummaryRow
                                    label="Your profit (not printed)"
                                    value={costUnknown ? 'Cost missing' : `${formatCurrency(profit)}${totals.taxable > 0 ? ` · ${((profit / totals.taxable) * 100).toFixed(1)}%` : ''}`}
                                    tone={`font-semibold ${costUnknown ? 'text-slate-500 dark:text-slate-400' : profit < 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'}`}
                                />
                            </div>
                        )}

                        <Button color="green" className="mt-4 w-full" size="lg" disabled={!canSave} onClick={save}>
                            {form.processing ? 'Saving…' : `Save bill · ${formatCurrency(totals.net)}`}
                        </Button>
                    </div>
                </div>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Create;
