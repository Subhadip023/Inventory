import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { router, useForm } from '@inertiajs/react';
import { Button, Label, Textarea } from 'flowbite-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import Modal from '@/Components/Modal/Modal';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import FormInput from '@/Components/Form/FormInput';
import Icons from '@/Components/UI/Icons';
import { formatCurrency } from '@/utils/formatCurrency';
import FormulaPreview from './FormulaPreview';

const RETAIL_EXAMPLE = { name: '10% off MRP', expression: 'ROUND(MRP * 0.90, 0)' };
const TIERED_EXAMPLE = {
    name: 'Tiered markup 35/18/10',
    expression: 'ROUND(IF(MRP/COST >= 6, COST*1.35, IF(MRP/COST >= 3, COST*1.18, COST*1.10)) * 2, 0) / 2',
};

const EMPTY = { id: null, name: '', expression: '' };

const formatWhen = (value) => new Date(value).toLocaleString('en-IN', { dateStyle: 'medium', timeStyle: 'short', timeZone: 'Asia/Kolkata' });

/** Formulas a shop prices its batches with: write, preview, and pick the one in use. */
function Index({ formulas, changes, variables, functions, isWholesale, gstRegistered }) {
    const sample = isWholesale ? TIERED_EXAMPLE : RETAIL_EXAMPLE;
    const [mode, setMode] = useState(null); // 'edit', 'use' or null (closed)
    const [example, setExample] = useState({ mrp: '105', cost: '70', gst: '5' });
    const [result, setResult] = useState(null); // { expression, ...server answer }
    const [failed, setFailed] = useState(false);
    const [deleting, setDeleting] = useState(null);
    const form = useForm(EMPTY);
    const { id, expression } = form.data;
    const active = formulas.find((f) => f.active);

    // Check the formula on the server shortly after typing stops.
    useEffect(() => {
        if (!mode) return undefined;
        const controller = new AbortController();
        const timer = setTimeout(() => {
            axios.post(route('pricing-formulas.preview'), { expression, ...example }, { signal: controller.signal })
                .then(({ data }) => { setFailed(false); setResult({ ...data, expression }); })
                .catch((e) => { if (!axios.isCancel(e)) setFailed(true); });
        }, 400);
        return () => { clearTimeout(timer); controller.abort(); };
    }, [mode, expression, example]);

    // Only a preview of exactly this text counts.
    const ready = !failed && result?.expression === expression;
    const valid = ready && !result.error;

    const open = (nextMode, formula = EMPTY) => {
        form.clearErrors();
        form.setData({ id: formula.id, name: formula.name, expression: formula.expression });
        setResult(null);
        setFailed(false);
        setMode(nextMode);
    };
    const close = () => setMode(null);

    const submit = (e) => {
        e.preventDefault();
        if (!valid) return;
        const options = { preserveScroll: true, onSuccess: close };
        if (mode === 'use') form.post(route('pricing-formulas.activate', id), options);
        else if (id) form.put(route('pricing-formulas.update', id), options);
        else form.post(route('pricing-formulas.store'), options);
    };

    return (
        <DashboardLayout head="Pricing formulas">
            <ConfirmModal
                open={!!deleting}
                title="Delete formula"
                message={`Delete "${deleting?.name}"? Old bills keep their prices.`}
                confirmText="Delete"
                onConfirm={() => router.delete(route('pricing-formulas.destroy', deleting.id), { preserveScroll: true, onFinish: () => setDeleting(null) })}
                onCancel={() => setDeleting(null)}
            />

            <Modal show={!!mode} onClose={close} maxWidth="4xl">
                <form onSubmit={submit} className="max-h-[90vh] overflow-y-auto px-8 py-5">
                    <h2 className="my-3 text-2xl font-bold text-mainColor">
                        {mode === 'use' ? `Use "${form.data.name}"?` : id ? 'Edit formula' : 'Add formula'}
                    </h2>

                    {mode === 'use' ? (
                        <p className="mb-3 font-mono text-sm text-slate-700 dark:text-slate-200">{expression}</p>
                    ) : (
                        <>
                            {!id && (
                                <button type="button" className="text-sm text-blue-600 dark:text-blue-400 hover:underline" onClick={() => form.setData({ id: null, ...sample })}>
                                    Start from an example: {sample.name}
                                </button>
                            )}
                            <FormInput id="name" label="Name" placeholder={`e.g. ${sample.name}`} value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                            <Label htmlFor="expression">Formula</Label>
                            <Textarea id="expression" rows={3} maxLength={500} spellCheck={false} className="mt-2 font-mono text-sm" placeholder={isWholesale ? 'e.g. COST * 1.10' : 'e.g. MRP * 0.90'} value={expression} onChange={(e) => form.setData('expression', e.target.value)} />
                            <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                                Values: {variables.join(', ')}. GST is the rate, e.g. 5. MRP includes GST. Functions: {functions.join(', ')}.
                                {isWholesale
                                    ? ' The answer is the rate per unit before GST.'
                                    : ` The answer is the price per unit the customer pays${gstRegistered ? ', with GST in it. COST has no GST, so add it: COST * 1.20 * (1 + GST/100).' : '.'}`}
                            </p>
                            {form.errors.expression && <div className="text-red-500">{form.errors.expression}</div>}
                        </>
                    )}

                    <div className="my-2 flex flex-wrap items-end gap-3">
                        {[['mrp', 'Try MRP'], ['cost', 'Cost'], ['gst', 'GST %']].map(([key, label]) => (
                            <FormInput key={key} id={`try_${key}`} label={label} type="number" widht="w-28" value={example[key]} onChange={(e) => setExample({ ...example, [key]: e.target.value })} />
                        ))}
                        <div className="mb-4 text-lg font-bold text-slate-800 dark:text-slate-100">
                            {valid && (result.example === null ? <span className="text-sm text-amber-600 dark:text-amber-400">No usable price for these values</span> : <>= {formatCurrency(result.example)}</>)}
                        </div>
                    </div>

                    {failed && <p className="text-sm text-red-600 dark:text-red-400">Could not check the formula. Check the values and your connection.</p>}
                    {!failed && !ready && <p className="text-sm text-slate-500 dark:text-slate-400">Checking…</p>}
                    {ready && result.error && expression.trim() !== '' && <p className="text-sm text-red-600 dark:text-red-400">{result.error}</p>}
                    {valid && <FormulaPreview preview={result} isWholesale={isWholesale} />}

                    <p className="mt-3 text-xs text-slate-500 dark:text-slate-400">
                        {isWholesale
                            ? 'A rate never goes above MRP without GST. If the formula gives no usable rate, MRP less margin is used. A rate typed on the batch always wins.'
                            : 'A price never goes above MRP. If the formula gives no usable price, MRP is used. A selling price typed on the batch always wins.'}
                    </p>
                    {mode === 'edit' && id !== null && id === active?.id && (
                        <p className="mt-2 text-sm text-amber-600 dark:text-amber-400">This formula is in use: saving changes your {isWholesale ? 'wholesale rates' : 'prices'} at once.</p>
                    )}

                    <div className="mt-4 flex justify-end gap-x-2">
                        <CancelButton type="button" onClick={close}>Cancel</CancelButton>
                        <SaveButton type="submit" disabled={!valid || form.processing}>{mode === 'use' ? 'Use this formula' : 'Save formula'}</SaveButton>
                    </div>
                </form>
            </Modal>

            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex items-center justify-between">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">Pricing formulas</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">
                            {active ? <>Batches without a {isWholesale ? 'wholesale rate' : 'selling price'} are billed with <b>{active.name}</b>.</> : isWholesale ? 'No formula in use. The pricing method in your shop settings applies.' : 'No formula in use. Batches without a selling price are billed at MRP.'}
                        </p>
                    </div>
                    <AddButton onClick={() => open('edit')}>Add formula</AddButton>
                </div>

                {formulas.length === 0 && <div className="py-10 text-center text-slate-400">No formulas yet.</div>}
                <ul className="divide-y divide-slate-200 dark:divide-slate-700">
                    {formulas.map((f) => (
                        <li key={f.id} className="flex items-center justify-between gap-4 py-3">
                            <div className="min-w-0">
                                <div className="font-semibold text-slate-800 dark:text-white">
                                    {f.name}
                                    {f.active && <span className="ml-2 rounded bg-green-100 px-1.5 py-0.5 text-xs text-green-700 dark:bg-green-900/40 dark:text-green-300">In use</span>}
                                </div>
                                <div className="break-words font-mono text-xs text-slate-500 dark:text-slate-400">{f.expression}</div>
                            </div>
                            <div className="flex shrink-0 items-center gap-x-3">
                                {f.active
                                    ? <Button size="xs" color="alternative" onClick={() => router.post(route('pricing-formulas.deactivate'), {}, { preserveScroll: true })}>Stop using</Button>
                                    : <Button size="xs" color="blue" onClick={() => open('use', f)}>Use</Button>}
                                <button type="button" onClick={() => open('edit', f)} title="Edit formula"><Icons name="edit" className="cursor-pointer text-blue-500 hover:text-blue-700" /></button>
                                {!f.active && <button type="button" onClick={() => setDeleting(f)} title="Delete formula"><Icons name="delete" /></button>}
                            </div>
                        </li>
                    ))}
                </ul>

                {changes.length > 0 && (
                    <>
                        <h2 className="mb-2 mt-8 text-lg font-bold text-slate-800 dark:text-white">Recent changes</h2>
                        <ul className="space-y-1 text-xs text-slate-600 dark:text-slate-300">
                            {changes.map((c) => (
                                <li key={c.id}>{formatWhen(c.at)} · {c.user ?? 'Deleted user'} {c.action === 'started' ? 'started using' : c.action === 'stopped' ? 'stopped using' : c.action} <b>{c.name}</b>: <span className="font-mono">{c.expression}</span></li>
                            ))}
                        </ul>
                    </>
                )}
            </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
