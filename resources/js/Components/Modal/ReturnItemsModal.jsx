import React, { useState } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import PrimaryButton from '@/Components/Buttons/PrimaryButton';
import { formatCurrency } from '@/utils/formatCurrency';

const round2 = (v) => Math.round((v + Number.EPSILON) * 100) / 100;

/** Take back items of a bill (OrderReturnService, which has the final say on the amounts). */
const ReturnItemsModal = ({ show, onClose, order, lines }) => {
    const hasAccount = Boolean(order.customer);
    const form = useForm({ reason: '', paid_action: hasAccount ? '' : 'refund', refund_mode: 'cash' });
    // Per order item: { quantity, restock }. restock stays null until chosen.
    const [picked, setPicked] = useState({});

    const close = () => {
        form.reset();
        form.clearErrors();
        setPicked({});
        onClose();
    };

    const items = order.order_items.map((item) => ({ ...item, line: lines[item.id], left: lines[item.id].sold - lines[item.id].returned }));
    const pick = (id, patch) => setPicked((p) => ({ ...p, [id]: { quantity: '', restock: null, ...p[id], ...patch } }));
    const rows = items
        .map((item) => ({ item, quantity: Number(picked[item.id]?.quantity) || 0, restock: picked[item.id]?.restock ?? null }))
        .filter((r) => r.quantity > 0);

    const valid = rows.length > 0 && rows.every((r) => Number.isInteger(r.quantity) && r.quantity <= r.item.left && r.restock !== null);
    const everything = items.every((i) => (Number(picked[i.id]?.quantity) || 0) === i.left);
    const left = round2(Number(order.net_amount) - Number(order.returned_amount));
    const exact = rows.reduce((sum, { item: { line }, quantity }) =>
        sum + round2((line.total * (line.returned + quantity)) / line.sold) - round2((line.total * line.returned) / line.sold), 0);
    const value = everything ? left : Math.min(Math.round(round2(exact)), left);
    // What is still due on the bill goes first; the customer gets the rest back.
    const extra = Math.max(0, round2(Number(order.paid_amount) - (left - value)));
    const offDue = round2(value - extra);

    const submit = (e) => {
        e.preventDefault();
        form.transform((data) => ({
            ...data,
            items: rows.map((r) => ({ order_item_id: r.item.id, quantity: r.quantity, restock: r.restock })),
        }));
        form.post(route('orders.returns.store', order.id), { preserveScroll: true, onSuccess: close });
    };

    const radio = (name, checked, onChange, label) => (
        <label className="flex items-center gap-2 text-sm text-slate-800 dark:text-slate-200">
            <input type="radio" name={name} checked={checked} onChange={onChange} />
            {label}
        </label>
    );

    return (
        <Modal show={show} onClose={close} maxWidth="2xl">
            <form onSubmit={submit} className="m-5 space-y-4 sm:mx-8">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white">Return items of Bill {order.bill_no}</h2>

                <ul className="max-h-[45vh] divide-y divide-slate-200 overflow-y-auto rounded-lg border border-slate-200 dark:divide-slate-700 dark:border-slate-700">
                    {items.map((item) => {
                        const name = item.product?.universal_product?.name ?? `Product #${item.product_id}`;
                        const p = picked[item.id];
                        const expired = item.batch?.expiry_date && new Date(item.batch.expiry_date) < new Date();
                        return (
                            <li key={item.id} className="space-y-2 p-3">
                                <div className="flex items-center justify-between gap-3">
                                    <div className="min-w-0 text-sm">
                                        <div className="font-semibold text-slate-800 dark:text-white">{name}</div>
                                        <div className="text-xs text-slate-500 dark:text-slate-400">
                                            {item.batch && <>Batch {item.batch.batch_no} · </>}
                                            {item.line.sold} sold{item.line.returned > 0 && `, ${item.line.returned} already returned`}
                                            {expired && <span className="font-semibold text-red-600 dark:text-red-400"> · Expired</span>}
                                        </div>
                                    </div>
                                    {item.left > 0 ? (
                                        <input
                                            type="number" min="0" max={item.left} step="1" inputMode="numeric" placeholder="0"
                                            aria-label={`Quantity of ${name} returned`}
                                            value={p?.quantity ?? ''}
                                            onChange={(e) => pick(item.id, { quantity: e.target.value })}
                                            className="w-20 rounded-lg border-gray-300 text-right dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                                        />
                                    ) : (
                                        <span className="text-sm text-slate-400">All returned</span>
                                    )}
                                </div>
                                {Number(p?.quantity) > item.left && <div className="text-sm text-red-500">Only {item.left} left on this bill.</div>}
                                {Number(p?.quantity) > 0 && (
                                    <div className="flex flex-wrap gap-x-5 gap-y-1">
                                        {radio(`restock_${item.id}`, p.restock === true, () => pick(item.id, { restock: true }), 'Good: back to stock')}
                                        {radio(`restock_${item.id}`, p.restock === false, () => pick(item.id, { restock: false }), "Damaged: can't be sold")}
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>

                <FormInput
                    id="return_reason"
                    label="Reason"
                    placeholder="e.g. Doctor changed the medicine"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    error={form.errors.reason}
                />

                {rows.length > 0 && valid && (
                    <div className="space-y-2 rounded-lg bg-slate-100 p-3 text-sm text-slate-800 dark:bg-slate-700 dark:text-slate-100">
                        <div className="flex justify-between text-base font-bold"><span>Value returned</span><span className="font-mono">{formatCurrency(value)}</span></div>
                        {offDue > 0 && <div className="flex justify-between"><span>Taken off what is due on this bill</span><span className="font-mono">{formatCurrency(offDue)}</span></div>}
                        {extra > 0 && (
                            <>
                                <div className="flex justify-between"><span>Customer gets back</span><span className="font-mono">{formatCurrency(extra)}</span></div>
                                {hasAccount && radio('return_paid_action', form.data.paid_action === 'refund', () => form.setData('paid_action', 'refund'), 'Give the money back now')}
                                {hasAccount && radio('return_paid_action', form.data.paid_action === 'advance', () => form.setData('paid_action', 'advance'), "Keep it on the customer's account for other bills")}
                                {form.data.paid_action === 'refund' && (
                                    <FormSelect
                                        id="return_refund_mode"
                                        label="Refund by"
                                        options={[{ id: 'cash', name: 'Cash' }, { id: 'online', name: 'Online / UPI' }]}
                                        value={form.data.refund_mode}
                                        onChange={(e) => form.setData('refund_mode', e.target.value)}
                                    />
                                )}
                            </>
                        )}
                    </div>
                )}
                {Object.entries(form.errors).filter(([key]) => key !== 'reason').slice(0, 1).map(([key, message]) => <div key={key} className="text-sm text-red-500">{message}</div>)}

                <p className="text-xs text-slate-500 dark:text-slate-400">The bill itself stays as it is. A return can't be undone.</p>

                <div className="flex items-center justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <SecondaryButton type="button" onClick={close}>Close</SecondaryButton>
                    <PrimaryButton type="submit" disabled={form.processing || !valid || !form.data.reason.trim() || (extra > 0 && !form.data.paid_action)}>Save return</PrimaryButton>
                </div>
            </form>
        </Modal>
    );
};

export default ReturnItemsModal;
