import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { HiCalculator, HiMinus, HiPencil, HiSwitchHorizontal, HiTrash, HiUser } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import DateRangeFilter from '@/Components/Form/DateRangeFilter';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';
import EntryModal, { ACCOUNTS } from './EntryModal';
import BookModal from './BookModal';
import CountModal from './CountModal';
import RemoveEntry from './RemoveEntry';

const IN = 'text-green-600 dark:text-green-400';
const OUT = 'text-red-600 dark:text-red-400';

/** Everything that moved the shop's cash and bank balance. */
const CashBook = ({ book, rows, summary, cashNow, lastCount, filters, presets, today, categories, debts, dueSoon }) => {
    const [open, setOpen] = useState(null); // 'expense' | 'owner' | 'transfer' | 'book' | 'count'
    const [removing, setRemoving] = useState(null);
    const close = () => setOpen(null);
    const load = (patch) => router.get(route('finance.index'), { ...filters, ...patch }, { preserveState: true, preserveScroll: true, replace: true });

    return (
        <DashboardLayout head="Cash book">
            {['expense', 'owner', 'transfer'].includes(open) && <EntryModal type={open} categories={categories} debts={debts} today={today} onClose={close} />}
            {open === 'book' && <BookModal book={book} today={today} onClose={close} />}
            {open === 'count' && <CountModal expected={cashNow} onClose={close} />}
            <RemoveEntry entry={removing} onClose={() => setRemoving(null)} />

            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Cash book</h1>
                        {book && (
                            <div className="text-sm text-slate-500 dark:text-slate-400">
                                Starts {formatDate(book.starts_on)} · {lastCount ? `cash last counted ${formatDate(lastCount)}` : 'cash never counted'}
                                <button type="button" onClick={() => setOpen('book')} className="ml-2 inline-flex items-center text-blue-600 hover:underline dark:text-blue-400"><HiPencil className="mr-1" /> Opening balance</button>
                            </div>
                        )}
                    </div>
                    {book && (
                        <div className="flex flex-wrap gap-2">
                            <Button color="red" onClick={() => setOpen('expense')}><HiMinus className="mr-2 h-5 w-5" /> Expense</Button>
                            <Button color="light" onClick={() => setOpen('owner')}><HiUser className="mr-2 h-5 w-5" /> Owner money</Button>
                            <Button color="light" onClick={() => setOpen('transfer')}><HiSwitchHorizontal className="mr-2 h-5 w-5" /> Cash ↔ bank</Button>
                            <Button color="blue" onClick={() => setOpen('count')}><HiCalculator className="mr-2 h-5 w-5" /> Count cash</Button>
                        </div>
                    )}
                </div>

                {dueSoon.map((d) => (
                    <Link key={d.id} href={route('finance.loans.show', d.id)} className={`mb-3 block rounded border px-3 py-2 text-sm ${d.days_left < 0 ? 'border-red-300 bg-red-50 text-red-800 dark:border-red-700 dark:bg-red-900/30 dark:text-red-300' : 'border-amber-300 bg-amber-50 text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300'}`}>
                        <b>{d.name}</b>: {d.instalment ? `${formatCurrency(d.instalment)} ` : 'payment '}{d.days_left < 0 ? 'was' : 'is'} due on {formatDate(d.next_due_on)}.
                    </Link>
                ))}

                {!book ? (
                    <div className="mx-auto max-w-lg py-10 text-center">
                        <p className="mb-4 text-slate-600 dark:text-slate-300">
                            Start with what the shop has today: the cash in hand and the money in the bank. After that, bills, payments and refunds come in by themselves.
                        </p>
                        <Button color="blue" className="mx-auto" onClick={() => setOpen('book')}>Set opening balance</Button>
                    </div>
                ) : (
                    <>
                        <DateRangeFilter from={filters.from} to={filters.to} presets={presets} onChange={(dates) => load({ ...dates, page: undefined })} />

                        <div className="mb-6 grid grid-cols-1 gap-4 md:grid-cols-2">
                            {ACCOUNTS.map(({ id, name }) => {
                                const s = summary[id];
                                return (
                                    <StatCard
                                        key={id}
                                        label={`${name}, end of ${formatDate(filters.to)}`}
                                        value={formatCurrency(s.closing)}
                                        tone={s.closing < 0 ? OUT : undefined}
                                        sub={<>
                                            Had {formatCurrency(s.opening)} · <span className={IN}>in {formatCurrency(s.in)}</span> · <span className={OUT}>out {formatCurrency(s.out)}</span>
                                            {id === 'cash' && s.closing < 0 && <span className={`mt-1 block ${OUT}`}>Cash can&apos;t be below zero: some money that came in is not entered.</span>}
                                        </>}
                                    />
                                );
                            })}
                        </div>

                        {rows.data.length === 0 ? <div className="py-10 text-center text-slate-400">No money moved on these dates.</div> : (
                            <div className="overflow-x-auto">
                                <Table hoverable>
                                    <TableHead>
                                        <TableRow>
                                            <TableHeadCell>Date</TableHeadCell>
                                            <TableHeadCell>What</TableHeadCell>
                                            <TableHeadCell>Account</TableHeadCell>
                                            <TableHeadCell className="text-right">In</TableHeadCell>
                                            <TableHeadCell className="text-right">Out</TableHeadCell>
                                            <TableHeadCell><span className="sr-only">Remove</span></TableHeadCell>
                                        </TableRow>
                                    </TableHead>
                                    <TableBody className="divide-y">
                                        {rows.data.map((r) => (
                                            <TableRow key={r.key}>
                                                <TableCell className="whitespace-nowrap py-3 text-sm">{formatDate(r.day)}</TableCell>
                                                <TableCell className="min-w-48 py-3 text-sm">
                                                    {r.url
                                                        ? <Link href={r.url} className="font-semibold text-blue-600 hover:underline dark:text-blue-400">{r.title}</Link>
                                                        : <span className="font-semibold text-slate-800 dark:text-white">{r.title}</span>}
                                                    {r.detail && <div className="text-xs text-slate-500 dark:text-slate-400">{r.detail}</div>}
                                                </TableCell>
                                                <TableCell className="whitespace-nowrap py-3 text-sm">{ACCOUNTS.find((a) => a.id === r.account)?.name}</TableCell>
                                                <TableCell className={`py-3 text-right font-mono font-semibold ${IN}`}>{r.amount > 0 && formatCurrency(r.amount)}</TableCell>
                                                <TableCell className={`py-3 text-right font-mono font-semibold ${OUT}`}>{r.amount < 0 && formatCurrency(-r.amount)}</TableCell>
                                                <TableCell className="py-3 text-right">
                                                    {r.entry_id && <button type="button" title="Remove entry" onClick={() => setRemoving({ id: r.entry_id, title: r.title, amount: r.amount })} className="text-slate-400 hover:text-red-600"><HiTrash className="h-5 w-5" /></button>}
                                                </TableCell>
                                            </TableRow>
                                        ))}
                                    </TableBody>
                                </Table>
                            </div>
                        )}
                        {rows.last_page > 1 && (
                            <div className="mt-4 flex justify-center">
                                <Pagination currentPage={rows.current_page} totalPages={rows.last_page} onPageChange={(page) => load({ page })} />
                            </div>
                        )}
                    </>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default CashBook;
