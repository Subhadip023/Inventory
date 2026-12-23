import React from 'react';
import { Badge } from 'flowbite-react';
import { formatDate } from '@/utils/formatCurrency';

const STATUS = { waiting: ['warning', 'Waiting'], partial: ['info', 'Partly supplied'], supplied: ['success', 'Supplied'], cancelled: ['gray', 'Cancelled'] };

export const RequestStatus = ({ status }) => <Badge color={STATUS[status][0]} className="w-fit whitespace-nowrap">{STATUS[status][1]}</Badge>;

/** The date something is needed, in red once it has come. */
export const NeededBy = ({ date, today, open = true }) => {
    if (!date) return <span className="text-slate-400">No date</span>;
    const late = open && date <= today;
    return (
        <span className={late ? 'font-semibold text-red-600 dark:text-red-400' : ''}>
            {formatDate(date)}{late && (date < today ? ' · late' : ' · today')}
        </span>
    );
};
