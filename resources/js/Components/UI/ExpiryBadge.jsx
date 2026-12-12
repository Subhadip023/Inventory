import React from 'react';
import { expiryStatus } from '@/utils/expiry';

// Full class names so Tailwind keeps them in the build.
const TONES = {
    red: 'bg-red-100 text-red-800 dark:bg-red-900/40 dark:text-red-300',
    orange: 'bg-orange-100 text-orange-800 dark:bg-orange-900/40 dark:text-orange-300',
    amber: 'bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300',
    yellow: 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900/40 dark:text-yellow-300',
    green: 'bg-green-100 text-green-800 dark:bg-green-900/40 dark:text-green-300',
    gray: 'bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300',
};

/** Pill showing how long until a batch expires. */
const ExpiryBadge = ({ daysLeft }) => {
    const { text, tone } = expiryStatus(daysLeft);
    return (
        <span className={`inline-block whitespace-nowrap rounded px-2 py-0.5 text-xs font-semibold ${TONES[tone]}`}>
            {text}
        </span>
    );
};

export { TONES as EXPIRY_TONES };
export default ExpiryBadge;
