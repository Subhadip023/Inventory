import React, { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button, Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { HiPencil, HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import DateRangeFilter from '@/Components/Form/DateRangeFilter';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';
import EntryModal, { ACCOUNTS } from './EntryModal';
import RemoveEntry from './RemoveEntry';

/** What the shop spends besides medicine. */
const Expenses = ({ expenses, totals, filters, presets, today, categories, debts }) => {
    const [adding, setAdding] = useState(false);
    const [editing, setEditing] = useState(null);
    const [removing, setRemoving] = useState(null);
    const load = (next) => {
        const query = Object.fromEntries(Object.entries({ ...filters, ...next }).filter(([, v]) => v));
        router.get(route('finance.expenses'), query.from || query.to ? query : { ...query, all: 1 }, { preserveState: true, preserveScroll: true, replace: true });
    };
    const total = totals.reduce((sum, t) => sum + t.total, 0);

    return (
        <DashboardLayout head="Expenses">
            {adding && <EntryModal type="expense" debts={debts} categories={categories} today={today} onClose={() => setAdding(false)} />}
            {editing && <EntryModal type="expense" debts={debts} entry={editing} categories={categories} today={today} onClose={() => setEditing(null)} />}
            <RemoveEntry entry={removing} onClose={() => setRemoving(null)} />

            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Expenses</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">What the shop spends besides medicine. Supplier bills are under Purchases, interest under Loans and cards.</p>
                    </div>
                    <Button color="blue" onClick={() => setAdding(true)}><HiPlus className="mr-2 h-5 w-5" /> Add expense</Button>
                </div>

                <DateRangeFilter from={filters.from} to={filters.to} presets={presets} onChange={load} onAll={() => load({ from: '', to: '' })} />

                <div className="mb-6 grid grid-cols-1 gap-4 md:grid-cols-3">
                    <StatCard label="Spent" value={formatCurrency(total)} sub={filters.from || filters.to ? 'In these dates' : 'All dates'} />
                    <div className="rounded-lg border border-slate-200 p-4 dark:border-slate-700 md:col-span-2">
                        <div className="mb-2 text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">Where it went</div>
                        {totals.length === 0 ? <span className="text-sm text-slate-400">Nothing yet.</span> : (
                            <div className="flex flex-wrap gap-2">
                                {totals.map((t) => {
                                    const on = filters.category === t.category;
                                    return (
                                        <button
                                            key={t.category}
                                            type="button"
                                            aria-pressed={on}
                                            title={on ? 'Show all expenses' : `Show only ${t.category}`}
                                            onClick={() => load({ category: on ? '' : t.category })}
                                            className={`rounded border px-3 py-1 text-sm ${on ? 'border-blue-600 bg-blue-600 text-white' : 'border-slate-300 text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700'}`}
                                        >
                                            {t.category} <b className="font-mono">{formatCurrency(t.total)}</b>
                                        </button>
                                    );
                                })}
                            </div>
                        )}
                    </div>
                </div>

                {expenses.data.length === 0 ? <div className="py-10 text-center text-slate-400">No expenses on these dates.</div> : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Date</TableHeadCell>
                                    <TableHeadCell>What for</TableHeadCell>
                                    <TableHeadCell>Paid from</TableHeadCell>
                                    <TableHeadCell className="text-right">Amount</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Edit or remove</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {expenses.data.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="whitespace-nowrap py-3 text-sm">{formatDate(e.day)}</TableCell>
                                        <TableCell className="min-w-48 py-3 text-sm">
                                            <span className="font-semibold text-slate-800 dark:text-white">{e.category}</span>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">{[e.paid_to, e.note, e.by && `by ${e.by}`].filter(Boolean).join(' · ')}</div>
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap py-3 text-sm">{e.account === 'debt' ? `On credit: ${e.debt}` : ACCOUNTS.find((a) => a.id === e.account)?.name}</TableCell>
                                        <TableCell className="py-3 text-right font-mono font-semibold">{formatCurrency(e.amount)}</TableCell>
                                        <TableCell className="whitespace-nowrap py-3 text-right">
                                            <button type="button" title="Edit expense" onClick={() => setEditing(e)} className="mr-3 text-blue-500 hover:text-blue-700"><HiPencil className="h-5 w-5" /></button>
                                            <button type="button" title="Remove expense" onClick={() => setRemoving({ id: e.id, title: e.category, amount: e.amount })} className="text-slate-400 hover:text-red-600"><HiTrash className="h-5 w-5" /></button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {expenses.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={expenses.current_page} totalPages={expenses.last_page} onPageChange={(page) => load({ page })} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Expenses;
