import React from 'react';
import { Link, router } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import FormSelect from '@/Components/Form/FormSelect';
import { formatCurrency } from '@/utils/formatCurrency';

const tone = (value) => (value < 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400');

/** 2026-12 as December 2026. */
const monthName = (month) => new Date(`${month}-01T00:00:00Z`).toLocaleDateString('en-IN', { month: 'long', year: 'numeric', timeZone: 'UTC' });

const Line = ({ label, value, sign = '', strong = false, className = '' }) => (
    <div className={`flex items-baseline justify-between gap-4 py-2 ${strong ? 'border-t border-slate-300 font-bold text-slate-800 dark:border-slate-600 dark:text-white' : 'text-sm text-slate-600 dark:text-slate-300'}`}>
        <span>{label}</span>
        <span className={`whitespace-nowrap font-mono ${className}`}>{sign}{formatCurrency(value)}</span>
    </div>
);

const Warning = ({ children }) => (
    <p className="rounded border border-amber-300 bg-amber-50 px-3 py-2 text-sm text-amber-800 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-300">{children}</p>
);

/** What the shop really earned in a month, step by step. Worked out by MonthlyProfitService. */
const Profit = ({ months, current, history, expiredStock, isThisMonth, gstRegistered }) => {
    const { bills, expenses, count_difference: difference, not_a_cost: apart } = current;
    const open = (month) => router.get(route('finance.profit'), { month }, { preserveState: true, preserveScroll: true });

    return (
        <DashboardLayout head="Monthly profit">
            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Monthly profit</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">Medicine counts as a cost when you sell it, not when you buy it.</p>
                    </div>
                    <FormSelect id="month" label="Month" width="w-full sm:w-52" options={months.map((m) => ({ id: m, name: monthName(m) }))} value={current.month} onChange={(e) => open(e.target.value)} />
                </div>

                <div className="grid grid-cols-1 gap-6 lg:grid-cols-2">
                    <div className="rounded-lg border border-slate-200 p-5 dark:border-slate-700">
                        <div className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">
                            {current.profit < 0 ? 'Loss' : 'Real profit'}, {monthName(current.month)}{isThisMonth && ' so far'}
                        </div>
                        <div className={`mb-4 mt-1 font-mono text-3xl font-bold ${tone(current.profit)}`}>
                            {formatCurrency(Math.abs(current.profit))}
                            {current.profit > 0 && current.margin !== null && <span className="ml-2 text-sm font-normal">{current.margin}% of sales</span>}
                        </div>
                        <Line label={`Sales on ${bills.bills - bills.left_out} bill(s), less returns${gstRegistered ? ', without GST' : ''}`} value={bills.sales} />
                        <Line label={<>What that medicine cost you{bills.estimated && <span className="ml-1 text-xs text-amber-600 dark:text-amber-400" title="Some old bills did not save their cost, so today's purchase price is used">est.</span>}</>} value={bills.cost} sign="− " />
                        <Line label="Profit on bills" value={bills.profit} strong className={tone(bills.profit)} />
                        {expenses.map((e) => <Line key={e.category} label={e.category} value={e.total} sign="− " />)}
                        {difference !== 0 && <Line label={difference < 0 ? 'Cash found short' : 'Cash found extra'} value={Math.abs(difference)} sign={difference < 0 ? '− ' : '+ '} />}
                        <Line label={current.profit < 0 ? 'Loss' : 'Real profit'} value={current.profit} strong className={tone(current.profit)} />
                    </div>

                    <div className="space-y-3">
                        {expenses.length === 0 && (
                            <Warning>No expenses are entered for this month, so this is not your real profit yet. <Link href={route('finance.expenses')} className="font-semibold underline">Add them</Link>.</Warning>
                        )}
                        {bills.left_out > 0 && <Warning>{bills.left_out} bill(s) are left out because the cost of a medicine on them is not known. Add its purchase price on Stock / Batches.</Warning>}
                        {expiredStock > 0 && <Warning>Stock that cost {formatCurrency(expiredStock)} expired in {monthName(current.month)} and is still on your shelf. It is not taken off above: it is a loss unless a supplier takes it back.</Warning>}
                        {isThisMonth && expenses.length > 0 && <Warning>The month is not over. Expenses you pay later this month will bring this down.</Warning>}

                        {apart.length > 0 && (
                            <div className="rounded-lg border border-slate-200 p-5 dark:border-slate-700">
                                <h2 className="font-bold text-slate-800 dark:text-white">Paid, but not a cost of this month</h2>
                                <p className="text-xs text-slate-500 dark:text-slate-400">It left your cash or bank, but it is not taken off the profit. Your accountant may treat some of it differently.</p>
                                {apart.map((e) => <Line key={e.category} label={<>{e.category} <span className="text-xs text-slate-500 dark:text-slate-400">· {e.why_not}</span></>} value={e.total} />)}
                            </div>
                        )}
                    </div>
                </div>

                {history.length > 1 && (
                    <>
                        <h2 className="mb-2 mt-8 text-lg font-bold text-slate-800 dark:text-white">Month by month</h2>
                        <div className="overflow-x-auto">
                            <Table hoverable>
                                <TableHead>
                                    <TableRow>
                                        <TableHeadCell>Month</TableHeadCell>
                                        <TableHeadCell className="text-right">Sales</TableHeadCell>
                                        <TableHeadCell className="text-right">Profit on bills</TableHeadCell>
                                        <TableHeadCell className="text-right">Expenses</TableHeadCell>
                                        <TableHeadCell className="text-right">Real profit</TableHeadCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody className="divide-y">
                                    {history.map((m) => (
                                        <TableRow key={m.month}>
                                            <TableCell className="whitespace-nowrap py-3 text-sm"><button type="button" onClick={() => open(m.month)} className="text-blue-600 hover:underline dark:text-blue-400">{monthName(m.month)}</button></TableCell>
                                            <TableCell className="py-3 text-right font-mono">{formatCurrency(m.sales)}</TableCell>
                                            <TableCell className="py-3 text-right font-mono">{formatCurrency(m.bill_profit)}</TableCell>
                                            <TableCell className="py-3 text-right font-mono">{formatCurrency(m.costs)}</TableCell>
                                            <TableCell className={`py-3 text-right font-mono font-semibold ${tone(m.profit)}`}>{formatCurrency(m.profit)}</TableCell>
                                        </TableRow>
                                    ))}
                                </TableBody>
                            </Table>
                        </div>
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">Expenses here include cash found short or extra.</p>
                    </>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Profit;
