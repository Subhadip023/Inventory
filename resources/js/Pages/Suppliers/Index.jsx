import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import SupplierFormModal from '@/Components/Modal/SupplierFormModal';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const Balance = ({ value }) => {
    if (value > 0) return <span className="font-semibold text-red-600 dark:text-red-400">{formatCurrency(value)} to pay</span>;
    if (value < 0) return <span className="font-semibold text-green-600 dark:text-green-400">{formatCurrency(-value)} advance</span>;
    return <span className="text-slate-400">Settled</span>;
};

const Index = ({ suppliers, filters = {}, isWholesale = false }) => {
    const [search, setSearch] = useState(filters.search || '');
    const [adding, setAdding] = useState(false);
    const firstRender = useRef(true);
    const load = (params) => router.get(route('suppliers.index'), { ...(search && { search }), ...params }, { preserveState: true, preserveScroll: true, replace: true });

    // Server-side search, debounced.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return undefined;
        }
        const t = setTimeout(() => load({}), 300);
        return () => clearTimeout(t);
    }, [search]);

    return (
        <DashboardLayout head="Suppliers">
            <SupplierFormModal show={adding} onClose={() => setAdding(false)} isWholesale={isWholesale} />
            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex w-full items-center justify-between">
                    <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Suppliers</h1>
                    <AddButton onClick={() => setAdding(true)}>Add Supplier</AddButton>
                </div>
                <TextInput id="search" icon={FaSearch} placeholder="Search name, phone, GSTIN or licence no..." value={search} onChange={(e) => setSearch(e.target.value)} className="mb-4 w-full md:w-1/3" />

                {suppliers.data.length === 0 ? (
                    <div className="py-10 text-center text-slate-400">{filters.search ? 'No suppliers match your search.' : 'No suppliers yet. Add the companies and stockists you buy from.'}</div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Name</TableHeadCell>
                                    <TableHeadCell>Phone</TableHeadCell>
                                    <TableHeadCell>GSTIN / Licence</TableHeadCell>
                                    <TableHeadCell className="text-right">Bills</TableHeadCell>
                                    <TableHeadCell>Last bill</TableHeadCell>
                                    <TableHeadCell className="text-right">Balance</TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {suppliers.data.map((s) => (
                                    <TableRow key={s.id}>
                                        <TableCell className="py-3 font-semibold">
                                            <Link href={route('suppliers.show', s.id)} className="text-blue-600 hover:underline dark:text-blue-400">{s.name}</Link>
                                        </TableCell>
                                        <TableCell className="py-3 font-mono text-sm">{s.phone || '—'}</TableCell>
                                        <TableCell className="py-3 font-mono text-xs">
                                            <div>{s.gst_number || '—'}</div>
                                            {s.dl_number && <div className="text-slate-400">DL: {s.dl_number}</div>}
                                        </TableCell>
                                        <TableCell className="py-3 text-right font-mono">{s.purchases_count}</TableCell>
                                        <TableCell className="py-3 text-sm">{formatDate(s.purchases_max_bill_date)}</TableCell>
                                        <TableCell className="py-3 text-right font-mono"><Balance value={s.balance} /></TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}
                {suppliers.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={suppliers.current_page} totalPages={suppliers.last_page} onPageChange={(page) => load({ page })} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Index;
