import React from 'react';
import { Link } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const RED = 'text-red-600 dark:text-red-400';
const AMBER = 'text-amber-600 dark:text-amber-400';

const Amount = ({ value, className = '' }) => (
    <TableCell className={`py-3 text-right font-mono ${value > 0 ? className : 'text-slate-400'}`}>{value > 0 ? formatCurrency(value) : '—'}</TableCell>
);

/** Unpaid bills per customer or supplier, by age. `link(id)` gives the page to open, or null. */
const DuesTable = ({ rows, link, who }) => (
    <div className="overflow-x-auto">
        <Table hoverable>
            <TableHead>
                <TableRow>
                    <TableHeadCell>{who}</TableHeadCell>
                    <TableHeadCell className="text-right">Total due</TableHeadCell>
                    <TableHeadCell>Oldest bill</TableHeadCell>
                    <TableHeadCell className="text-right">Up to 30 days</TableHeadCell>
                    <TableHeadCell className="text-right">31–60 days</TableHeadCell>
                    <TableHeadCell className="text-right">Over 60 days</TableHeadCell>
                </TableRow>
            </TableHead>
            <TableBody className="divide-y">
                {rows.map((r) => {
                    const url = r.id && link(r.id);
                    return (
                        <TableRow key={r.id ?? 'guest'}>
                            <TableCell className="min-w-40 py-3 text-sm">
                                {url ? <Link href={url} className="font-semibold text-blue-600 hover:underline dark:text-blue-400">{r.name}</Link> : <span className="font-semibold text-slate-800 dark:text-white">{r.name}</span>}
                                {r.phone && <a href={`tel:${r.phone}`} className="block text-xs text-slate-500 hover:underline dark:text-slate-400">{r.phone}</a>}
                            </TableCell>
                            <TableCell className="py-3 text-right font-mono font-bold text-slate-800 dark:text-white">{formatCurrency(r.due)}<span className="block font-sans text-xs font-normal text-slate-500 dark:text-slate-400">{r.bills} bill(s)</span></TableCell>
                            <TableCell className="whitespace-nowrap py-3 text-sm">
                                {formatDate(r.oldest)}
                                <span className={`block text-xs ${r.days > 60 ? RED : r.days > 30 ? AMBER : ''}`}>{r.days > 0 ? `${r.days} day(s) ago` : 'today'}</span>
                            </TableCell>
                            <Amount value={r.up_to_30} />
                            <Amount value={r.up_to_60} className={AMBER} />
                            <Amount value={r.over_60} className={RED} />
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    </div>
);

export default DuesTable;
