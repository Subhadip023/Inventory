import React, { useEffect, useRef, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import ReactSelect from 'react-select';
import { Button } from 'flowbite-react';
import { HiPlus } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import SupplierFormModal from '@/Components/Modal/SupplierFormModal';
import PurchaseLine from './PurchaseLine';
import { SUPPLIER_MODES } from '@/utils/paymentModes';
import { lineAmounts, round2 } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';

let nextKey = 1;
const emptyLine = (attrs = {}) => ({
    key: nextKey++, medicine: null, batch_no: '', expiry_date: '', quantity: '', free_quantity: '', rate: '', discount: '', gst_rate: 5, mrp: '', selling_price: '', ...attrs,
});

const Row = ({ label, value, strong = false }) => (
    <div className={`flex justify-between py-1 ${strong ? 'mt-1 border-t border-slate-300 pt-2 text-lg font-bold dark:border-slate-600' : 'text-sm'}`}>
        <span>{label}</span>
        <span className="font-mono">{value}</span>
    </div>
);

/** Enter a supplier's bill. Its stock goes into the batches when it is saved. */
const Create = ({ suppliers, supplierId = null, today, gstSlabs, isWholesale = false, gstRegistered = true }) => {
    const form = useForm({
        supplier_id: suppliers.some((s) => s.id === supplierId) ? supplierId : null,
        bill_no: '', bill_date: today, items: [emptyLine()], other_amount: '', net_amount: '', note: '',
        paid_amount: '', payment_mode: 'cash', payment_reference: '',
    });
    const { data, setData, errors } = form;
    const [addingSupplier, setAddingSupplier] = useState(false);

    // Choose a supplier just added from here.
    const known = useRef(suppliers.map((s) => s.id));
    useEffect(() => {
        const added = suppliers.find((s) => !known.current.includes(s.id));
        known.current = suppliers.map((s) => s.id);
        if (added) setData('supplier_id', added.id);
    }, [suppliers]);

    const amounts = data.items.map((i) => lineAmounts(Number(i.rate) || 0, Math.floor(Number(i.quantity) || 0), Number(i.gst_rate) || 0, Number(i.discount) || 0, false));
    const sum = (key) => round2(amounts.reduce((s, a) => s + a[key], 0));
    const exact = round2(sum('total') + (Number(data.other_amount) || 0));
    const difference = round2((Number(data.net_amount) || 0) - exact);
    const totalTyped = data.net_amount !== '';
    const mismatch = totalTyped && Math.abs(difference) > 1;

    const setLine = (n, patch) => setData('items', data.items.map((l, i) => (i === n ? { ...l, ...patch } : l)));
    const options = suppliers.map((s) => ({ value: s.id, label: [s.name, s.phone].filter(Boolean).join(' · ') }));

    const save = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            items: d.items.map(({ key, medicine, ...line }) => ({ ...line, universal_product_id: medicine?.value ?? null })),
        }));
        form.post(route('purchases.store'), { preserveScroll: true });
    };

    const input = (id, label, props = {}) => (
        <FormInput id={id} label={label} value={data[id]} onChange={(e) => setData(id, e.target.value)} error={errors[id]} {...props} />
    );

    return (
        <DashboardLayout head="Enter purchase bill">
            <SupplierFormModal show={addingSupplier} onClose={() => setAddingSupplier(false)} isWholesale={isWholesale} />
            <CardContainer className="w-full">
                <form onSubmit={save}>
                    <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Enter purchase bill</h1>
                            <p className="text-sm text-slate-500 dark:text-slate-400">
                                Copy it from the supplier's printed bill. Saving adds the stock to your batches.
                                {!gstRegistered && ' Your shop has no GSTIN, so the GST you pay is counted in the cost.'}
                            </p>
                        </div>
                        <Link href={route('purchases.index')} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">Back to purchases</Link>
                    </div>

                    <div className="mb-6 grid grid-cols-1 gap-x-4 md:grid-cols-3">
                        <div className="my-2">
                            <label htmlFor="supplier" className="mb-2 block text-sm font-medium text-slate-900 dark:text-white">Supplier</label>
                            <ReactSelect
                                inputId="supplier"
                                options={options}
                                value={options.find((o) => o.value === data.supplier_id) ?? null}
                                onChange={(o) => setData('supplier_id', o.value)}
                                placeholder="Search supplier..."
                                classNamePrefix="react-select"
                                menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                styles={{ menuPortal: (base) => ({ ...base, zIndex: 50 }) }}
                            />
                            {errors.supplier_id && <div className="text-red-500">{errors.supplier_id}</div>}
                            <button type="button" className="mt-1 text-xs text-blue-600 dark:text-blue-400 hover:underline" onClick={() => setAddingSupplier(true)}>Add a new supplier</button>
                        </div>
                        {input('bill_no', 'Bill no.', { placeholder: 'As printed on the bill' })}
                        {input('bill_date', 'Bill date', { type: 'date' })}
                    </div>

                    <div className="space-y-3">
                        {data.items.map((line, n) => (
                            <PurchaseLine
                                key={line.key}
                                n={n}
                                line={line}
                                total={amounts[n].total}
                                gstSlabs={gstSlabs}
                                isWholesale={isWholesale}
                                onChange={(patch) => setLine(n, patch)}
                                onRemove={() => setData('items', data.items.length === 1 ? [emptyLine()] : data.items.filter((_, i) => i !== n))}
                                error={(field) => errors[`items.${n}.${field}`]}
                            />
                        ))}
                    </div>
                    <Button type="button" color="light" size="sm" className="mt-3" onClick={() => setData('items', [...data.items, emptyLine()])}>
                        <HiPlus className="mr-1 h-4 w-4" /> Add medicine
                    </Button>

                    <div className="mt-8 grid grid-cols-1 gap-8 lg:grid-cols-2">
                        <div>
                            <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                                {input('other_amount', 'Other charges (+) or bill discount (−)', { type: 'number', placeholder: 'e.g. 50 or -100' })}
                                {input('net_amount', 'Bill total, as printed (₹)', { type: 'number', placeholder: '0.00' })}
                                {input('paid_amount', 'Paid now (₹)', { type: 'number', placeholder: '0 = on credit' })}
                                <FormSelect id="payment_mode" label="Paid by" options={SUPPLIER_MODES} value={data.payment_mode} onChange={(e) => setData('payment_mode', e.target.value)} />
                                {input('payment_reference', 'Payment reference (optional)', { placeholder: 'UPI / cheque no.' })}
                                {input('note', 'Note (optional)')}
                            </div>
                        </div>
                        <div className="h-fit rounded-lg border border-slate-200 p-4 text-slate-800 dark:border-slate-700 dark:text-slate-100">
                            {sum('discount') > 0 && <Row label="Discount" value={`− ${formatCurrency(sum('discount'))}`} />}
                            <Row label="Taxable value" value={formatCurrency(sum('taxable'))} />
                            <Row label="GST" value={formatCurrency(sum('tax'))} />
                            {Number(data.other_amount) !== 0 && <Row label="Other" value={formatCurrency(data.other_amount)} />}
                            <Row label="These lines add up to" value={formatCurrency(exact)} strong />
                            {totalTyped && !mismatch && difference !== 0 && <Row label="Round off" value={formatCurrency(difference)} />}
                            {mismatch && (
                                <p className="mt-2 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                                    The printed total is {formatCurrency(Math.abs(difference))} {difference > 0 ? 'more' : 'less'}. Check each line against the bill.
                                </p>
                            )}
                            {errors.bill && <p className="mt-2 text-sm font-semibold text-red-600 dark:text-red-400">{errors.bill}</p>}
                            {errors.items && <p className="mt-2 text-sm text-red-600 dark:text-red-400">{errors.items}</p>}
                            {Object.keys(errors).length > 0 && !errors.bill && <p className="mt-2 text-sm text-red-600 dark:text-red-400">Not saved. Fix the fields marked in red.</p>}
                            <Button type="submit" color="green" size="lg" className="mt-4 w-full" disabled={form.processing || !totalTyped || mismatch}>
                                {form.processing ? 'Saving…' : totalTyped ? 'Save bill and add stock' : 'Enter the printed total to save'}
                            </Button>
                        </div>
                    </div>
                </form>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Create;
