import React from 'react';
import { useForm } from '@inertiajs/react';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import { round2 } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';
import { ACCOUNTS } from './EntryModal';
import FinanceModal from './FinanceModal';

const KINDS = [{ id: 'card', name: 'Credit card' }, { id: 'loan', name: 'Loan or EMI' }];

/** Input bound to one field of an Inertia form. */
const Field = ({ form, id, ...props }) => (
    <FormInput id={id} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} {...props} />
);
const Money = (props) => <Field type="number" placeholder="0.00" {...props} />;
const Help = ({ children }) => <p className="text-sm text-slate-500 dark:text-slate-400">{children}</p>;

/** Add a card or loan, or change `debt`. */
export const DebtModal = ({ debt = null, onClose }) => {
    const form = useForm({
        kind: debt?.kind ?? 'card', name: debt?.name ?? '', opening_owed: debt?.opening_owed ?? '', instalment: debt?.instalment ?? '',
        next_due_on: debt?.next_due_on ?? '', note: debt?.note ?? '',
    });

    return (
        <FinanceModal title={debt ? 'Edit' : 'Add card or loan'} form={form} url={debt ? route('finance.loans.update', debt.id) : route('finance.loans.store')} method={debt ? 'put' : 'post'} onClose={onClose}>
            <FormSelect id="kind" label="What is it" options={KINDS} value={form.data.kind} onChange={(e) => form.setData('kind', e.target.value)} error={form.errors.kind} />
            <Field form={form} id="name" label="Name *" placeholder="e.g. HDFC credit card, SBI business loan" />
            <Money form={form} id="opening_owed" label="Already owed (₹)" />
            <Help>Only what you owed before adding it here. Leave it blank for a new loan, or for things you will enter as expenses on this card.</Help>
            <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                <Money form={form} id="instalment" label="Usual payment (₹, optional)" />
                <Field form={form} id="next_due_on" type="date" label="Next payment due (optional)" />
            </div>
            <Field form={form} id="note" label="Note (optional)" placeholder="e.g. interest rate, number of EMIs" />
        </FinanceModal>
    );
};

const AccountAndDate = ({ form, label }) => (
    <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
        <FormSelect id="account" label={label} options={ACCOUNTS} value={form.data.account} onChange={(e) => form.setData('account', e.target.value)} error={form.errors.account} />
        <Field form={form} id="entry_on" type="date" label="Date *" />
    </div>
);

/** Money from the lender reached the shop. */
export const BorrowModal = ({ debt, today, onClose }) => {
    const form = useForm({ amount: '', account: 'bank', entry_on: today, note: '' });

    return (
        <FinanceModal title="Money borrowed" form={form} url={route('finance.loans.borrow', debt.id)} onClose={onClose}>
            <Help>
                {debt.kind === 'card'
                    ? <>Money from <b>{debt.name}</b> that reached your bank, or a supplier you paid with it. For a supplier, also enter that payment as Online on the supplier&apos;s page. For rent or a machine, add an expense and choose this card instead.</>
                    : <>Money from <b>{debt.name}</b> that reached you. Enter the full loan amount. If the bank kept a fee, add the fee as an expense under Bank charges.</>}
            </Help>
            <Money form={form} id="amount" label="Amount (₹) *" />
            <AccountAndDate form={form} label="Came into" />
            <Field form={form} id="note" label="Note (optional)" />
        </FinanceModal>
    );
};

/** Pay an instalment or a card bill. */
export const RepayModal = ({ debt, today, onClose }) => {
    const form = useForm({ amount: debt.instalment ?? '', interest: '', account: 'bank', entry_on: today, next_due_on: debt.due_after ?? '', note: '' });
    const back = round2((Number(form.data.amount) || 0) - (Number(form.data.interest) || 0));
    const left = round2(debt.owed - back);

    return (
        <FinanceModal title={`Pay ${debt.name}`} form={form} url={route('finance.loans.repay', debt.id)} onClose={onClose} saveText="Save payment">
            <Help>You owe <b>{formatCurrency(debt.owed)}</b>. The bank&apos;s statement shows how much of your payment is interest. Do not add this payment as an expense too.</Help>
            <Money form={form} id="amount" label="Total you paid (₹) *" />
            <Money form={form} id="interest" label="Of that, interest and fees (₹)" />
            {back > 0 && left >= 0 && <p className="text-sm text-slate-600 dark:text-slate-300">{formatCurrency(back)} comes off what you owe. {left > 0 ? `${formatCurrency(left)} is left.` : 'It is fully paid.'}</p>}
            <AccountAndDate form={form} label="Paid from" />
            {left > 0 && <Field form={form} id="next_due_on" type="date" label="Next payment due (optional)" />}
            <Field form={form} id="note" label="Note (optional)" />
        </FinanceModal>
    );
};
