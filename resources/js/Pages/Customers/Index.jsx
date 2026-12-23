import React, { useEffect, useRef, useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput } from 'flowbite-react';
import { FaSearch } from 'react-icons/fa';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import Icons from '@/Components/UI/Icons';
import CustomerFormModal from '@/Components/Modal/CustomerFormModal';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const BalanceCell = ({ value }) => {
    const n = Number(value) || 0;
    if (n > 0) return <span className="font-semibold text-red-600 dark:text-red-400">{formatCurrency(n)} due</span>;
    if (n < 0) return <span className="font-semibold text-green-600 dark:text-green-400">{formatCurrency(-n)} advance</span>;
    return <span className="text-slate-400">Settled</span>;
};

function Index({ customers, filters = {}, isWholesale = false }) {
    const [search, setSearch] = useState(filters.search || '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const firstRender = useRef(true);

    // Server-side search, debounced.
    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const t = setTimeout(() => {
            router.get(route('customers.index'), search ? { search } : {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);
        return () => clearTimeout(t);
    }, [search]);

    const openAdd = () => {
        setEditing(null);
        setModalOpen(true);
    };

    const openEdit = (c) => {
        setEditing(c);
        setModalOpen(true);
    };

    const onPageChange = (page) => {
        router.get(route('customers.index'), { ...(search ? { search } : {}), page }, { preserveState: true, preserveScroll: true });
    };

    const rows = customers.data || [];

    return (
        <DashboardLayout head="Customers">
            <CustomerFormModal show={modalOpen} onClose={() => setModalOpen(false)} customer={editing} isWholesale={isWholesale} />

            <CardContainer className="w-full">
                <div className="flex items-center justify-between w-full mt-4 mb-4">
                    <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">Customers</h1>
                    <AddButton onClick={openAdd}>Add Customer</AddButton>
                </div>

                <div className="w-full mb-4">
                    <TextInput
                        id="search"
                        type="text"
                        icon={FaSearch}
                        placeholder="Search name, phone, GSTIN or licence no..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full md:w-1/3"
                    />
                </div>

                {rows.length === 0 ? (
                    <div className="text-center py-10 text-slate-400">
                        {filters.search ? 'No customers match your search.' : 'No customers yet. Add your first customer to start billing them.'}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table hoverable className="w-full">
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Name</TableHeadCell>
                                    <TableHeadCell>Phone</TableHeadCell>
                                    <TableHeadCell>GSTIN / Licence</TableHeadCell>
                                    <TableHeadCell className="text-right">Bills</TableHeadCell>
                                    <TableHeadCell>Last Purchase</TableHeadCell>
                                    <TableHeadCell className="text-right">Balance</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Actions</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {rows.map((c) => (
                                    <TableRow key={c.id}>
                                        <TableCell className="py-3 font-semibold text-slate-800 dark:text-white">
                                            <Link href={route('customers.show', c.id)} className="hover:underline text-blue-600 dark:text-blue-400">
                                                {c.name}
                                            </Link>
                                        </TableCell>
                                        <TableCell className="py-3 font-mono text-sm">{c.phone || '—'}</TableCell>
                                        <TableCell className="py-3 text-xs font-mono">
                                            <div>{c.gst_number || '—'}</div>
                                            {c.dl_number && <div className="text-slate-400">DL: {c.dl_number}</div>}
                                        </TableCell>
                                        <TableCell className="py-3 text-right font-mono">{c.orders_count}</TableCell>
                                        <TableCell className="py-3 text-sm">{formatDate(c.orders_max_created_at)}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">
                                            <BalanceCell value={c.current_balance} />
                                        </TableCell>
                                        <TableCell className="whitespace-nowrap py-3 space-x-3">
                                            <Link href={route('customers.show', c.id)} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">
                                                History
                                            </Link>
                                            <button onClick={() => openEdit(c)} title="Edit customer">
                                                <Icons name="edit" className="text-blue-500 hover:text-blue-700 cursor-pointer" />
                                            </button>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {customers.last_page > 1 && (
                    <div className="flex justify-center mt-4">
                        <Pagination currentPage={customers.current_page} totalPages={customers.last_page} onPageChange={onPageChange} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
