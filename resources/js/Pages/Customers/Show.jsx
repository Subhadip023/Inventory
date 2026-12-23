import React, { useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Badge, Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { MdArrowBack } from 'react-icons/md';
import { HiCash, HiPencil, HiPrinter, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import Modal from '@/Components/Modal/Modal';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import CustomerFormModal from '@/Components/Modal/CustomerFormModal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const STATUS_COLOR = { paid: 'success', partial: 'warning', unpaid: 'failure' };
const ENTRY_LABEL = { sale: 'Bill', payment: 'Payment', adjustment: 'Adjustment' };

const Stat = ({ label, value, tone = 'text-slate-800 dark:text-white', sub }) => (
    <div className="rounded-lg border border-slate-200 dark:border-slate-700 p-4 bg-white dark:bg-slate-800">
        <div className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</div>
        <div className={`mt-1 text-2xl font-bold font-mono ${tone}`}>{value}</div>
        {sub && <div className="mt-1 text-xs text-slate-500 dark:text-slate-400">{sub}</div>}
    </div>
);

const Detail = ({ label, children }) => (
    <div>
        <dt className="text-xs uppercase tracking-wide text-slate-500 dark:text-slate-400">{label}</dt>
        <dd className="text-sm text-slate-800 dark:text-slate-200 break-words">{children || '—'}</dd>
    </div>
);

const ReceivePaymentModal = ({ show, onClose, customer, outstanding }) => {
    const form = useForm({ amount: '', mode: 'cash', reference_no: '' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(route('customers.payments.store', customer.id), {
            preserveScroll: true,
            onSuccess: close,
        });
    };

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="mx-8 my-5 space-y-2">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white mt-4">Receive Payment</h2>
                <p className="text-sm text-slate-500 dark:text-slate-400">
                    Outstanding: <span className="font-semibold text-red-600">{formatCurrency(outstanding)}</span>. The payment is applied to the oldest unpaid bills first.
                </p>

                <FormInput
                    id="amount"
                    label="Amount (₹)"
                    type="number"
                    placeholder="0.00"
                    value={form.data.amount}
                    onChange={(e) => form.setData('amount', e.target.value)}
                    error={form.errors.amount}
                />
                <button
                    type="button"
                    className="text-xs text-blue-600 hover:underline"
                    onClick={() => form.setData('amount', Number(outstanding).toFixed(2))}
                >
                    Pay full outstanding
                </button>
                <FormSelect
                    id="mode"
                    label="Mode"
                    options={[{ id: 'cash', name: 'Cash' }, { id: 'online', name: 'Online / UPI' }]}
                    value={form.data.mode}
                    onChange={(e) => form.setData('mode', e.target.value)}
                    error={form.errors.mode}
                />
                <FormInput
                    id="reference_no"
                    label="Reference No. (optional)"
                    placeholder="UPI / transaction ID"
                    value={form.data.reference_no}
                    onChange={(e) => form.setData('reference_no', e.target.value)}
                    error={form.errors.reference_no}
                />

                <div className="flex justify-end items-center gap-x-2 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <CancelButton type="button" onClick={close}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={form.processing}>Record Payment</SaveButton>
                </div>
            </form>
        </Modal>
    );
};

function Show({ customer, summary, orders = [], ledger = [], canDelete, isWholesale = false }) {
    const [tab, setTab] = useState('bills');
    const [editOpen, setEditOpen] = useState(false);
    const [payOpen, setPayOpen] = useState(false);
    const [deleteOpen, setDeleteOpen] = useState(false);
    const deleteForm = useForm({});

    const creditLimit = Number(customer.credit_limit) || 0;
    // Wholesale: a limit of 0 means no credit at all. Retail: 0 means no limit.
    const ceiling = creditLimit > 0 ? creditLimit : isWholesale ? 0 : null;
    const overLimit = ceiling !== null && summary.balance > ceiling;

    const tabClass = (name) =>
        `px-4 py-2 text-sm font-medium border-b-2 ${
            tab === name
                ? 'border-blue-600 text-blue-600 dark:text-blue-400 dark:border-blue-400'
                : 'border-transparent text-slate-500 hover:text-slate-700 dark:text-slate-400 dark:hover:text-slate-200'
        }`;

    return (
        <DashboardLayout head={`Customer · ${customer.name}`}>
            <CustomerFormModal show={editOpen} onClose={() => setEditOpen(false)} customer={customer} isWholesale={isWholesale} />
            <ReceivePaymentModal show={payOpen} onClose={() => setPayOpen(false)} customer={customer} outstanding={summary.outstanding} />
            <ConfirmModal
                open={deleteOpen}
                title="Delete Customer"
                message={`Delete ${customer.name}? This cannot be undone.`}
                onConfirm={() => deleteForm.delete(route('customers.destroy', customer.id))}
                onCancel={() => setDeleteOpen(false)}
            />

            <CardContainer className="w-full">
                {/* Header */}
                <div className="flex flex-wrap items-center justify-between gap-4 mt-4 mb-6">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('customers.index')} title="Back to customers">
                            <MdArrowBack className="text-2xl hover:scale-110 text-slate-700 dark:text-slate-200" />
                        </Link>
                        <div>
                            <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">{customer.name}</h1>
                            <div className="text-sm text-slate-500 dark:text-slate-400">Customer since {formatDate(customer.created_at)}</div>
                        </div>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {summary.outstanding > 0 && (
                            <Button color="green" onClick={() => setPayOpen(true)}>
                                <HiCash className="mr-2 h-5 w-5" /> Receive Payment
                            </Button>
                        )}
                        <Button color="light" onClick={() => setEditOpen(true)}>
                            <HiPencil className="mr-2 h-5 w-5" /> Edit
                        </Button>
                        {canDelete && (
                            <Button color="red" onClick={() => setDeleteOpen(true)}>
                                <HiTrash className="mr-2 h-5 w-5" /> Delete
                            </Button>
                        )}
                    </div>
                </div>

                {/* Summary */}
                <div className="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-6">
                    <Stat label="Total Billed" value={formatCurrency(summary.total_billed)} sub={`${summary.orders_count} bill(s)`} />
                    <Stat label={summary.total_paid < 0 ? 'Refunded' : 'Total Paid'} value={formatCurrency(Math.abs(summary.total_paid))} tone="text-green-600" />
                    <Stat
                        label={summary.balance < 0 ? 'Advance' : 'Outstanding'}
                        value={formatCurrency(Math.abs(summary.balance))}
                        tone={summary.balance > 0 ? 'text-red-600' : 'text-green-600'}
                        sub={creditLimit > 0 ? `Credit limit ${formatCurrency(creditLimit)}` : isWholesale ? 'No credit: bills must be paid in full' : 'No credit limit set'}
                    />
                    <Stat label="Last Purchase" value={formatDate(summary.last_purchase_at)} />
                </div>

                {overLimit && (
                    <div className="mb-6 rounded-lg border border-red-200 bg-red-50 p-3 text-sm text-red-700 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                        Outstanding balance is over this customer's credit limit by {formatCurrency(summary.balance - ceiling)}. New bills must be paid in full unless the owner approves.
                    </div>
                )}

                {/* Details */}
                <dl className="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6 rounded-lg border border-slate-200 dark:border-slate-700 p-4">
                    <Detail label="Phone">{customer.phone}</Detail>
                    <Detail label="GSTIN">{customer.gst_number}</Detail>
                    <Detail label="Drug Licence No.">{customer.dl_number}</Detail>
                    <Detail label="Address">{customer.address}</Detail>
                </dl>

                {/* Tabs */}
                <div className="flex border-b border-slate-200 dark:border-slate-700 mb-4">
                    <button className={tabClass('bills')} onClick={() => setTab('bills')}>Bills ({orders.length})</button>
                    <button className={tabClass('statement')} onClick={() => setTab('statement')}>Statement ({ledger.length})</button>
                </div>

                {tab === 'bills' &&
                    (orders.length === 0 ? (
                        <div className="text-center py-10 text-slate-400">No bills yet for this customer.</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table hoverable>
                                <TableHead>
                                    <TableRow>
                                        <TableHeadCell>Bill #</TableHeadCell>
                                        <TableHeadCell>Date</TableHeadCell>
                                        <TableHeadCell className="text-right">Items</TableHeadCell>
                                        <TableHeadCell className="text-right">Amount</TableHeadCell>
                                        <TableHeadCell className="text-right">Paid</TableHeadCell>
                                        <TableHeadCell className="text-right">Due</TableHeadCell>
                                        <TableHeadCell>Status</TableHeadCell>
                                        <TableHeadCell><span className="sr-only">Invoice</span></TableHeadCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody className="divide-y">
                                    {orders.map((o) => {
                                        const due = o.cancelled_at ? 0 : Math.max(0, Number(o.net_amount) - Number(o.returned_amount) - Number(o.paid_amount));
                                        return (
                                            <TableRow key={o.id} className={o.cancelled_at ? 'opacity-60' : ''}>
                                                <TableCell className="py-3 font-mono">
                                                    <Link href={route('orders.show', o.id)} className="text-blue-600 hover:underline dark:text-blue-400">#{o.id}</Link>
                                                </TableCell>
                                                <TableCell className="py-3 text-sm">{formatDate(o.created_at)}</TableCell>
                                                <TableCell className="py-3 text-right font-mono">{o.order_items_count}</TableCell>
                                                <TableCell className="py-3 text-right font-mono">
                                                    {formatCurrency(o.net_amount)}
                                                    {Number(o.returned_amount) > 0 && <div className="text-xs text-amber-600">Returned {formatCurrency(o.returned_amount)}</div>}
                                                </TableCell>
                                                <TableCell className="py-3 text-right font-mono text-green-600">{formatCurrency(o.paid_amount)}</TableCell>
                                                <TableCell className={`py-3 text-right font-mono ${due > 0 ? 'text-red-600 font-semibold' : 'text-slate-400'}`}>
                                                    {formatCurrency(due)}
                                                </TableCell>
                                                <TableCell className="py-3">
                                                    <Badge color={(!o.cancelled_at && STATUS_COLOR[o.payment_status]) || 'gray'} className="w-fit capitalize">{o.cancelled_at ? 'cancelled' : o.payment_status}</Badge>
                                                </TableCell>
                                                <TableCell className="py-3">
                                                    <Link href={route('orders.invoice', o.id)} title="Print invoice">
                                                        <HiPrinter className="text-xl text-slate-600 hover:text-slate-900 dark:text-slate-300" />
                                                    </Link>
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    ))}

                {tab === 'statement' &&
                    (ledger.length === 0 ? (
                        <div className="text-center py-10 text-slate-400">No transactions yet.</div>
                    ) : (
                        <div className="overflow-x-auto">
                            <Table hoverable>
                                <TableHead>
                                    <TableRow>
                                        <TableHeadCell>Date</TableHeadCell>
                                        <TableHeadCell>Type</TableHeadCell>
                                        <TableHeadCell>Details</TableHeadCell>
                                        <TableHeadCell className="text-right">Debit</TableHeadCell>
                                        <TableHeadCell className="text-right">Credit</TableHeadCell>
                                        <TableHeadCell className="text-right">Balance</TableHeadCell>
                                    </TableRow>
                                </TableHead>
                                <TableBody className="divide-y">
                                    {ledger.map((e) => {
                                        const amt = Number(e.amount);
                                        return (
                                            <TableRow key={e.id}>
                                                <TableCell className="py-3 text-sm whitespace-nowrap">{formatDate(e.created_at)}</TableCell>
                                                <TableCell className="py-3 text-sm">{ENTRY_LABEL[e.type] || e.type}</TableCell>
                                                <TableCell className="py-3 text-sm">
                                                    {e.order_id ? (
                                                        <Link href={route('orders.show', e.order_id)} className="text-blue-600 hover:underline dark:text-blue-400">
                                                            {e.note || `Bill #${e.order_id}`}
                                                        </Link>
                                                    ) : (
                                                        e.note || '—'
                                                    )}
                                                </TableCell>
                                                <TableCell className="py-3 text-right font-mono">{amt > 0 ? formatCurrency(amt) : ''}</TableCell>
                                                <TableCell className="py-3 text-right font-mono text-green-600">{amt < 0 ? formatCurrency(-amt) : ''}</TableCell>
                                                <TableCell className={`py-3 text-right font-mono font-semibold ${e.balance > 0 ? 'text-red-600' : 'text-slate-700 dark:text-slate-200'}`}>
                                                    {formatCurrency(Math.abs(e.balance))}
                                                    {e.balance < 0 && <span className="text-xs font-normal"> adv</span>}
                                                </TableCell>
                                            </TableRow>
                                        );
                                    })}
                                </TableBody>
                            </Table>
                        </div>
                    ))}
            </CardContainer>
        </DashboardLayout>
    );
}

export default Show;
