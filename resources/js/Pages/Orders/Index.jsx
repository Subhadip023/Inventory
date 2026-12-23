import DashboardLayout from '@/Layouts/DashboardLayout';
import React, { useEffect, useState } from 'react';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, Badge, Checkbox, Pagination } from "flowbite-react";
import { Link, router } from '@inertiajs/react';
import timeAgo from '@/utils/timeAgo';
import { formatCurrency } from '@/utils/formatCurrency';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import Icons from '@/Components/UI/Icons';
import ProfitAmount from '@/Components/UI/ProfitAmount';
import { HiPrinter } from 'react-icons/hi';
import OrderFilterBar from '@/Pages/Orders/OrderFilterBar';

const MAX_PRINT = 50;
/** Columns left out on phones and tablets; the bill's own page has them. */
const WIDE = 'hidden lg:table-cell';

/** Without any filter the server shows today's bills, so "every bill" has to be asked for. */
const load = ({ page, ...filters }) => visit({ ...(Object.keys(filters).length ? filters : { all: 1 }), ...(page && { page }) });
const visit = (params) => router.get(route('orders.index'), params, { preserveState: true, preserveScroll: true, replace: true });

const Card = ({ label, value, tone = 'text-slate-800 dark:text-white', children }) => (
    <div className="rounded-lg bg-white p-4 shadow dark:bg-gray-800">
        <div className="text-sm text-slate-500 dark:text-slate-400">{label}</div>
        <div className={`font-mono text-2xl font-bold ${tone}`}>{value}</div>
        <div className="text-xs text-slate-500 dark:text-slate-400">{children}</div>
    </div>
);

/** Totals from BillProfitService::summary. */
const ProfitCard = ({ label, figures: p }) => (
    <Card label={label} value={formatCurrency(p.profit)} tone={p.profit < 0 ? 'text-red-600 dark:text-red-400' : 'text-green-600 dark:text-green-400'}>
        {p.bills} bill{p.bills === 1 ? '' : 's'} · sales without GST {formatCurrency(p.sales)}
        {p.margin !== null && ` · ${p.margin}%`}
        {p.estimated && ' · part estimated'}
        {p.left_out > 0 && <div className="text-amber-600 dark:text-amber-400">{p.left_out} bill{p.left_out === 1 ? '' : 's'} left out: cost missing</div>}
    </Card>
);

const PAYMENT = { paid: ['Paid', 'success'], partial: ['Part paid', 'warning'], unpaid: ['Unpaid', 'failure'] };

const PaymentBadge = ({ order }) => {
    const [label, color] = order.cancelled_at ? ['Cancelled', 'gray']
        : Number(order.returned_amount) > 0 && Number(order.returned_amount) >= Number(order.net_amount) ? ['Returned', 'gray']
        : PAYMENT[order.payment_status] ?? [order.payment_status, 'gray'];
    return <Badge color={color} className="w-fit whitespace-nowrap">{label}</Badge>;
};

const Index = ({ orders, filters = {}, isDefaultView = false, presets = {}, staff = [], summary = null, profits = null, filteredProfit = null, profitPeriods = null }) => {
    const rows = orders.data;
    const filtering = Object.keys(filters).length > 0;
    // Bills ticked for printing together.
    const [selected, setSelected] = useState([]);
    const allIds = rows.map((o) => o.id);
    const allTicked = allIds.length > 0 && selected.length === allIds.length;
    const toggle = (id) =>
        setSelected((s) => (s.includes(id) ? s.filter((x) => x !== id) : [...s, id]));
    const toggleAll = () => setSelected(allTicked ? [] : allIds);
    // Never print a tick the user can no longer see.
    const idsKey = allIds.join();
    useEffect(() => setSelected([]), [idsKey]);
    const tooMany = selected.length > MAX_PRINT;

    return (
        <DashboardLayout head="Orders">
          <div className='flex min-h-10 flex-wrap items-center justify-end gap-3'>
            <h1 className="mr-auto text-2xl font-bold text-mainColor sm:text-3xl">Orders</h1>
            {selected.length > 0 && (
              <>
                <button type="button" onClick={() => setSelected([])} className="text-sm text-gray-500 dark:text-gray-400 hover:underline">
                  Clear
                </button>
                {tooMany && <span className="text-sm text-red-600 dark:text-red-400">Up to {MAX_PRINT} bills at a time</span>}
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
          <OrderFilterBar filters={filters} presets={presets} staff={staff} isDefaultView={isDefaultView} onChange={load} onReset={() => visit({})} />
          {profitPeriods && (
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
              <ProfitCard label="Profit today" figures={profitPeriods.today} />
              <ProfitCard label="Profit this month" figures={profitPeriods.month} />
            </div>
          )}
          {summary && (
            <div className={`grid grid-cols-1 gap-4 ${filteredProfit ? 'sm:grid-cols-3' : 'sm:grid-cols-2'}`}>
              <Card label={summary.returned > 0 ? 'Bills found, less returns' : 'Bills found'} value={formatCurrency(summary.amount - summary.returned)}>
                {summary.bills} bill{summary.bills === 1 ? '' : 's'}{summary.cancelled > 0 && ` · ${summary.cancelled} cancelled, not counted`}
                {summary.returned > 0 && ` · ${formatCurrency(summary.amount)} billed − ${formatCurrency(summary.returned)} returned`}
              </Card>
              <Card label="Still due" value={formatCurrency(summary.due)} tone={summary.due > 0 ? 'text-red-600 dark:text-red-400' : undefined}>On these bills</Card>
              {filteredProfit && <ProfitCard label="Profit" figures={filteredProfit} />}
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
                  <TableHeadCell className="hidden xl:table-cell">Payment</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>Total</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>GST</TableHeadCell>
                  <TableHeadCell className={`${WIDE} text-right`}>Discount</TableHeadCell>
                  <TableHeadCell className="text-right">Net Amount</TableHeadCell>
                  {profits && <TableHeadCell className={`${WIDE} text-right`}>Profit</TableHeadCell>}
                  {/* On a phone the bill number opens the bill, which has Print. */}
                  <TableHeadCell className="hidden sm:table-cell">
                    <span className="sr-only">Actions</span>
                  </TableHeadCell>
                </TableRow>
              </TableHead>
              <TableBody className="divide-y">
                {rows.map((order) => {
                  const when = timeAgo(order.created_at);
                  return (
                    <TableRow key={order.id} className={`${selected.includes(order.id) ? 'bg-blue-50 dark:bg-gray-700' : ''} ${order.cancelled_at ? 'opacity-60' : ''}`}>
                      <TableCell>
                        <Checkbox checked={selected.includes(order.id)} onChange={() => toggle(order.id)} title="Select to print" aria-label={`Select bill ${order.bill_no}`} />
                      </TableCell>
                      <TableCell className="whitespace-nowrap">
                        <Link href={route('orders.show', order.id)} className="font-semibold text-blue-600 dark:text-blue-400 hover:underline">{order.bill_no}</Link>
                        <div className={`text-xs ${when.isToday ? 'text-green-600 dark:text-green-400' : ''}`}>{when.time}</div>
                        {(order.cancelled_at || order.payment_status !== 'paid') && <div className="mt-1 xl:hidden"><PaymentBadge order={order} /></div>}
                      </TableCell>
                      <TableCell>
                        {order.customer
                          ? <Link href={route('customers.show', order.customer.id)} className="text-blue-600 dark:text-blue-400 hover:underline">{order.customer.name}</Link>
                          : 'Guest'}
                      </TableCell>
                      <TableCell className="hidden xl:table-cell">{order.created_by?.name ?? 'Removed user'}</TableCell>
                      <TableCell className="hidden xl:table-cell"><PaymentBadge order={order} /></TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>{formatCurrency(order.grand_total)}</TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>
                        {formatCurrency(order.tax_amount)}{order.prices_include_tax ? <div className="text-xs">incl.</div> : null}
                      </TableCell>
                      <TableCell className={`${WIDE} text-right font-mono`}>
                        {formatCurrency(order.discount_amount)}{order.discount > 0 && <div className="text-xs">{Number(order.discount)}%</div>}
                      </TableCell>
                      <TableCell className="text-right font-mono font-semibold text-slate-800 dark:text-white">
                        <span className={order.cancelled_at ? 'line-through' : ''}>{formatCurrency(order.net_amount)}</span>
                        {Number(order.returned_amount) > 0 && <div className="text-xs font-normal text-amber-600 dark:text-amber-400"><span className="font-sans">Returned</span> {formatCurrency(order.returned_amount)}</div>}
                        {/* On a phone the profit sits here instead of in its own column. */}
                        {profits && !order.cancelled_at && <div className="mt-1 text-xs lg:hidden"><span className="font-sans font-normal">Profit </span><ProfitAmount figures={profits[order.id]} /></div>}
                      </TableCell>
                      {profits && <TableCell className={`${WIDE} text-right`}>{order.cancelled_at ? '—' : <ProfitAmount figures={profits[order.id]} />}</TableCell>}
                      <TableCell className="hidden sm:table-cell">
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
            {rows.length === 0 && <div className="py-10 text-center text-slate-400">
              {isDefaultView ? 'No bills today yet.' : filtering ? 'No bills match these filters.' : 'No bills yet.'}
              {(filters.from || filters.to) && (
                <button type="button" className="ml-2 text-blue-600 dark:text-blue-400 hover:underline" onClick={() => { const { from, to, ...rest } = filters; load(rest); }}>Look in all dates</button>
              )}
            </div>}
            {orders.last_page > 1 && (
              <div className="mt-4 flex justify-center overflow-x-auto">
                <Pagination currentPage={orders.current_page} totalPages={orders.last_page} onPageChange={(page) => load({ ...filters, page })} />
              </div>
            )}
          </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
