import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button } from 'flowbite-react';
import { HiCreditCard, HiLibrary, HiPlus } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import { round2 } from '@/utils/billing';
import { formatCurrency } from '@/utils/formatCurrency';
import DebtDue from './DebtDue';
import { BorrowModal, DebtModal, RepayModal } from './DebtModals';

/** The shop's credit cards and loans, and what it owes on them. */
const Loans = ({ debts, today }) => {
    const [open, setOpen] = useState(null); // { what: 'add' | 'borrow' | 'repay', debt }
    const close = () => setOpen(null);
    const total = (key) => round2(debts.reduce((sum, d) => sum + Math.max(0, d[key]), 0));

    return (
        <DashboardLayout head="Loans and cards">
            {open?.what === 'add' && <DebtModal onClose={close} />}
            {open?.what === 'borrow' && <BorrowModal debt={open.debt} today={today} onClose={close} />}
            {open?.what === 'repay' && <RepayModal debt={open.debt} today={today} onClose={close} />}

            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Loans and cards</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">Money you must pay back. Borrowing is not income, and only the interest is a cost.</p>
                    </div>
                    <Button color="blue" onClick={() => setOpen({ what: 'add' })}><HiPlus className="mr-2 h-5 w-5" /> Add card or loan</Button>
                </div>

                {debts.length === 0 ? <div className="py-10 text-center text-slate-400">No cards or loans. Add one when you borrow for the shop.</div> : (
                    <>
                        <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <StatCard label="You owe" value={formatCurrency(total('owed'))} tone={total('owed') > 0 ? 'text-red-600 dark:text-red-400' : undefined} />
                            <StatCard label="Interest and fees paid" value={formatCurrency(total('interest_paid'))} sub="What borrowing has cost you so far" />
                        </div>
                        <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                            {debts.map((d) => {
                                const Icon = d.kind === 'card' ? HiCreditCard : HiLibrary;
                                return (
                                    <div key={d.id} className="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                                        <div className="flex items-start justify-between gap-3">
                                            <Link href={route('finance.loans.show', d.id)} className="flex min-w-0 items-center gap-2 font-semibold text-blue-600 hover:underline dark:text-blue-400"><Icon className="h-5 w-5 shrink-0" /> <span className="break-words">{d.name}</span></Link>
                                            <span className="whitespace-nowrap font-mono text-xl font-bold text-slate-800 dark:text-white">{formatCurrency(d.owed)}</span>
                                        </div>
                                        <div className="mt-1 text-sm">
                                            <DebtDue debt={d} />
                                            {d.instalment && d.owed > 0 && <span className="text-slate-500 dark:text-slate-400"> · usually {formatCurrency(d.instalment)}</span>}
                                        </div>
                                        <div className="mt-3 flex flex-wrap gap-2">
                                            {d.owed > 0 && <Button size="sm" color="green" onClick={() => setOpen({ what: 'repay', debt: d })}>Pay</Button>}
                                            <Button size="sm" color="light" onClick={() => setOpen({ what: 'borrow', debt: d })}>Money borrowed</Button>
                                        </div>
                                    </div>
                                );
                            })}
                        </div>
                    </>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Loans;
