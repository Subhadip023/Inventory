import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { MdArrowBack } from 'react-icons/md';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import ReasonModal from '@/Components/Modal/ReasonModal';
import { PurchaseStatus } from './PurchaseTable';
import { round2 } from '@/utils/billing';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const Show = ({ purchase, paid }) => {
    const [cancelling, setCancelling] = useState(false);
    const cancelled = Boolean(purchase.cancelled_at);
    const due = cancelled ? 0 : round2(Number(purchase.net_amount) - paid);

    return (
        <DashboardLayout head={`Purchase ${purchase.bill_no}`}>
            <ReasonModal
                show={cancelling}
                onClose={() => setCancelling(false)}
                url={route('purchases.cancel', purchase.id)}
                title={`Cancel purchase bill ${purchase.bill_no}`}
                placeholder="e.g. Entered twice"
                confirmText="Cancel bill"
                keepText="Keep bill"
            >
                Its stock comes out of your batches, and you no longer owe {formatCurrency(purchase.net_amount)} for it. Money already paid stays on the supplier's account. This only works while none of its stock is sold.
            </ReasonModal>

            <CardContainer className="w-full">
                <div className="mb-6 mt-4 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('purchases.index')} title="Back to purchases"><MdArrowBack className="text-2xl text-slate-700 hover:scale-110 dark:text-slate-200" /></Link>
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Bill {purchase.bill_no}</h1>
                            <div className="text-sm text-slate-500 dark:text-slate-400">
                                <Link href={route('suppliers.show', purchase.supplier.id)} className="text-blue-600 hover:underline dark:text-blue-400">{purchase.supplier.name}</Link>
                                {' · '}{formatDate(purchase.bill_date)}{purchase.created_by && ` · entered by ${purchase.created_by.name}`}
                            </div>
                        </div>
                        <PurchaseStatus purchase={purchase} paid={paid} />
                    </div>
                    {!cancelled && <Button color="red" outline onClick={() => setCancelling(true)}>Cancel bill</Button>}
                </div>

                {cancelled && (
                    <div className="mb-6 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                        Cancelled on {formatDate(purchase.cancelled_at)}{purchase.cancelled_by && ` by ${purchase.cancelled_by.name}`}: {purchase.cancel_reason}
                    </div>
                )}

                <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-4">
                    <StatCard label="Taxable value" value={formatCurrency(purchase.taxable_amount)} />
                    <StatCard label="GST" value={formatCurrency(purchase.tax_amount)} />
                    <StatCard
                        label="Bill total"
                        value={formatCurrency(purchase.net_amount)}
                        sub={[
                            Number(purchase.other_amount) !== 0 && `Other ${formatCurrency(purchase.other_amount)}`,
                            Number(purchase.round_off) !== 0 && `Round off ${formatCurrency(purchase.round_off)}`,
                        ].filter(Boolean).join(' · ')}
                    />
                    <StatCard label="You owe" value={formatCurrency(due)} tone={due > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'} />
                </div>

                <div className="overflow-x-auto">
                    <Table>
                        <TableHead>
                            <TableRow>
                                <TableHeadCell>Medicine</TableHeadCell>
                                <TableHeadCell>Batch · Expiry</TableHeadCell>
                                <TableHeadCell className="text-right">Qty</TableHeadCell>
                                <TableHeadCell className="text-right">Rate</TableHeadCell>
                                <TableHeadCell className="text-right">GST</TableHeadCell>
                                <TableHeadCell className="text-right">MRP</TableHeadCell>
                                <TableHeadCell className="text-right">Cost each</TableHeadCell>
                                <TableHeadCell className="text-right">Total</TableHeadCell>
                            </TableRow>
                        </TableHead>
                        <TableBody className="divide-y">
                            {purchase.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell className="py-3">
                                        <div className="font-semibold text-slate-800 dark:text-white">{i.product?.universal_product?.name ?? 'Medicine'}</div>
                                        <div className="text-xs">{i.product?.universal_product?.manufacturer}</div>
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap py-3 font-mono text-xs">{i.batch_no} · {formatDate(i.expiry_date)}</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{i.quantity}{i.free_quantity > 0 && <div className="text-xs text-green-600 dark:text-green-400">+ {i.free_quantity} free</div>}</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{formatCurrency(i.rate)}{Number(i.discount) > 0 && <div className="text-xs">less {Number(i.discount)}%</div>}</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{Number(i.gst_rate)}%</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{formatCurrency(i.mrp)}</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{formatCurrency(i.unit_cost)}</TableCell>
                                    <TableCell className="py-3 text-right font-mono font-semibold">{formatCurrency(i.total)}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                {purchase.note && <p className="mt-4 text-sm text-slate-600 dark:text-slate-300">Note: {purchase.note}</p>}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Show;
