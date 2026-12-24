import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { HiArrowLeft, HiCash, HiPencil, HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';
import DebtDue from './DebtDue';
import { BorrowModal, DebtModal, RepayModal } from './DebtModals';
import RemoveEntry from './RemoveEntry';

/** One card or loan and everything on it. */
const Loan = ({ debt, entries, today, canDelete }) => {
    const [open, setOpen] = useState(null); // 'edit' | 'borrow' | 'repay' | 'delete'
    const [removing, setRemoving] = useState(null);
    const close = () => setOpen(null);

    return (
        <DashboardLayout head={debt.name}>
            {open === 'edit' && <DebtModal debt={debt} onClose={close} />}
            {open === 'borrow' && <BorrowModal debt={debt} today={today} onClose={close} />}
            {open === 'repay' && <RepayModal debt={debt} today={today} onClose={close} />}
            <ConfirmModal open={open === 'delete'} title="Remove" message={`Remove ${debt.name}?`} confirmText="Remove" onConfirm={() => router.delete(route('finance.loans.destroy', debt.id))} onCancel={close} />
            <RemoveEntry entry={removing} onClose={() => setRemoving(null)} />

            <CardContainer className="w-full">
                <div className="mb-6 mt-4 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('finance.loans.index')} title="Back to loans and cards"><HiArrowLeft className="text-2xl text-slate-700 hover:scale-110 dark:text-slate-200" /></Link>
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">{debt.name}</h1>
                            <div className="text-sm"><DebtDue debt={debt} />{debt.note && <span className="text-slate-500 dark:text-slate-400"> · {debt.note}</span>}</div>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {debt.owed > 0 && <Button color="green" onClick={() => setOpen('repay')}><HiCash className="mr-2 h-5 w-5" /> Pay</Button>}
                        <Button color="light" onClick={() => setOpen('borrow')}><HiPlus className="mr-2 h-5 w-5" /> Money borrowed</Button>
                        <Button color="light" onClick={() => setOpen('edit')}><HiPencil className="mr-2 h-5 w-5" /> Edit</Button>
                        {canDelete && <Button color="red" onClick={() => setOpen('delete')}><HiTrash className="mr-2 h-5 w-5" /> Remove</Button>}
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <StatCard label={debt.owed < 0 ? 'You paid extra' : 'You owe'} value={formatCurrency(Math.abs(debt.owed))} tone={debt.owed > 0 ? 'text-red-600 dark:text-red-400' : undefined} sub={Number(debt.opening_owed) > 0 ? `${formatCurrency(debt.opening_owed)} of it was owed before you added it here` : null} />
                    <StatCard label="Interest and fees paid" value={formatCurrency(debt.interest_paid)} />
                </div>

                {entries.data.length === 0 ? <div className="py-6 text-center text-slate-400">Nothing on it yet.</div> : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Date</TableHeadCell>
                                    <TableHeadCell>What</TableHeadCell>
                                    <TableHeadCell className="text-right">Paid</TableHeadCell>
                                    <TableHeadCell className="text-right">Interest</TableHeadCell>
                                    <TableHeadCell className="text-right">What you owe</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Remove</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {entries.data.map((e) => (
                                    <TableRow key={e.id}>
                                        <TableCell className="whitespace-nowrap py-3 text-sm">{formatDate(e.day)}</TableCell>
                                        <TableCell className="min-w-48 py-3 text-sm">
                                            <span className="font-semibold text-slate-800 dark:text-white">{e.title}</span>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">{[e.paid_to, e.note, e.by && `by ${e.by}`].filter(Boolean).join(' · ')}</div>
                                        </TableCell>
                                        <TableCell className="py-3 text-right font-mono">{e.added <= 0 && e.amount < 0 ? formatCurrency(-e.amount) : ''}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">{e.interest > 0 ? formatCurrency(e.interest) : ''}</TableCell>
                                        <TableCell className={`whitespace-nowrap py-3 text-right font-mono font-semibold ${e.added > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'}`}>{e.added > 0 ? '+ ' : '− '}{formatCurrency(Math.abs(e.added))}</TableCell>
                                        <TableCell className="py-3 text-right">
                                            <button type="button" title="Remove entry" onClick={() => setRemoving({ id: e.id, title: e.title, amount: e.amount })} className="text-slate-400 hover:text-red-600"><HiTrash className="h-5 w-5" /></button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {entries.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={entries.current_page} totalPages={entries.last_page} onPageChange={(page) => router.get(route('finance.loans.show', debt.id), { page }, { preserveState: true })} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Loan;
