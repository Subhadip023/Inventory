import DashboardLayout from '@/Layouts/DashboardLayout';
import React, { useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, Checkbox } from "flowbite-react";
import { Link } from '@inertiajs/react';
import timeAgo from '@/utils/timeAgo';
import { formatCurrency } from '@/utils/formatCurrency';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import Icons from '@/Components/UI/Icons';
import ProfitAmount from '@/Components/UI/ProfitAmount';
import { HiPrinter } from 'react-icons/hi';

const MAX_PRINT = 50;
/** Columns left out on phones and tablets; the bill's own page has them. */
const WIDE = 'hidden lg:table-cell';

const Index = ({ allOrder, profits = null, profitPeriods = null }) => {
    // Bills ticked for printing together.
    const [selected, setSelected] = useState([]);
    const allIds = allOrder.map((o) => o.id);
    const allTicked = allIds.length > 0 && selected.length === allIds.length;
    const toggle = (id) =>
        setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const toggleAll = () => setSelected(allTicked ? [] : allIds);
    const tooMany = selected.length > MAX_PRINT;

    return (
        <DashboardLayout head="Orders">
          <div className='flex min-h-10 flex-wrap items-center justify-end gap-3'>
            <h1 className="mr-auto text-2xl font-bold text-mainColor sm:text-3xl">Orders</h1>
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
            <AddButton href={route('orders.create')}>New Bill</AddButton>
          </div>
          {profitPeriods && (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              {[['today', 'Profit today'], ['month', 'Profit this month']].map(([key, label]) => {
                const p = profitPeriods[key];
                return (
                  <div key={key} className="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
                    <div className="text-sm text-slate-500 dark:text-slate-400">{label}</div>
                    <div className={`font-mono text-2xl font-bold ${p.profit < 0 ? 'text-red-600' : 'text-green-600'}`}>{formatCurrency(p.profit)}</div>
                    <div className="text-xs text-slate-500 dark:text-slate-400">
                      {p.bills} bill{p.bills === 1 ? '' : 's'} · sales without GST {formatCurrency(p.sales)}
                      {p.margin !== null && ` · ${p.margin}%`}
                      {p.estimated && ' · part estimated'}
                    </div>
                    {p.left_out > 0 && <div className="text-xs text-amber-600">{p.left_out} bill{p.left_out === 1 ? '' : 's'} left out: cost missing</div>}
                  </div>
                );
              })}
            </div>
          )}
          <CardContainer>
            <Table hoverable>
              <TableHead>
                <TableRow>
                  <TableHeadCell className="w-4">
                    <Checkbox checked={allTicked} onChange={toggleAll} title="Select all bills" aria-label="Select all bills" />
                  </TableHeadCell>
                  <TableHeadCell>Bill</TableHeadCell>
                  <TableHeadCell>Customer</TableHeadCell>
                  <TableHeadCell className="hidden xl:table-cell">Counter Employee</TableHeadCell>
                  <TableHeadCell className="hidden xl:table-cell">Status</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>Total</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>GST</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>Discount</TableHeadCell>
                  <TableHeadCell className="text-right">Net Amount</TableHeadCell>
                  {profits && <TableHeadCell className={`${WIDE} text-right`}>Profit</TableHeadCell>}
                  <TableHeadCell>
                    <span className="sr-only">Actions</span>
                  </TableHeadCell>
                </TableRow>
              </TableHead>
              <TableBody className="divide-y">
                {allOrder.map((order) => {
                  const when = timeAgo(order.created_at);
                  return (
                    <TableRow key={order.id} className={`${selected.includes(order.id) ? 'bg-blue-50 dark:bg-gray-700' : ''} ${order.cancelled_at ? 'opacity-60' : ''}`}>
                      <TableCell>
                        <Checkbox checked={selected.includes(order.id)} onChange={() => toggle(order.id)} title="Select to print" aria-label={`Select bill #${order.id}`} />
                      </TableCell>
                      <TableCell className="whitespace-nowrap">
                        <Link href={route('orders.show', order.id)} className="font-semibold text-blue-600 hover:underline">#{order.id}</Link>
                        <div className={`text-xs ${when.isToday ? 'text-green-600' : ''}`}>{when.time}</div>
                        {order.cancelled_at && <div className="text-xs font-semibold text-red-600">Cancelled</div>}
                      </TableCell>
                      <TableCell>
                        {order.customer
                          ? <Link href={route('customers.show', order.customer.id)} className="text-blue-600 hover:underline">{order.customer.name}</Link>
                          : 'Guest'}
                      </TableCell>
                      <TableCell className="hidden xl:table-cell">{order.created_by?.name ?? 'Removed user'}</TableCell>
                      <TableCell className="hidden xl:table-cell">{order.status}</TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>{formatCurrency(order.grand_total)}</TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>
                        {formatCurrency(order.tax_amount)}{order.prices_include_tax ? <div className="text-xs">incl.</div> : null}
                      </TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>
                        {formatCurrency(order.discount_amount)}{order.discount > 0 && <div className="text-xs">{Number(order.discount)}%</div>}
                      </TableCell>
                      <TableCell className="text-right font-mono font-semibold text-slate-800 dark:text-white">
                        <span className={order.cancelled_at ? 'line-through' : ''}>{formatCurrency(order.net_amount)}</span>
                        {/* On a phone the profit sits here instead of in its own column. */}
                        {profits && !order.cancelled_at && <div className="mt-1 text-xs lg:hidden"><span className="font-sans font-normal">Profit </span><ProfitAmount figures={profits[order.id]} /></div>}
                      </TableCell>
                      {profits && <TableCell className={`${WIDE} text-right`}>{order.cancelled_at ? '—' : <ProfitAmount figures={profits[order.id]} />}</TableCell>}
                      <TableCell>
                        <div className="flex justify-end gap-x-2">
                          <Link href={route('orders.show', order.id)} title="View bill" className="text-green-500"><Icons name="view" /></Link>
                          <Link href={route('orders.invoice', order.id)} title="Print invoice"><HiPrinter className="text-xl text-slate-600 hover:text-slate-900 dark:text-slate-300" /></Link>
                        </div>
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
            {allOrder.length === 0 && <div className="py-10 text-center text-slate-400">No bills yet.</div>}
          </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
