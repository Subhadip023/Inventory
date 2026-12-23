import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Pagination, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import { HiPlus, HiShoppingCart } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import { NeededBy, RequestStatus } from './parts';

const TABS = [['open', 'To supply'], ['supplied', 'Supplied'], ['cancelled', 'Cancelled'], ['all', 'All']];

const Index = ({ requests, filters, today }) => {
    const [search, setSearch] = useState(filters.search);
    const firstRender = useRef(true);
    const load = ({ status = filters.status, page } = {}) => router.get(
        route('order-book.index'),
        { ...(search.trim() && { search: search.trim() }), ...(status !== 'open' && { status }), ...(page && { page }) },
        { preserveState: true, preserveScroll: true, replace: true },
    );

    // Server-side search, debounced.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return undefined;
        }
        const t = setTimeout(() => load(), 300);
        return () => clearTimeout(t);
    }, [search]);

    return (
        <DashboardLayout head="Order book">
            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Order book</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">What customers asked for on the phone. Stock changes only when you make the bill.</p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button as={Link} color="light" href={route('order-book.buying')}><HiShoppingCart className="mr-2 h-5 w-5" /> Buying list</Button>
                        <Button as={Link} color="blue" href={route('order-book.create')}><HiPlus className="mr-2 h-5 w-5" /> New phone order</Button>
                    </div>
                </div>

                <TextInput id="search" aria-label="Search" icon={FaSearch} placeholder="Customer, phone or medicine" value={search} onChange={(e) => setSearch(e.target.value)} className="mb-3 w-full md:w-1/3" />
                <div className="mb-4 flex flex-wrap border-b border-slate-200 dark:border-slate-700">
                    {TABS.map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            aria-pressed={filters.status === value}
                            onClick={() => load({ status: value })}
                            className={`border-b-2 px-3 py-2 text-sm font-medium sm:px-4 ${filters.status === value ? 'border-blue-600 text-blue-600 dark:border-blue-400 dark:text-blue-400' : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'}`}
                        >
                            {label}
                        </button>
                    ))}
                </div>

                {requests.data.length === 0 && (
                    <div className="py-10 text-center text-slate-400">
                        {filters.search ? 'Nothing matches your search.' : filters.status === 'open' ? 'No phone orders waiting. When a customer calls, press New phone order.' : 'None yet.'}
                    </div>
                )}
                <ul className="space-y-3">
                    {requests.data.map((r) => {
                        const items = r.ready ? r.items.filter((i) => i.left > 0) : r.items;
                        const all = r.ready && r.ready.lines === r.ready.of;
                        return (
                            <li key={r.id} className="flex flex-wrap items-start justify-between gap-3 rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                                <div className="min-w-0 flex-1 basis-64">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link href={route('order-book.show', r.id)} className="font-semibold text-blue-600 hover:underline dark:text-blue-400">{r.number}. {r.customer.name}</Link>
                                        <RequestStatus status={r.status} />
                                    </div>
                                    <div className="mt-1 text-sm text-slate-500 dark:text-slate-400">
                                        {r.customer.phone && <><a href={`tel:${r.customer.phone}`} className="hover:underline">{r.customer.phone}</a> · </>}
                                        <NeededBy date={r.needed_by} today={today} open={Boolean(r.ready)} />
                                    </div>
                                    <div className="mt-2 text-sm text-slate-800 dark:text-slate-200">
                                        {items.slice(0, 4).map((i) => `${i.name} × ${r.ready ? i.left : i.quantity}`).join(', ')}
                                        {items.length > 4 && ` and ${items.length - 4} more`}
                                    </div>
                                </div>
                                {r.ready && (
                                    <div className="flex flex-col items-start gap-2 sm:items-end">
                                        <span className={`text-sm font-semibold ${all ? 'text-green-600 dark:text-green-400' : r.ready.lines > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400'}`}>
                                            {all ? 'All in stock' : `${r.ready.lines} of ${r.ready.of} fully in stock`}
                                        </span>
                                        <Button as={Link} size="sm" color={all ? 'green' : 'light'} href={route('orders.create', { request: r.id })}>Make bill</Button>
                                    </div>
                                )}
                            </li>
                        );
                    })}
                </ul>
                {requests.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={requests.current_page} totalPages={requests.last_page} onPageChange={(page) => load({ page })} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Index;
