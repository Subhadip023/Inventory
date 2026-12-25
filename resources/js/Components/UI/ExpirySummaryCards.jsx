import React from 'react';
import { Link } from '@inertiajs/react';
import { EXPIRY_BUCKETS } from '@/utils/expiry';
import { formatCurrency } from '@/utils/formatCurrency';

const BORDER = {
    red: 'border-l-red-500',
    orange: 'border-l-orange-500',
    amber: 'border-l-amber-500',
    yellow: 'border-l-yellow-400',
};
const TEXT = {
    red: 'text-red-600 dark:text-red-400',
    orange: 'text-orange-600 dark:text-orange-400',
    amber: 'text-amber-600 dark:text-amber-400',
    yellow: 'text-yellow-600 dark:text-yellow-400',
};

/**
 * One card per expiry bucket; each links to the expiry report filtered to it.
 * `active` highlights the selected bucket on the report page.
 */
const ExpirySummaryCards = ({ summary, active = null }) => (
    <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {EXPIRY_BUCKETS.map(({ key, label, tone }) => {
            const s = summary[key] || { batches: 0, units: 0 };
            const isActive = active === key;
            return (
                <Link
                    key={key}
                    href={route('expiry.index', { bucket: key })}
                    preserveScroll
                    className={`block rounded-lg border border-l-4 ${BORDER[tone]} p-4 transition hover:shadow-md bg-white dark:bg-slate-800 ${
                        isActive ? 'ring-2 ring-blue-500 border-slate-300 dark:border-slate-600' : 'border-slate-200 dark:border-slate-700'
                    }`}
                >
                    <div className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</div>
                    <div className={`mt-1 text-3xl font-bold font-mono ${s.batches > 0 ? TEXT[tone] : 'text-slate-400'}`}>{s.batches}</div>
                    <div className="text-xs text-slate-500 dark:text-slate-400">
                        batch{s.batches === 1 ? '' : 'es'} · {s.units} unit{s.units === 1 ? '' : 's'}
                    </div>
                    {s.cost_value !== undefined && (
                        <div className="mt-1 text-xs text-slate-600 dark:text-slate-300">
                            Stock value {formatCurrency(s.cost_value)}
                        </div>
                    )}
                </Link>
            );
        })}
    </div>
);

export default ExpirySummaryCards;
