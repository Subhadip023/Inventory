import DashboardLayout from '@/Layouts/DashboardLayout';
import React, { useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from "flowbite-react";
import { Link } from '@inertiajs/react';
import { MdArrowBack } from "react-icons/md";
import { HiDuplicate, HiPrinter, HiReply, HiXCircle } from "react-icons/hi";
import CancelBillModal from '@/Components/Modal/CancelBillModal';
import ReturnItemsModal from '@/Components/Modal/ReturnItemsModal';
import ProfitAmount from '@/Components/UI/ProfitAmount';
import { formatToIST } from '@/utils/formatToIST';
import { formatCurrency } from '@/utils/formatCurrency';

const Show = ({ order, placeOfSupply = null, profit = null, canCancel = false, canReturn = false, lines = {} }) => {
    const [cancelOpen, setCancelOpen] = useState(false);
    const [returnOpen, setReturnOpen] = useState(false);
    const returned = Number(order.returned_amount);
    const due = order.cancelled_at ? 0 : Math.max(0, Number(order.net_amount) - returned - Number(order.paid_amount));

    return (
        <DashboardLayout head={`Bill ${order.bill_no}`}>
            {canCancel && <CancelBillModal show={cancelOpen} onClose={() => setCancelOpen(false)} order={order} />}
            {canReturn && <ReturnItemsModal show={returnOpen} onClose={() => setReturnOpen(false)} order={order} lines={lines} />}
            <div className='flex flex-wrap items-center gap-2'>
                 <Link href={route('orders.index')} className=""><MdArrowBack className='text-2xl hover:scale-110' /></Link>
                <h1 className="mr-auto text-2xl font-bold text-mainColor sm:text-3xl">Bill {order.bill_no}</h1>
                {canReturn && (
                    <button type="button" onClick={() => setReturnOpen(true)} className="flex items-center gap-x-2 rounded-md border border-blue-600 px-4 py-2 text-sm font-semibold text-blue-600 hover:bg-blue-50 dark:border-blue-400 dark:text-blue-400 dark:hover:bg-blue-900/30">
                        <HiReply className="text-lg" /> Return items
                    </button>
                )}
                {canCancel && (
                    <button type="button" onClick={() => setCancelOpen(true)} className="flex items-center gap-x-2 rounded-md border border-red-600 px-4 py-2 text-sm font-semibold text-red-600 dark:text-red-400 hover:bg-red-50 dark:hover:bg-red-900/30">
                        <HiXCircle className="text-lg" /> Cancel bill
                    </button>
                )}
                <Link href={route('orders.invoice', order.id)} className="flex items-center gap-x-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    <HiPrinter className="text-lg" /> Print Invoice
                </Link>
            </div>
            {order.cancelled_at && (
                <div className="rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-800 dark:bg-red-900/30 dark:text-red-300">
                    <div className="text-lg font-bold">CANCELLED</div>
                    <div>By {order.cancelled_by?.name ?? 'a removed user'} on {formatToIST(order.cancelled_at)}. Reason: {order.cancel_reason}</div>
                    {Number(order.refund_amount) > 0 && <div>{formatCurrency(order.refund_amount)} refunded ({order.refund_mode === 'online' ? 'online / UPI' : 'cash'}).</div>}
                    {Number(order.refund_amount) === 0 && Number(order.paid_amount) > 0 && <div>{formatCurrency(order.paid_amount)} kept on the customer's account.</div>}
                    <Link href={route('orders.create', { copy: order.id })} className="mt-3 inline-flex items-center gap-x-2 rounded-md bg-blue-600 px-4 py-2 font-semibold text-white hover:bg-blue-700">
                        <HiDuplicate className="text-lg" /> Copy to new bill
                    </Link>
                </div>
            )}
            <div className='grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-3'>
                <h3><span className='font-bold text-blue-600 dark:text-blue-400'>Billed by: </span> {order.created_by?.name??""}</h3>
                {order.credit_override_by && (
                    <h3 className='text-amber-700 dark:text-amber-400'>
                        <span className='font-bold'>Credit limit override approved by: </span> {order.credit_override_by?.name ?? 'a removed user'}
                    </h3>
                )}
                {order.below_cost_approved_by && (
                    <h3 className='text-amber-700 dark:text-amber-400'>
                        <span className='font-bold'>Below-cost sale approved by: </span> {order.below_cost_approved_by?.name ?? 'a removed user'}
                    </h3>
                )}
                <h3><span className='font-bold text-blue-600 dark:text-blue-400'>Customer: </span>  {order.customer
                    ? <Link href={route('customers.show', order.customer.id)} className='text-blue-600 dark:text-blue-400 hover:underline'>{order.customer.name}</Link>
                    : "Guest"}</h3>
                {placeOfSupply && <h3><span className='font-bold text-blue-600 dark:text-blue-400'>Place of supply: </span> {placeOfSupply}</h3>}
            </div>
           

            <h2 className="text-xl font-semibold">Items</h2>


            <div className="overflow-x-auto">
                <Table>
                    <TableHead>
                        <TableRow>
                            <TableHeadCell>Product name</TableHeadCell>
                            <TableHeadCell>Rate</TableHeadCell>
                            <TableHeadCell>Quantity</TableHeadCell>
                            <TableHeadCell>GST %</TableHeadCell>
                            <TableHeadCell>Amount</TableHeadCell>
                            {profit && <TableHeadCell>Cost</TableHeadCell>}
                            {profit && <TableHeadCell>Profit</TableHeadCell>}

                        </TableRow>
                    </TableHead>
                    <TableBody className="divide-y">
                        {order.order_items.map((item) => (
                            <TableRow key={item.id} className="bg-white dark:border-gray-700 dark:bg-gray-800">
                                <TableCell className="whitespace-nowrap font-medium text-gray-900 dark:text-white">
                                    {item.product?.universal_product?.name ?? `Product #${item.product_id}`}
                                </TableCell>
                                <TableCell>{formatCurrency(item.price)}</TableCell>

                                <TableCell>
                                    {item.quantity} {item.unit}
                                    {lines[item.id]?.returned > 0 && <div className="text-xs text-amber-600 dark:text-amber-400">{lines[item.id].returned} returned</div>}
                                </TableCell>
                                <TableCell>{Number(item.gst_rate)}%</TableCell>
                                <TableCell>{formatCurrency(item.total)}</TableCell>
                                {profit && <TableCell>{profit.items[item.id]?.profit == null ? '—' : formatCurrency(profit.items[item.id].cost)}</TableCell>}
                                {profit && <TableCell><ProfitAmount figures={profit.items[item.id]} /></TableCell>}

                            </TableRow>
                        ))
                        }
                    </TableBody>
                </Table>
            </div>

            <div className='grid grid-cols-2 gap-4 md:grid-cols-4'>
                <h3>
                    <span className='font-bold text-green-600 dark:text-green-400'>Total:</span>  
                    {' '}{formatCurrency(order.grand_total)}
                </h3>
                <h3>
                    <span className='font-bold text-red-600 dark:text-red-400'>{order.is_interstate ? 'IGST' : 'GST'}{order.prices_include_tax ? ' (included)' : ''}: </span>
                    {formatCurrency(order.tax_amount)}
                </h3>
                <h3>
                    <span className='font-bold text-blue-600 dark:text-blue-400'>Discount: </span>
                    {formatCurrency(order.discount_amount)}
                </h3>
                <h3>
                    <span className='font-bold text-orange-600 dark:text-orange-400'>Net total: </span>  
                    {formatCurrency(order.net_amount)}
                </h3>
                {returned > 0 && <h3><span className='font-bold text-amber-600 dark:text-amber-400'>Returned: </span>{formatCurrency(returned)}</h3>}
                {!order.cancelled_at && <h3><span className='font-bold text-green-600 dark:text-green-400'>Paid: </span>{formatCurrency(order.paid_amount)}</h3>}
                {due > 0 && <h3><span className='font-bold text-red-600 dark:text-red-400'>Still due: </span>{formatCurrency(due)}</h3>}
            </div>

            {order.returns.length > 0 && (
                <section className="space-y-2">
                    <h2 className="text-xl font-semibold">Returns</h2>
                    {order.returns.map((r) => (
                        <div key={r.id} className="flex flex-wrap items-start justify-between gap-3 rounded-lg bg-white p-4 text-sm shadow dark:bg-gray-800">
                            <div>
                                <div className="font-semibold">{r.label} · {formatCurrency(r.net_amount)}</div>
                                <div className="text-slate-500 dark:text-slate-400">{formatToIST(r.created_at)} by {r.created_by?.name ?? 'a removed user'}. Reason: {r.reason}</div>
                                <ul className="mt-1">
                                    {r.items.map((ri) => {
                                        const item = order.order_items.find((i) => i.id === ri.order_item_id);
                                        return <li key={ri.id}>{ri.quantity} × {item?.product?.universal_product?.name ?? 'Item'} ({ri.restock ? 'back to stock' : 'damaged'})</li>;
                                    })}
                                </ul>
                                {Number(r.refund_amount) > 0 && <div className="mt-1">{formatCurrency(r.refund_amount)} refunded ({r.refund_mode === 'online' ? 'online / UPI' : 'cash'})</div>}
                                {Number(r.kept_amount) > 0 && <div className="mt-1">{formatCurrency(r.kept_amount)} kept on the customer's account</div>}
                            </div>
                            <Link href={route('orders.returns.show', r.id)} className="flex items-center gap-x-1 font-semibold text-blue-600 hover:underline dark:text-blue-400">
                                <HiPrinter className="text-lg" /> Print slip
                            </Link>
                        </div>
                    ))}
                </section>
            )}

            {profit && (
                <div className="max-w-md rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                    <h2 className="font-semibold">Profit on this bill</h2>
                    <div className="mt-1"><ProfitAmount figures={profit.total} /></div>
                    {profit.total.profit !== null && (
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Sales after discount{returned > 0 && ' and returns'}, without GST {formatCurrency(profit.total.sales)} − cost {formatCurrency(profit.total.cost)}. Never printed on the invoice.
                        </p>
                    )}
                </div>
            )}

        </DashboardLayout>
    );
}

export default Show;
