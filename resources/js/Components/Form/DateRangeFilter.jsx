import React from 'react';
import { TextInput } from 'flowbite-react';

const chip = (on) => `rounded-full border px-3 py-1 text-sm ${on ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700'}`;

/** Two dates and ready-made ranges. `onChange({ from, to })`; pass `onAll` to also offer all dates. */
const DateRangeFilter = ({ from = '', to = '', presets = {}, onChange, onAll = null }) => (
    <div className="mb-6 flex flex-wrap items-center gap-2">
        <TextInput type="date" aria-label="From" value={from} onChange={(e) => onChange({ from: e.target.value, to })} />
        <TextInput type="date" aria-label="To" value={to} onChange={(e) => onChange({ from, to: e.target.value })} />
        {onAll && <button type="button" aria-pressed={!from && !to} className={chip(!from && !to)} onClick={onAll}>All dates</button>}
        {Object.entries(presets).map(([name, [start, end]]) => {
            const on = from === start && to === end;
            return <button key={name} type="button" aria-pressed={on} className={chip(on)} onClick={() => onChange({ from: start, to: end })}>{name}</button>;
        })}
    </div>
);

export default DateRangeFilter;
