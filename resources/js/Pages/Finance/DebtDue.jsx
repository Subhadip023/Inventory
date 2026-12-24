import React from 'react';
import { formatDate } from '@/utils/formatCurrency';

/** When the next payment of a card or loan is due. */
const DebtDue = ({ debt }) => {
    if (debt.owed <= 0) return <span className="text-green-600 dark:text-green-400">Nothing owed</span>;
    if (!debt.next_due_on) return <span className="text-slate-500 dark:text-slate-400">No payment date set</span>;
    const { days_left: days } = debt;

    return (
        <span className={days < 0 ? 'font-semibold text-red-600 dark:text-red-400' : days <= 7 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-600 dark:text-slate-300'}>
            {days < 0 ? `Late by ${-days} day(s): was due ${formatDate(debt.next_due_on)}` : `Next payment ${formatDate(debt.next_due_on)}${days === 0 ? ', today' : ''}`}
        </span>
    );
};

export default DebtDue;
