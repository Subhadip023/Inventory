import React, { useEffect, useRef, useState } from 'react';
import { Label, Select, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';

const STATUS = [['', 'All bills'], ['paid', 'Paid'], ['due', 'Unpaid or part paid'], ['returned', 'With returns'], ['cancelled', 'Cancelled']];

const Field = ({ id, label, children }) => (
    <div className="min-w-0">
        <Label htmlFor={id} className="mb-1 block text-xs">{label}</Label>
        {children}
    </div>
);

/** Keeps what is being typed, and reports it only once it is a whole date. */
const DateInput = ({ value = '', onChange, ...props }) => {
    const [typed, setTyped] = useState(value);
    useEffect(() => setTyped(value), [value]);
    const change = (next) => {
        setTyped(next);
        // While the year is typed the browser gives years like 0002.
        if (next === '' || next >= '2000') onChange(next);
    };
    return <TextInput type="date" value={typed} onChange={(e) => change(e.target.value)} {...props} />;
};

/**
 * Filters of the Orders list (App\Support\OrderFilters). The page address holds
 * them, so a filtered list can be bookmarked and survives the back button.
 */
const OrderFilterBar = ({ filters, presets, staff, isDefaultView = false, onChange, onReset }) => {
    const [search, setSearch] = useState(filters.search ?? '');
    // What was asked for last, so quick changes add up while a page still loads.
    const latest = useRef(filters);
    // Today's dates that nobody chose: a search should not be limited to them.
    const datesByDefault = useRef(isDefaultView);
    useEffect(() => { latest.current = filters; datesByDefault.current = isDefaultView; }, [filters]);

    const apply = (patch) => {
        const next = { ...latest.current, search: search.trim(), ...patch };
        if (datesByDefault.current && next.search && !('from' in patch) && !('to' in patch)) {
            next.from = next.to = '';
        }
        datesByDefault.current = false;
        latest.current = Object.fromEntries(Object.entries(next).filter(([, v]) => v !== '' && v != null));
        onChange(latest.current);
    };

    // Wait until typing stops before searching.
    useEffect(() => {
        if (search.trim() === (latest.current.search ?? '')) return undefined;
        const t = setTimeout(() => search.trim() !== (latest.current.search ?? '') && apply({}), 350);
        return () => clearTimeout(t);
    }, [search]);

    const chip = (on) =>
        `rounded-full border px-3 py-1 text-sm ${on
            ? 'border-blue-600 bg-blue-600 text-white'
            : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:bg-gray-800 dark:text-slate-200 dark:hover:bg-slate-700'}`;

    return (
        <section aria-label="Filters" className="space-y-3 rounded-lg bg-white p-4 shadow dark:bg-gray-800">
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-6">
                <div className="col-span-2">
                    <Field id="order_search" label="Search">
                        <TextInput id="order_search" icon={FaSearch} placeholder="Bill no., customer or phone" value={search} onChange={(e) => setSearch(e.target.value)} />
                    </Field>
                </div>
                <Field id="order_from" label="From">
                    <DateInput id="order_from" max={filters.to} value={filters.from} onChange={(from) => apply({ from })} />
                </Field>
                <Field id="order_to" label="To">
                    <DateInput id="order_to" min={filters.from} value={filters.to} onChange={(to) => apply({ to })} />
                </Field>
                <Field id="order_status" label="Payment">
                    <Select id="order_status" value={filters.status ?? ''} onChange={(e) => apply({ status: e.target.value })}>
                        {STATUS.map(([value, label]) => <option key={value} value={value}>{label}</option>)}
                    </Select>
                </Field>
                <Field id="order_staff" label="Billed by">
                    <Select id="order_staff" value={filters.staff ?? ''} onChange={(e) => apply({ staff: e.target.value })}>
                        <option value="">Everyone</option>
                        {staff.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                    </Select>
                </Field>
            </div>
            <div className="flex flex-wrap items-center gap-2">
                <button type="button" aria-pressed={!filters.from && !filters.to} className={chip(!filters.from && !filters.to)} onClick={() => apply({ from: '', to: '' })}>
                    All dates
                </button>
                {Object.entries(presets).map(([label, [from, to]]) => {
                    const on = filters.from === from && filters.to === to;
                    return (
                        <button key={label} type="button" aria-pressed={on} className={chip(on)} onClick={() => apply({ from, to })}>
                            {label}
                        </button>
                    );
                })}
                {!isDefaultView && (
                    <button type="button" className="ml-auto text-sm text-blue-600 dark:text-blue-400 hover:underline" onClick={() => { setSearch(''); latest.current = {}; onReset(); }}>
                        Reset to today
                    </button>
                )}
            </div>
        </section>
    );
};

export default OrderFilterBar;
