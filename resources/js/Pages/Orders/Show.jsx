import DashboardLayout from '@/Layouts/DashboardLayout';
import React from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from "flowbite-react";
import { Link } from '@inertiajs/react';
import { MdArrowBack } from "react-icons/md";
import { HiPrinter } from "react-icons/hi";

const Show = ({ order }) => {
    return (
        <DashboardLayout>
            <div className='flex items-center  my-4 mx-10 gap-x-2'>
                 <Link href={route('orders.index')} className=""><MdArrowBack className='text-2xl hover:scale-110' /></Link>
                <h2 className="text-2xl font-semibold">Show Order</h2>
                <Link href={route('orders.invoice', order.id)} className="ml-auto flex items-center gap-x-2 rounded-md bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700">
                    <HiPrinter className="text-lg" /> Print Invoice
                </Link>
            </div>
            <div className='grid grid-cols-3 gap-4 my-10 mx-10 '>
                <h3><span className='font-bold text-blue-600'>Order ID: </span>  {order.id}</h3>
                <h3><span className='font-bold text-blue-600'>Order Created By: </span> {order.created_by?.name??""}</h3>
                {order.credit_override_by && (
                    <h3 className='text-amber-700 dark:text-amber-400'>
                        <span className='font-bold'>Credit limit override approved by: </span> {order.credit_override_by?.name ?? 'a removed user'}
                    </h3>
                )}
                <h3><span className='font-bold text-blue-600'>Customer Name : </span>  {order.customer
                    ? <Link href={route('customers.show', order.customer.id)} className='text-blue-600 hover:underline'>{order.customer.name}</Link>
                    : "Guest"}</h3>
            </div>
           

            <div>
                <h2 className="text-xl font-semibold my-4 mx-10">Order Items</h2>
            </div>


            <div className="overflow-x-auto my-4 mx-10">
                <Table>
                    <TableHead>
                        <TableRow>
                            <TableHeadCell>Product name</TableHeadCell>
                            <TableHeadCell>Rate</TableHeadCell>
                            <TableHeadCell>Quantity</TableHeadCell>
                            <TableHeadCell>GST %</TableHeadCell>
                            <TableHeadCell>Amount</TableHeadCell>

                        </TableRow>
                    </TableHead>
                    <TableBody className="divide-y">
                        {order.order_items.map((item) => (
                            <TableRow key={item.id} className="bg-white dark:border-gray-700 dark:bg-gray-800">
                                <TableCell className="whitespace-nowrap font-medium text-gray-900 dark:text-white">
                                    {item.product?.universal_product?.name ?? `Product #${item.product_id}`}
                                </TableCell>
                                <TableCell>{item.price}</TableCell>

                                <TableCell>{item.quantity}</TableCell>
                                <TableCell>{item.gst_rate}</TableCell>
                                <TableCell>{item.total}</TableCell>

                            </TableRow>
                        ))
                        }
                    </TableBody>
                </Table>
            </div>

            <div className='grid grid-cols-4 gap-4 my-10 mx-10 '>
                <h3>
                    <span className='font-bold text-green-600'>Total:</span>  
                    {order.grand_total} rs
                </h3>
                <h3>
                    <span className='font-bold text-red-600'>GST{order.prices_include_tax ? ' (included)' : ''}: </span>
                    {order.tax_amount} rs
                </h3>
                <h3>
                    <span className='font-bold text-blue-600'>Discount : </span>
                    {order.discount_amount} rs
                </h3>
                <h3>
                    <span className='font-bold text-orange-600'>Net Total : </span>  
                    {order.net_amount} rs
                </h3>
            </div>

        </DashboardLayout>
    );
}

export default Show;
