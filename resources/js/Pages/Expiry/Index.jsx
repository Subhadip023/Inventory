import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import { HiExclamation } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import ExpiryBadge from '@/Components/UI/ExpiryBadge';
import ExpirySummaryCards from '@/Components/UI/ExpirySummaryCards';
import { EXPIRY_BUCKETS } from '@/utils/expiry';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

function Index({ summary, missingExpiry, batches = [], filters = {}, today, showCost }) {
    const [search, setSearch] = useState(filters.search || '');
    const firstRender = useRef(true);
    const bucket = filters.bucket || null;

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const t = setTimeout(() => {
            router.get(
                route('expiry.index'),
                { ...(bucket ? { bucket } : {}), ...(search ? { search } : {}) },
                { preserveState: true, preserveScroll: true, replace: true }
            );
        }, 300);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const title = bucket ? EXPIRY_BUCKETS.find((b) => b.key === bucket)?.label : 'Expired and expiring within 90 days';
    const totalUnits = batches.reduce((sum, b) => sum + b.quantity, 0);
    const totalValue = batches.reduce((sum, b) => sum + b.cost_value, 0);

    return (
        <DashboardLayout head="Expiry Alerts">
            <CardContainer className="w-full">
                <div className="flex flex-wrap items-center justify-between gap-2 mt-4 mb-4">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">Expiry Alerts</h1>
                        <div className="text-sm text-slate-500 dark:text-slate-400">
                            In-stock batches only · as of {formatDate(today)}
                        </div>
                    </div>
                    {bucket && (
                        <Link href={route('expiry.index', search ? { search } : {})} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">
                            Show all (expired + next 90 days)
                        </Link>
                    )}
                </div>

                <ExpirySummaryCards summary={summary} active={bucket} />

                {missingExpiry > 0 && (
                    <div className="mt-4 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                        <HiExclamation className="mt-0.5 h-5 w-5 shrink-0" />
                        <span>
                            {missingExpiry} in-stock batch{missingExpiry === 1 ? ' has' : 'es have'} no expiry date, so{' '}
                            {missingExpiry === 1 ? 'it' : 'they'} can't be tracked.{' '}
                            <Link href={route('batches.index')} className="font-semibold underline">Add dates on the Stock / Batches page</Link>.
                        </span>
                    </div>
                )}

                <div className="mt-6 mb-4 flex flex-wrap items-center justify-between gap-3">
                    <h2 className="text-lg font-semibold text-slate-800 dark:text-white">{title}</h2>
                    <TextInput
                        id="search"
                        type="text"
                        icon={FaSearch}
                        placeholder="Search product, manufacturer or batch..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full md:w-1/3"
                    />
                </div>

                {batches.length === 0 ? (
                    <div className="text-center py-10 text-slate-400">
                        {filters.search ? 'No batches match your search.' : 'Nothing here. No in-stock batches in this range.'}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Product</TableHeadCell>
                                    <TableHeadCell>Batch</TableHeadCell>
                                    <TableHeadCell>Expiry</TableHeadCell>
                                    <TableHeadCell>Status</TableHeadCell>
                                    <TableHeadCell className="text-right">Qty</TableHeadCell>
                                    {showCost && <TableHeadCell className="text-right">Purchase Price</TableHeadCell>}
                                    <TableHeadCell className="text-right">MRP</TableHeadCell>
                                    {showCost && <TableHeadCell className="text-right">Stock Value</TableHeadCell>}
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {batches.map((b) => (
                                    <TableRow key={b.id}>
                                        <TableCell className="py-3">
                                            <div className="font-semibold text-slate-800 dark:text-white">{b.product}</div>
                                            {b.manufacturer && <div className="text-xs text-slate-500 dark:text-slate-400">{b.manufacturer}</div>}
                                        </TableCell>
                                        <TableCell className="py-3 font-mono text-sm">{b.batch_no}</TableCell>
                                        <TableCell className="py-3 text-sm whitespace-nowrap">{formatDate(b.expiry_date)}</TableCell>
                                        <TableCell className="py-3"><ExpiryBadge daysLeft={b.days_left} /></TableCell>
                                        <TableCell className="py-3 text-right font-mono font-semibold">{b.quantity}</TableCell>
                                        {showCost && <TableCell className="py-3 text-right font-mono text-sm">{b.purchase_price !== null ? formatCurrency(b.purchase_price) : '—'}</TableCell>}
                                        <TableCell className="py-3 text-right font-mono text-sm">{b.mrp !== null ? formatCurrency(b.mrp) : '—'}</TableCell>
                                        {showCost && <TableCell className="py-3 text-right font-mono">{formatCurrency(b.cost_value)}</TableCell>}
                                    </TableRow>
                                ))}
                                <TableRow className="bg-slate-50 dark:bg-slate-700/50 font-semibold">
                                    <TableCell className="py-3" colSpan={4}>
                                        {batches.length} batch{batches.length === 1 ? '' : 'es'}
                                    </TableCell>
                                    <TableCell className="py-3 text-right font-mono">{totalUnits}</TableCell>
                                    <TableCell colSpan={showCost ? 2 : 1} />
                                    {showCost && <TableCell className="py-3 text-right font-mono">{formatCurrency(totalValue)}</TableCell>}
                                </TableRow>
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
