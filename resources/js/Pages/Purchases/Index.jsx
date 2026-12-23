import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Pagination, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import { HiOfficeBuilding, HiPlus } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import PurchaseTable from './PurchaseTable';
import { formatCurrency } from '@/utils/formatCurrency';

const chip = (on) => `rounded-full border px-3 py-1 text-sm ${on ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700'}`;

const Index = ({ purchases, filters = {}, presets = {}, summary }) => {
    const [search, setSearch] = useState(filters.search ?? '');
    const latest = useRef(filters);
    useEffect(() => { latest.current = filters; }, [filters]);

    const load = (patch) => {
        const next = Object.fromEntries(Object.entries({ ...latest.current, ...patch }).filter(([, v]) => v));
        latest.current = next;
        router.get(route('purchases.index'), next, { preserveState: true, preserveScroll: true, replace: true });
    };

    useEffect(() => {
        if (search.trim() === (latest.current.search ?? '')) return undefined;
        const t = setTimeout(() => load({ search: search.trim() }), 300);
        return () => clearTimeout(t);
    }, [search]);

    const filtering = Object.keys(filters).length > 0;

    return (
        <DashboardLayout head="Purchases">
            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Purchases</h1>
                    <div className="flex flex-wrap gap-2">
                        <Button as={Link} color="light" href={route('suppliers.index')}><HiOfficeBuilding className="mr-2 h-5 w-5" /> Suppliers</Button>
                        <Button as={Link} color="blue" href={route('purchases.create')}><HiPlus className="mr-2 h-5 w-5" /> Enter bill</Button>
                    </div>
                </div>

                <div className="mb-3 grid grid-cols-2 gap-3 md:grid-cols-4">
                    <div className="col-span-2">
                        <TextInput id="purchase_search" aria-label="Search" icon={FaSearch} placeholder="Bill no. or supplier" value={search} onChange={(e) => setSearch(e.target.value)} />
                    </div>
                    <TextInput type="date" aria-label="From" value={filters.from ?? ''} onChange={(e) => load({ from: e.target.value })} />
                    <TextInput type="date" aria-label="To" value={filters.to ?? ''} onChange={(e) => load({ to: e.target.value })} />
                </div>
                <div className="mb-6 flex flex-wrap gap-2">
                    <button type="button" aria-pressed={!filters.from && !filters.to} className={chip(!filters.from && !filters.to)} onClick={() => load({ from: '', to: '' })}>All dates</button>
                    {Object.entries(presets).map(([name, [from, to]]) => {
                        const on = filters.from === from && filters.to === to;
                        return <button key={name} type="button" aria-pressed={on} className={chip(on)} onClick={() => load({ from, to })}>{name}</button>;
                    })}
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <StatCard label="Bought" value={formatCurrency(summary.net)} sub={`${summary.bills} bill(s)${filtering ? ' found' : ''}`} />
                    <StatCard label="GST paid on them" value={formatCurrency(summary.gst)} sub={`On ${formatCurrency(summary.taxable)}. Show this to your accountant.`} />
                    <StatCard label="You owe suppliers" value={formatCurrency(summary.owed)} tone={summary.owed > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'} sub="All suppliers, all dates" />
                </div>

                {purchases.data.length === 0
                    ? <div className="py-10 text-center text-slate-400">{filtering ? 'No purchase bills match.' : 'No purchase bills yet. Enter the first bill a supplier gives you.'}</div>
                    : <PurchaseTable purchases={purchases.data} showSupplier />}

                {purchases.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={purchases.current_page} totalPages={purchases.last_page} onPageChange={(page) => load({ page })} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Index;
