import React from 'react';
import { Link } from '@inertiajs/react';
import { Badge, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';
import { round2 } from '@/utils/billing';

/** Paid, part paid, unpaid or cancelled, from what the supplier's payments cover. */
export const PurchaseStatus = ({ purchase, paid }) => {
    const due = round2(Number(purchase.net_amount) - Number(paid));
    const [color, text] = purchase.cancelled_at ? ['gray', 'Cancelled'] : due <= 0 ? ['success', 'Paid'] : Number(paid) > 0 ? ['warning', 'Part paid'] : ['failure', 'Unpaid'];
    return <Badge color={color} className="w-fit">{text}</Badge>;
};

/** Purchase bills with what is still owed on each. */
const PurchaseTable = ({ purchases, showSupplier = false }) => (
    <div className="overflow-x-auto">
        <Table hoverable>
            <TableHead>
                <TableRow>
                    <TableHeadCell>Bill no.</TableHeadCell>
                    <TableHeadCell>Date</TableHeadCell>
                    {showSupplier && <TableHeadCell>Supplier</TableHeadCell>}
                    <TableHeadCell className="text-right">GST</TableHeadCell>
                    <TableHeadCell className="text-right">Total</TableHeadCell>
                    <TableHeadCell className="text-right">You owe</TableHeadCell>
                    <TableHeadCell>Status</TableHeadCell>
                </TableRow>
            </TableHead>
            <TableBody className="divide-y">
                {purchases.map((p) => {
                    const due = p.cancelled_at ? 0 : round2(Number(p.net_amount) - Number(p.paid));
                    return (
                        <TableRow key={p.id} className={p.cancelled_at ? 'opacity-60' : ''}>
                            <TableCell className="whitespace-nowrap py-3 font-mono">
                                <Link href={route('purchases.show', p.id)} className="text-blue-600 hover:underline dark:text-blue-400">{p.bill_no}</Link>
                            </TableCell>
                            <TableCell className="whitespace-nowrap py-3 text-sm">{formatDate(p.bill_date)}</TableCell>
                            {showSupplier && (
                                <TableCell className="py-3">
                                    <Link href={route('suppliers.show', p.supplier.id)} className="hover:underline">{p.supplier.name}</Link>
                                </TableCell>
                            )}
                            <TableCell className="py-3 text-right font-mono">{formatCurrency(p.tax_amount)}</TableCell>
                            <TableCell className={`py-3 text-right font-mono font-semibold ${p.cancelled_at ? 'line-through' : ''}`}>{formatCurrency(p.net_amount)}</TableCell>
                            <TableCell className={`py-3 text-right font-mono ${due > 0 ? 'font-semibold text-red-600 dark:text-red-400' : 'text-slate-400'}`}>{formatCurrency(due)}</TableCell>
                            <TableCell className="py-3"><PurchaseStatus purchase={p} paid={p.paid} /></TableCell>
                        </TableRow>
                    );
                })}
            </TableBody>
        </Table>
    </div>
);

export default PurchaseTable;
