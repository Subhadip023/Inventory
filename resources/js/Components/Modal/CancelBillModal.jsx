import React from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import DangerButton from '@/Components/Buttons/DangerButton';
import { formatCurrency } from '@/utils/formatCurrency';

/** Cancel a wrong bill (OrderCancellationService). Asks what happened to money already paid. */
const CancelBillModal = ({ show, onClose, order }) => {
    const paid = Number(order.paid_amount);
    // A guest has no account to keep an advance on.
    const canKeepAdvance = Boolean(order.customer);
    const form = useForm({ reason: '', paid_action: paid > 0 && !canKeepAdvance ? 'refund' : '', refund_mode: 'cash' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(route('orders.cancel', order.id), { preserveScroll: true, onSuccess: close });
    };

    const choice = (value, label) => (
        <label className="flex items-start gap-2 text-sm text-slate-800 dark:text-slate-200">
            <input
                type="radio"
                name="paid_action"
                className="mt-0.5"
                value={value}
                checked={form.data.paid_action === value}
                onChange={() => form.setData('paid_action', value)}
            />
            {label}
        </label>
    );

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="m-5 space-y-3 sm:mx-8">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white">Cancel Bill {order.bill_no}</h2>
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    The stock goes back to its batches and {formatCurrency(order.net_amount)} comes out of your sales. The bill stays on record, marked CANCELLED. This can't be undone.
                </p>

                <FormInput
                    id="reason"
                    label="Reason"
                    placeholder="e.g. Wrong quantity billed"
                    value={form.data.reason}
                    onChange={(e) => form.setData('reason', e.target.value)}
                    error={form.errors.reason}
                />

                {paid > 0 && (
                    <fieldset className="space-y-2 rounded-lg border border-slate-200 p-3 dark:border-slate-700">
                        <legend className="px-1 text-sm font-medium text-slate-900 dark:text-white">{formatCurrency(paid)} is already paid</legend>
                        {choice('refund', 'I have given this money back to the customer')}
                        {canKeepAdvance && choice('advance', "Keep it on the customer's account, for the corrected bill or other unpaid bills")}
                        {form.data.paid_action === 'refund' && (
                            <FormSelect
                                id="refund_mode"
                                label="Refunded by"
                                options={[{ id: 'cash', name: 'Cash' }, { id: 'online', name: 'Online / UPI' }]}
                                value={form.data.refund_mode}
                                onChange={(e) => form.setData('refund_mode', e.target.value)}
                            />
                        )}
                        {form.errors.paid_action && <div className="text-sm text-red-500">{form.errors.paid_action}</div>}
                    </fieldset>
                )}

                {Number(order.tax_amount) > 0 && (
                    <p className="text-xs text-amber-700 dark:text-amber-400">
                        Already reported this bill in a GST return? Ask your accountant whether a credit note is needed.
                    </p>
                )}

                <div className="flex items-center justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <SecondaryButton type="button" onClick={close}>Keep bill</SecondaryButton>
                    <DangerButton type="submit" disabled={form.processing || !form.data.reason.trim() || (paid > 0 && !form.data.paid_action)}>Cancel bill</DangerButton>
                </div>
            </form>
        </Modal>
    );
};

export default CancelBillModal;
