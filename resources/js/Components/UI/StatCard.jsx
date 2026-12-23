import React from 'react';

/** One headline figure with an optional line of detail under it. */
const StatCard = ({ label, value, tone = 'text-slate-800 dark:text-white', sub }) => (
    <div className="rounded-lg border border-slate-200 dark:border-slate-700 p-4 bg-white dark:bg-slate-800">
        <div className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</div>
        <div className={`mt-1 text-2xl font-bold font-mono ${tone}`}>{value}</div>
        {sub && <div className="mt-1 text-xs text-slate-500 dark:text-slate-400">{sub}</div>}
    </div>
);

export default StatCard;
