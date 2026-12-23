import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { MdArrowBack } from 'react-icons/md';
import { HiCash, HiPencil, HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import StatCard from '@/Components/UI/StatCard';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import PaymentModal from '@/Components/Modal/PaymentModal';
import SupplierFormModal from '@/Components/Modal/SupplierFormModal';
import PurchaseTable from '../Purchases/PurchaseTable';
import { SUPPLIER_MODES } from '@/utils/paymentModes';
import { round2 } from '@/utils/billing';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const Show = ({ supplier, isWholesale = false, summary, purchases, payments, today, canDelete }) => {
    const [open, setOpen] = useState(null); // 'edit' | 'pay' | 'delete' | a payment to remove
    const close = () => setOpen(null);
    const owed = Math.max(0, summary.balance);

    return (
        <DashboardLayout head={`Supplier · ${supplier.name}`}>
            <SupplierFormModal show={open === 'edit'} onClose={close} supplier={supplier} isWholesale={isWholesale} />
            <PaymentModal
                show={open === 'pay'}
                onClose={close}
                url={route('suppliers.payments.store', supplier.id)}
                title="Pay supplier"
                fullAmount={owed}
                modes={SUPPLIER_MODES}
                today={today}
                note={(amount) => amount > owed && (
                    <p className="text-xs text-amber-700 dark:text-amber-400">{formatCurrency(round2(amount - owed))} more than you owe: it is kept as an advance for the next bill.</p>
                )}
            >
                You owe <span className="font-semibold text-red-600 dark:text-red-400">{formatCurrency(owed)}</span>. The oldest unpaid bills are covered first.
            </PaymentModal>
            <ConfirmModal open={open === 'delete'} title="Delete Supplier" message={`Delete ${supplier.name}? This cannot be undone.`} onConfirm={() => router.delete(route('suppliers.destroy', supplier.id))} onCancel={close} />
            <ConfirmModal
                open={Boolean(open?.id)}
                title="Remove payment"
                confirmText="Remove payment"
                cancelText="Keep it"
                message={open?.id ? `Remove the payment of ${formatCurrency(open.amount)} on ${formatDate(open.paid_on)}? Do this only if it was entered by mistake.` : ''}
                onConfirm={() => router.delete(route('suppliers.payments.destroy', [supplier.id, open.id]), { preserveScroll: true, onFinish: close })}
                onCancel={close}
            />

            <CardContainer className="w-full">
                <div className="mb-6 mt-4 flex flex-wrap items-center justify-between gap-4">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('suppliers.index')} title="Back to suppliers"><MdArrowBack className="text-2xl text-slate-700 hover:scale-110 dark:text-slate-200" /></Link>
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">{supplier.name}</h1>
                            <div className="text-sm text-slate-500 dark:text-slate-400">
                                {[supplier.phone, supplier.gst_number && `GSTIN ${supplier.gst_number}`, supplier.dl_number && `DL ${supplier.dl_number}`, supplier.address].filter(Boolean).join(' · ')}
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        <Button as={Link} color="blue" href={route('purchases.create', { supplier: supplier.id })}><HiPlus className="mr-2 h-5 w-5" /> Enter bill</Button>
                        <Button color="green" onClick={() => setOpen('pay')}><HiCash className="mr-2 h-5 w-5" /> Pay</Button>
                        <Button color="light" onClick={() => setOpen('edit')}><HiPencil className="mr-2 h-5 w-5" /> Edit</Button>
                        {canDelete && <Button color="red" onClick={() => setOpen('delete')}><HiTrash className="mr-2 h-5 w-5" /> Delete</Button>}
                    </div>
                </div>

                <div className="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
                    <StatCard label={summary.balance < 0 ? 'Advance with them' : 'You owe'} value={formatCurrency(Math.abs(summary.balance))} tone={summary.balance > 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'} />
                    <StatCard label="Total bought" value={formatCurrency(summary.purchased)} sub={`${summary.bills} bill(s)`} />
                    <StatCard label="GST paid" value={formatCurrency(summary.gst)} />
                </div>

                <h2 className="mb-2 text-lg font-bold text-slate-800 dark:text-white">Bills</h2>
                {purchases.length === 0 ? <div className="py-6 text-center text-slate-400">No bills from this supplier yet.</div> : <PurchaseTable purchases={purchases} />}

                <h2 className="mb-2 mt-8 text-lg font-bold text-slate-800 dark:text-white">Payments</h2>
                {payments.length === 0 ? <div className="py-6 text-center text-slate-400">No payments yet.</div> : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Date</TableHeadCell>
                                    <TableHeadCell>Paid by</TableHeadCell>
                                    <TableHeadCell>Details</TableHeadCell>
                                    <TableHeadCell className="text-right">Amount</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Remove</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {payments.map((p) => (
                                    <TableRow key={p.id}>
                                        <TableCell className="whitespace-nowrap py-3 text-sm">{formatDate(p.paid_on)}</TableCell>
                                        <TableCell className="py-3 text-sm">{SUPPLIER_MODES.find((m) => m.id === p.mode)?.name ?? p.mode}</TableCell>
                                        <TableCell className="py-3 text-sm">{[p.purchase && `With bill ${p.purchase.bill_no}`, p.reference_no].filter(Boolean).join(' · ') || '—'}</TableCell>
                                        <TableCell className="py-3 text-right font-mono font-semibold">{formatCurrency(p.amount)}</TableCell>
                                        <TableCell className="py-3 text-right">
                                            <button type="button" title="Remove payment" onClick={() => setOpen(p)} className="text-slate-400 hover:text-red-600"><HiTrash className="h-5 w-5" /></button>
                                        </TableCell>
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

export default Show;
