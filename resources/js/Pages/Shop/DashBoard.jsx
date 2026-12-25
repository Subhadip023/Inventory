import React from 'react';
import { Link } from '@inertiajs/react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { HiExclamation, HiPencilAlt } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import BackupStatus from '@/Components/UI/BackupStatus';
import ExpiryBadge from '@/Components/UI/ExpiryBadge';
import ExpirySummaryCards from '@/Components/UI/ExpirySummaryCards';
import { formatDate } from '@/utils/formatCurrency';

const DashBoard = ({ curent_shop, expiry, can_edit_shop = false, backup = null }) => {
    const { summary, missing, soonest } = expiry;

    return (
        <DashboardLayout head="Dashboard">
            <CardContainer className="w-full">
                <div className="mt-4 mb-6 flex items-start justify-between gap-4">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">{curent_shop.name}</h1>
                        <div className="text-sm text-slate-500 dark:text-slate-400">{curent_shop.type_name} pharmacy</div>
                    </div>
                    {can_edit_shop && (
                        <Link
                            href={route('shops.edit', curent_shop.id)}
                            className="flex shrink-0 items-center gap-1 rounded-lg border border-slate-300 px-3 py-2 text-sm font-medium text-slate-700 hover:bg-slate-100 dark:border-slate-600 dark:text-slate-200 dark:hover:bg-slate-700"
                        >
                            <HiPencilAlt className="h-5 w-5" /> Edit store
                        </Link>
                    )}
                </div>

                {backup && backup.state !== 'ok' && <BackupStatus backup={backup} />}

                <div className="flex items-center justify-between mb-3">
                    <h2 className="text-lg font-semibold text-slate-800 dark:text-white">Expiry Alerts</h2>
                    <Link href={route('expiry.index')} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">
                        Full expiry report →
                    </Link>
                </div>

                <ExpirySummaryCards summary={summary} />

                {missing > 0 && (
                    <div className="mt-4 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800 dark:border-amber-800 dark:bg-amber-900/30 dark:text-amber-300">
                        <HiExclamation className="mt-0.5 h-5 w-5 shrink-0" />
                        <span>
                            {missing} in-stock batch{missing === 1 ? ' has' : 'es have'} no expiry date.{' '}
                            <Link href={route('batches.index')} className="font-semibold underline">Fix on Stock / Batches</Link>.
                        </span>
                    </div>
                )}

                <h3 className="mt-6 mb-3 font-semibold text-slate-800 dark:text-white">Needs action now (expired or expiring within 30 days)</h3>
                {soonest.length === 0 ? (
                    <div className="rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800 dark:border-green-800 dark:bg-green-900/30 dark:text-green-300">
                        No in-stock batches are expired or expiring in the next 30 days.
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
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {soonest.map((b) => (
                                    <TableRow key={b.id}>
                                        <TableCell className="py-2 font-semibold text-slate-800 dark:text-white">{b.product}</TableCell>
                                        <TableCell className="py-2 font-mono text-sm">{b.batch_no}</TableCell>
                                        <TableCell className="py-2 text-sm whitespace-nowrap">{formatDate(b.expiry_date)}</TableCell>
                                        <TableCell className="py-2"><ExpiryBadge daysLeft={b.days_left} /></TableCell>
                                        <TableCell className="py-2 text-right font-mono font-semibold">{b.quantity}</TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default DashBoard;
