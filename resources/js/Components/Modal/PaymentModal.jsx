import React from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import { PAYMENT_MODES } from '@/utils/paymentModes';

/**
 * Record money received from a customer or paid to a supplier.
 * `fullAmount` fills the amount in one click; pass `today` to also ask for the date.
 */
const PaymentModal = ({ show, onClose, url, title, children, fullAmount = 0, modes = PAYMENT_MODES, today = null, note = null }) => {
    const form = useForm({ amount: '', mode: 'cash', reference_no: '', ...(today && { paid_on: today }) });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: close });
    };

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="mx-8 my-5 space-y-2">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white mt-4">{title}</h2>
                <p className="text-sm text-slate-500 dark:text-slate-400">{children}</p>

                <FormInput
                    id="amount"
                    label="Amount (₹)"
                    type="number"
                    placeholder="0.00"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                    error={form.errors.amount}
                />
                {fullAmount > 0 && (
                    <button
                        type="button"
                        className="text-xs text-blue-600 dark:text-blue-400 hover:underline"
                        onClick={() => form.setData('amount', Number(fullAmount).toFixed(2))}
                    >
                        Pay full outstanding
                    </button>
                )}
                {note?.(Number(form.data.amount) || 0)}
                {today && (
                    <FormInput
                        id="paid_on"
                        label="Paid on"
                        type="date"
                        value={form.data.paid_on}
                        onChange={(e) => form.setData('paid_on', e.target.value)}
                        error={form.errors.paid_on}
                    />
                )}
                <FormSelect
                    id="mode"
                    label="Mode"
                    options={modes}
                    value={form.data.mode}
                    onChange={(e) => form.setData('mode', e.target.value)}
                    error={form.errors.mode}
                />
                <FormInput
                    id="reference_no"
                    label="Reference No. (optional)"
                    placeholder="UPI / transaction ID"
                    value={form.data.reference_no}
                    onChange={(e) => form.setData('reference_no', e.target.value)}
                    error={form.errors.reference_no}
                />

                <div className="flex justify-end items-center gap-x-2 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <CancelButton type="button" onClick={close}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={form.processing}>Record Payment</SaveButton>
                </div>
            </form>
        </Modal>
    );
};

export default PaymentModal;
