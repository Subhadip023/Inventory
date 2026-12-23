import React, { useState } from 'react';
import { Link } from '@inertiajs/react';
import { Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { MdArrowBack } from 'react-icons/md';
import { HiDocumentText, HiPencil } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import ReasonModal from '@/Components/Modal/ReasonModal';
import { NeededBy, RequestStatus } from './parts';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const Show = ({ request, isOpen, today }) => {
    const [cancelling, setCancelling] = useState(false);
    const started = request.status === 'partial';

    return (
        <DashboardLayout head={`Phone order ${request.number}`}>
            <ReasonModal
                show={cancelling}
                onClose={() => setCancelling(false)}
                url={route('order-book.cancel', request.id)}
                title={`${started ? 'Cancel the rest of' : 'Cancel'} phone order ${request.number}`}
                placeholder="e.g. Bought it elsewhere"
                confirmText={started ? 'Cancel the rest' : 'Cancel phone order'}
                keepText="Keep it"
            >
                {started ? 'Bills already made stay as they are. What is still waiting comes off your buying list.' : 'It comes off your buying list. No stock or money changes.'}
            </ReasonModal>

            <CardContainer className="w-full">
                <div className="mb-6 mt-4 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('order-book.index')} title="Back to order book"><MdArrowBack className="text-2xl text-slate-700 hover:scale-110 dark:text-slate-200" /></Link>
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Phone order {request.number}</h1>
                            <div className="text-sm text-slate-500 dark:text-slate-400">
                                <Link href={route('customers.show', request.customer.id)} className="text-blue-600 hover:underline dark:text-blue-400">{request.customer.name}</Link>
                                {request.customer.phone && <> · <a href={`tel:${request.customer.phone}`} className="hover:underline">{request.customer.phone}</a></>}
                                {' · '}taken {formatDate(request.created_at)}{request.created_by && ` by ${request.created_by.name}`}
                            </div>
                        </div>
                        <RequestStatus status={request.status} />
                    </div>
                    {isOpen && (
                        <div className="flex flex-wrap gap-2">
                            <Button as={Link} color="green" href={route('orders.create', { request: request.id })}><HiDocumentText className="mr-2 h-5 w-5" /> Make bill</Button>
                            <Button as={Link} color="light" href={route('order-book.edit', request.id)}><HiPencil className="mr-2 h-5 w-5" /> Change</Button>
                            <Button color="red" outline onClick={() => setCancelling(true)}>{started ? 'Cancel the rest' : 'Cancel'}</Button>
                        </div>
                    )}
                </div>

                <div className="mb-4 space-y-1 text-sm text-slate-700 dark:text-slate-200">
                    <div>Needed by: <NeededBy date={request.needed_by} today={today} open={isOpen} /></div>
                    {request.note && <div>Note: {request.note}</div>}
                    {request.cancel_reason && <div className="text-red-600 dark:text-red-400">Cancelled: {request.cancel_reason}</div>}
                </div>

                <div className="overflow-x-auto">
                    <Table>
                        <TableHead>
                            <TableRow>
                                <TableHeadCell>Medicine</TableHeadCell>
                                <TableHeadCell className="text-right">Asked</TableHeadCell>
                                <TableHeadCell className="text-right">Supplied</TableHeadCell>
                                <TableHeadCell className="text-right">Waiting</TableHeadCell>
                                {isOpen && <TableHeadCell className="text-right">In stock</TableHeadCell>}
                                <TableHeadCell className="text-right">Promised</TableHeadCell>
                            </TableRow>
                        </TableHead>
                        <TableBody className="divide-y">
                            {request.items.map((i) => (
                                <TableRow key={i.id}>
                                    <TableCell className="py-3 font-semibold text-slate-800 dark:text-white">
                                        {i.name}
                                        {!i.universal_product_id && isOpen && <div className="text-xs font-normal text-amber-600 dark:text-amber-400">Not in the medicine list. To bill it, press Change and choose it once it is listed.</div>}
                                    </TableCell>
                                    <TableCell className="py-3 text-right font-mono">{i.quantity}</TableCell>
                                    <TableCell className="py-3 text-right font-mono">{i.supplied_quantity}</TableCell>
                                    <TableCell className={`py-3 text-right font-mono font-semibold ${i.left > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-green-600 dark:text-green-400'}`}>{i.left}</TableCell>
                                    {isOpen && <TableCell className={`py-3 text-right font-mono ${i.stock < i.left ? 'text-red-600 dark:text-red-400' : ''}`}>{i.stock}</TableCell>}
                                    <TableCell className="py-3 text-right font-mono">{i.promised_price ? formatCurrency(i.promised_price) : '—'}</TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>

                {request.orders.length > 0 && (
                    <>
                        <h2 className="mb-2 mt-6 text-lg font-bold text-slate-800 dark:text-white">Bills made for it</h2>
                        <ul className="space-y-1 text-sm">
                            {request.orders.map((o) => (
                                <li key={o.id} className={o.cancelled_at ? 'text-slate-400' : 'text-slate-700 dark:text-slate-200'}>
                                    <Link href={route('orders.show', o.id)} className="text-blue-600 hover:underline dark:text-blue-400">Bill {o.bill_no}</Link>
                                    {' · '}{formatDate(o.created_at)} · {formatCurrency(o.net_amount)}{o.cancelled_at && ' · cancelled'}
                                </li>
                            ))}
                        </ul>
                    </>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Show;
