import React from 'react';
import { useForm } from '@inertiajs/react';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import FormModal from '@/Components/Modal/FormModal';

export const ACCOUNTS = [{ id: 'cash', name: 'Cash' }, { id: 'bank', name: 'Bank / UPI' }];

const OWNER_KINDS = [{ id: 'owner_in', name: 'I put my own money in' }, { id: 'owner_out', name: 'I took money out for myself' }];

/** Same names as in the book, see CashBookService::title(). */
const TRANSFERS = [{ id: 'cash', name: 'Cash put in the bank' }, { id: 'bank', name: 'Cash taken from the bank' }];

const TEXT = {
    expense: { title: 'Add expense', help: 'Medicine you buy is not an expense. Enter supplier bills and payments under Purchases and Suppliers.' },
    owner: { title: 'Owner money', help: 'Your own money going into the shop, or money you take home. It is not a sale or an expense.' },
    transfer: { title: 'Move money', help: 'Between your cash and your bank. The total stays the same.' },
};

/** Enter money no bill records. `type` is 'expense', 'owner' or 'transfer'; pass a saved expense as `entry` to edit it.
 *  `debts` are the cards and loans an expense can be put on. */
const EntryModal = ({ type, categories, today, entry = null, debts = [], onClose }) => {
    const form = useForm({
        kind: type === 'owner' ? 'owner_in' : type,
        category: entry?.category ?? '',
        account: entry?.account ?? 'cash',
        debt_id: entry?.debt_id ?? null,
        amount: entry?.amount ?? '',
        entry_on: entry?.day ?? today,
        paid_to: entry?.paid_to ?? '',
        note: entry?.note ?? '',
    });
    const field = (id, label, props = {}) => (
        <FormInput id={id} label={label} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} {...props} />
    );
    const select = (id, label, options) => (
        <FormSelect id={id} label={label} options={options} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} />
    );

    return (
        <FormModal
            title={entry ? 'Edit expense' : TEXT[type].title}
            form={form}
            url={entry ? route('finance.entries.update', entry.id) : route('finance.entries.store')}
            method={entry ? 'put' : 'post'}
            onClose={onClose}
        >
            <p className="text-sm text-slate-500 dark:text-slate-400">{TEXT[type].help}</p>
            {type === 'expense' && select('category', 'What for *', [{ id: '', name: 'Choose…' }, ...categories.map((c) => ({ id: c, name: c }))])}
            {type === 'owner' && select('kind', 'What happened', OWNER_KINDS)}
            {type === 'transfer' && select('account', 'What happened', TRANSFERS)}
            <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                {field('amount', 'Amount (₹) *', { type: 'number', placeholder: '0.00' })}
                {field('entry_on', 'Date *', { type: 'date' })}
            </div>
            {type === 'owner' && select('account', 'Cash or bank', ACCOUNTS)}
            {type === 'expense' && (
                <>
                    <FormSelect
                        id="account"
                        label="Paid from"
                        options={[...ACCOUNTS, ...debts.map((d) => ({ id: `debt-${d.id}`, name: `On credit: ${d.name}` }))]}
                        value={form.data.account === 'debt' ? `debt-${form.data.debt_id}` : form.data.account}
                        onChange={(e) => {
                            const onCredit = e.target.value.startsWith('debt-');
                            form.setData({ ...form.data, account: onCredit ? 'debt' : e.target.value, debt_id: onCredit ? Number(e.target.value.slice(5)) : null });
                        }}
                        error={form.errors.account ?? form.errors.debt_id}
                    />
                    {form.data.account === 'debt' && <p className="text-xs text-slate-500 dark:text-slate-400">Your cash and bank do not change now. They change when you pay it back under Loans and cards.</p>}
                </>
            )}
            {type === 'expense' && field('paid_to', 'Paid to (optional)', { placeholder: 'e.g. landlord, courier' })}
            {field('note', form.data.category === 'Other' ? 'Note *' : 'Note (optional)')}
        </FormModal>
    );
};

export default EntryModal;
