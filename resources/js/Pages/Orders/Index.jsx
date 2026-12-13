import DashboardLayout from '@/Layouts/DashboardLayout';
import React, { useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, Checkbox } from "flowbite-react";
import { Link } from '@inertiajs/react';
import timeAgo from '@/utils/timeAgo';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import Icons from '@/Components/UI/Icons';
import { HiPrinter } from 'react-icons/hi';
const MAX_PRINT = 50;

const Index = ({ allOrder }) => {
    // Bills ticked for printing together.
    const [selected, setSelected] = useState([]);
    const allIds = allOrder.map((o) => o.id);
    const allTicked = allIds.length > 0 && selected.length === allIds.length;
    const toggle = (id) =>
        setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const toggleAll = () => setSelected(allTicked ? [] : allIds);
    const tooMany = selected.length > MAX_PRINT;

    return (
        <DashboardLayout>
          <div>
            <h2 className="text-2xl font-semibold my-4 mx-10">All Order</h2>
          </div>
          <div className='my-5 mx-10 flex items-center justify-end gap-3'>
            {selected.length > 0 && (
              <>
                <button type="button" onClick={() => setSelected([])} className="text-sm text-gray-500 hover:underline">
                  Clear
                </button>
                {tooMany && <span className="text-sm text-red-600">Up to {MAX_PRINT} bills at a time</span>}
                <Link
                  href={route('orders.invoices', { ids: selected.join(',') })}
                  disabled={tooMany}
                  as="button"
                  className="flex items-center gap-2 rounded-lg bg-slate-700 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 disabled:opacity-50"
                >
                  <HiPrinter className="h-5 w-5" /> Print {selected.length} bill{selected.length === 1 ? '' : 's'}
                </Link>
              </>
            )}
            <AddButton href={route('orders.create')}>Add</AddButton>
          </div>
          <CardContainer>
            <Table hoverable>
                       <TableHead>
                         <TableRow>
                           <TableHeadCell className="w-4">
                             <Checkbox checked={allTicked} onChange={toggleAll} title="Select all bills" />
                           </TableHeadCell>
                           <TableHeadCell>Counter Employee</TableHeadCell>
                           <TableHeadCell>Coustomer Name</TableHeadCell>
                           <TableHeadCell>Time</TableHeadCell>
                           <TableHeadCell>Status</TableHeadCell>
                           <TableHeadCell>Total</TableHeadCell>
                           <TableHeadCell>GST</TableHeadCell>
                           <TableHeadCell>Discount</TableHeadCell>
                           <TableHeadCell>Net Amount</TableHeadCell>
                           <TableHeadCell>
                             <span className="sr-only">Edit</span>
                           </TableHeadCell>
                         </TableRow>
                       </TableHead>
                       <TableBody className="divide-y">
                         {allOrder.map((order) => (
                           <TableRow key={order.id} className={selected.includes(order.id) ? 'bg-blue-50 dark:bg-gray-700' : ''}>
                             <TableCell className="py-4">
                               <Checkbox checked={selected.includes(order.id)} onChange={() => toggle(order.id)} title="Select to print" />
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-gray-900">{order.created_by.name}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-md text-gray-900">{order.customer
                                 ? <Link href={route('customers.show', order.customer.id)} className="text-blue-600 hover:underline">{order.customer.name}</Link>
                                 : "Guest"}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className={`text-sm ${timeAgo(order.created_at).isToday ? "text-green-500" : "text-blue-500"} `}>
                                 { timeAgo(order.created_at).time }
                                                                </div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-gray-900">{order.status}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-gray-900">{order.grand_total}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-red-500">{order.tax_amount}{order.prices_include_tax ? ' (incl.)' : ''}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-blue-500">{order.discount_amount} {order.discount > 0 && (`(${order.discount}%)`)}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="text-sm text-green-500">{order.net_amount}</div>
                             </TableCell>
                             <TableCell className="whitespace-nowrap py-4">
                               <div className="flex gap-x-2">
                                <div className='text-green-400 '><Link href={route('orders.show',order.id)}><Icons name="view" /></Link></div>
                                <div><Link href={route('orders.invoice', order.id)} title="Print invoice"><HiPrinter className="text-xl text-slate-600 hover:text-slate-900" /></Link></div>
                                <div><Icons name="delete" /></div>
                               </div>
                             </TableCell>
                         
                             
                           </TableRow>
                         ))}
                     
                       </TableBody>
                       </Table>
          </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
