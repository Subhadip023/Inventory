import React from 'react';
import { useForm } from '@inertiajs/react';
import FormInput from '@/Components/Form/FormInput';
import FormModal from '@/Components/Modal/FormModal';

/** Where the cash book starts. `book` is null the first time. */
const BookModal = ({ book, today, onClose }) => {
    const form = useForm({ starts_on: book?.starts_on ?? today, opening_cash: book?.opening_cash ?? '', opening_bank: book?.opening_bank ?? '' });
    const field = (id, label, props) => (
        <FormInput id={id} label={label} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} {...props} />
    );

    return (
        <FormModal title="Opening balance" form={form} url={route('finance.book')} onClose={onClose}>
            <p className="text-sm text-slate-500 dark:text-slate-400">
                What the shop had at the start of this day, before its first sale. Earlier bills and payments are not counted.
            </p>
            {field('starts_on', 'Start from', { type: 'date' })}
            {field('opening_cash', 'Cash in hand (₹)', { type: 'number', placeholder: '0.00' })}
            {field('opening_bank', 'In the bank (₹)', { type: 'number', placeholder: '0.00' })}
            {book && <p className="text-sm text-amber-700 dark:text-amber-400">Changing this changes every balance after it.</p>}
        </FormModal>
    );
};

export default BookModal;
