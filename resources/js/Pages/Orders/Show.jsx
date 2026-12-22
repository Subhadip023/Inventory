import DashboardLayout from '@/Layouts/DashboardLayout';
import React from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from "flowbite-react";
import { Link } from '@inertiajs/react';
import { MdArrowBack } from "react-icons/md";
import { HiPrinter } from "react-icons/hi";
import ProfitAmount from '@/Components/UI/ProfitAmount';
import { formatCurrency } from '@/utils/formatCurrency';

const Show = ({ order, profit = null }) => {
    return (
        <DashboardLayout head={`Bill #${order.id}`}>
            <div className='flex items-center gap-x-2'>
                 <Link href={route('orders.index')} className=""><MdArrowBack className='text-2xl hover:scale-110' /></Link>
                <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Bill #{order.id}</h1>
                <Link href={route('orders.invoice', order.id)} className="ml-auto flex items-center gap-x-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    <HiPrinter className="text-lg" /> Print Invoice
                </Link>
            </div>
            <div className='grid grid-cols-1 gap-x-4 gap-y-2 sm:grid-cols-3'>
                <h3><span className='font-bold text-blue-600'>Billed by: </span> {order.created_by?.name??""}</h3>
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
                <h3><span className='font-bold text-blue-600'>Customer: </span>  {order.customer
                    ? <Link href={route('customers.show', order.customer.id)} className='text-blue-600 hover:underline'>{order.customer.name}</Link>
                    : "Guest"}</h3>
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

                                <TableCell>{item.quantity}</TableCell>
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
                    <span className='font-bold text-green-600'>Total:</span>  
                    {' '}{formatCurrency(order.grand_total)}
                </h3>
                <h3>
                    <span className='font-bold text-red-600'>GST{order.prices_include_tax ? ' (included)' : ''}: </span>
                    {formatCurrency(order.tax_amount)}
                </h3>
                <h3>
                    <span className='font-bold text-blue-600'>Discount: </span>
                    {formatCurrency(order.discount_amount)}
                </h3>
                <h3>
                    <span className='font-bold text-orange-600'>Net total: </span>  
                    {formatCurrency(order.net_amount)}
                </h3>
            </div>

            {profit && (
                <div className="max-w-md rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                    <h2 className="font-semibold">Profit on this bill</h2>
                    <div className="mt-1"><ProfitAmount figures={profit.total} /></div>
                    {profit.total.profit !== null && (
                        <p className="mt-1 text-xs text-slate-500 dark:text-slate-400">
                            Sales after discount, without GST {formatCurrency(profit.total.sales)} − cost {formatCurrency(profit.total.cost)}. Never printed on the invoice.
                        </p>
                    )}
                </div>
            )}

        </DashboardLayout>
    );
}

export default Show;
