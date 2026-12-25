import React from 'react';
import { useForm } from '@inertiajs/react';
import FormInput from '@/Components/Form/FormInput';
import { round2 } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';
import FormModal from '@/Components/Modal/FormModal';

/** Count the drawer at the end of the day and compare it with the book. */
const CountModal = ({ expected, onClose }) => {
    const form = useForm({ counted: '', note: '' });
    const typed = form.data.counted !== '';
    const difference = round2(Number(form.data.counted) - expected);

    return (
        <FormModal title="Count cash" form={form} url={route('finance.count')} onClose={onClose} saveText="Save count">
            <p className="text-sm text-slate-500 dark:text-slate-400">
                Count the cash you really have. The book says <b>{formatCurrency(expected)}</b>.
            </p>
            <FormInput id="counted" label="Cash counted (₹)" type="number" placeholder="0.00" value={form.data.counted} onChange={(e) => form.setData('counted', e.target.value)} error={form.errors.counted} />
            {typed && difference === 0 && <p className="text-sm font-semibold text-green-600 dark:text-green-400">It matches.</p>}
            {typed && difference !== 0 && (
                <p className="text-sm text-red-600 dark:text-red-400">
                    <b>{formatCurrency(Math.abs(difference))} {difference < 0 ? 'short' : 'extra'}.</b> Look for a missed entry before you save. Saving sets the book to what you counted.
                </p>
            )}
            <FormInput id="note" label={typed && difference !== 0 ? 'Why it differs *' : 'Note (optional)'} value={form.data.note} onChange={(e) => form.setData('note', e.target.value)} error={form.errors.note} />
        </FormModal>
    );
};

export default CountModal;
