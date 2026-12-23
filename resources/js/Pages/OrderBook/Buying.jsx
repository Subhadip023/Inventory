import React from 'react';
import { Link } from '@inertiajs/react';
import { Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { MdArrowBack } from 'react-icons/md';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import { NeededBy } from './parts';

/** What open phone orders need beyond the stock (OrderBookService::buyingList). */
const Buying = ({ items, today, canEnterBills = false }) => {
    const toBuy = items.filter((i) => i.buy > 0);
    const covered = items.filter((i) => i.buy === 0);

    return (
        <DashboardLayout head="Buying list">
            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div className="flex items-center gap-x-3">
                        <Link href={route('order-book.index')} title="Back to order book"><MdArrowBack className="text-2xl text-slate-700 hover:scale-110 dark:text-slate-200" /></Link>
                        <div>
                            <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Buying list</h1>
                            <p className="text-sm text-slate-500 dark:text-slate-400">What all waiting phone orders need, less what you can sell from stock.</p>
                        </div>
                    </div>
                    {canEnterBills && <Button as={Link} color="blue" href={route('purchases.create')}>Enter purchase bill</Button>}
                </div>

                {toBuy.length === 0 ? (
                    <div className="py-10 text-center text-slate-400">Nothing to buy: your stock covers every phone order.</div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Medicine</TableHeadCell>
                                    <TableHeadCell className="text-right">Buy</TableHeadCell>
                                    <TableHeadCell className="text-right">Needed</TableHeadCell>
                                    <TableHeadCell className="text-right">In stock</TableHeadCell>
                                    <TableHeadCell>First needed</TableHeadCell>
                                    <TableHeadCell>For</TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {toBuy.map((i) => (
                                    <TableRow key={`${i.name}-${i.manufacturer}`}>
                                        <TableCell className="py-3">
                                            <div className="font-semibold text-slate-800 dark:text-white">{i.name}</div>
                                            <div className={`text-xs ${i.in_catalogue ? '' : 'text-amber-600 dark:text-amber-400'}`}>{i.in_catalogue ? i.manufacturer : 'Not in the medicine list'}</div>
                                        </TableCell>
                                        <TableCell className="py-3 text-right font-mono text-lg font-bold text-red-600 dark:text-red-400">{i.buy}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">{i.needed}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">{i.stock}</TableCell>
                                        <TableCell className="whitespace-nowrap py-3 text-sm"><NeededBy date={i.needed_by} today={today} /></TableCell>
                                        <TableCell className="py-3 text-sm">
                                            {i.for.map((f, n) => (
                                                <div key={n}><Link href={route('order-book.show', f.request_id)} className="text-blue-600 hover:underline dark:text-blue-400">{f.customer}</Link> × {f.left}</div>
                                            ))}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {covered.length > 0 && (
                    <p className="mt-4 text-sm text-slate-600 dark:text-slate-300">
                        <span className="font-semibold text-green-600 dark:text-green-400">Enough in stock:</span> {covered.map((i) => `${i.name} (${i.needed} of ${i.stock})`).join(', ')}
                    </p>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Buying;
