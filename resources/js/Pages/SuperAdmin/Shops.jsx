import React, { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Badge, Button, Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput } from 'flowbite-react';
import { HiSearch } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import { formatCurrency, formatDate } from '@/utils/formatCurrency';

const tabs = [
    { key: null, label: 'All', count: 'all' },
    { key: 'active', label: 'Active', count: 'active' },
    { key: 'inactive', label: 'Suspended', count: 'inactive' },
];

const Shops = ({ shops, filters = {}, counts }) => {
    const [search, setSearch] = useState(filters.search || '');
    const [changing, setChanging] = useState(null);
    const firstRender = useRef(true);

    const query = (extra = {}) => {
        const q = { ...(search ? { search } : {}), ...(filters.status ? { status: filters.status } : {}), ...extra };
        Object.keys(q).forEach((k) => (q[k] === null || q[k] === '') && delete q[k]);
        return q;
    };

    const visit = (params) =>
        router.get(route('superadmin.shops.index'), params, { preserveState: true, preserveScroll: true, replace: true });

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const t = setTimeout(() => visit(query()), 300);
        return () => clearTimeout(t);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [search]);

    const suspending = changing?.status === 'active';

    const confirmChange = () => {
        router.patch(
            route('superadmin.shops.status', changing.id),
            { status: suspending ? 'inactive' : 'active' },
            { preserveScroll: true, onFinish: () => setChanging(null) }
        );
    };

    const rows = shops.data || [];

    return (
        <DashboardLayout head="Shops">
            <ConfirmModal
                open={Boolean(changing)}
                title={suspending ? 'Suspend shop' : 'Reactivate shop'}
                message={
                    suspending
                        ? `Suspend ${changing?.name}? Its owner and staff will be signed out of the shop and cannot open it until you reactivate it. No data is deleted.`
                        : `Reactivate ${changing?.name}? Its owner and staff will be able to open it again.`
                }
                confirmText={suspending ? 'Suspend' : 'Reactivate'}
                confirmColor={suspending ? 'red' : 'green'}
                onConfirm={confirmChange}
                onCancel={() => setChanging(null)}
            />

            <CardContainer className="w-full h-fit my-auto">
                <div className="mx-2 my-6 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">All Shops</h1>
                        <div className="mt-2 flex gap-1">
                            {tabs.map((tab) => (
                                <button
                                    key={tab.label}
                                    onClick={() => visit(query({ status: tab.key, page: null }))}
                                    className={`rounded-full px-3 py-1 text-sm font-medium ${
                                        (filters.status || null) === tab.key
                                            ? 'bg-mainColor text-white'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200 dark:bg-slate-700 dark:text-slate-300'
                                    }`}
                                >
                                    {tab.label} ({counts[tab.count]})
                                </button>
                            ))}
                        </div>
                    </div>
                    <TextInput icon={HiSearch} placeholder="Search shop, GST, owner" value={search} onChange={(e) => setSearch(e.target.value)} />
                </div>

                {rows.length === 0 ? (
                    <div className="p-8 text-center text-slate-500 dark:text-slate-400">No shops match.</div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>Shop</TableHeadCell>
                                    <TableHeadCell>Owner</TableHeadCell>
                                    <TableHeadCell>Type</TableHeadCell>
                                    <TableHeadCell>Status</TableHeadCell>
                                    <TableHeadCell className="text-right">Members</TableHeadCell>
                                    <TableHeadCell className="text-right">Products</TableHeadCell>
                                    <TableHeadCell className="text-right">Bills</TableHeadCell>
                                    <TableHeadCell className="text-right">Sales</TableHeadCell>
                                    <TableHeadCell>Created</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Actions</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {rows.map((shop) => (
                                    <TableRow key={shop.id}>
                                        <TableCell className="py-3">
                                            <div className="font-semibold text-slate-800 dark:text-white">{shop.name}</div>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">
                                                {shop.gst_number ? `GST ${shop.gst_number}` : 'No GST number'}
                                                {shop.registration_number ? ` · DL ${shop.registration_number}` : ''}
                                            </div>
                                        </TableCell>
                                        <TableCell className="py-3 text-sm">
                                            <div className="text-slate-800 dark:text-white">{shop.owner?.name || '—'}</div>
                                            <div className="text-xs text-slate-500 dark:text-slate-400">{shop.owner?.email}</div>
                                        </TableCell>
                                        <TableCell className="py-3">
                                            <Badge color={shop.type === 2 ? 'purple' : 'success'} className="w-fit">{shop.type_name}</Badge>
                                        </TableCell>
                                        <TableCell className="py-3">
                                            {shop.status === 'inactive' ? <Badge color="failure" className="w-fit">Suspended</Badge> : <Badge color="info" className="w-fit">Active</Badge>}
                                        </TableCell>
                                        <TableCell className="py-3 text-right font-mono">{shop.users_count}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">{shop.products_count}</TableCell>
                                        <TableCell className="py-3 text-right font-mono">{shop.orders_count}</TableCell>
                                        <TableCell className="py-3 text-right font-mono whitespace-nowrap">{formatCurrency(shop.revenue)}</TableCell>
                                        <TableCell className="py-3 text-sm whitespace-nowrap">{formatDate(shop.created_at)}</TableCell>
                                        <TableCell className="py-3">
                                            {shop.status === 'inactive' ? (
                                                <Button size="xs" color="green" onClick={() => setChanging(shop)}>Reactivate</Button>
                                            ) : (
                                                <Button size="xs" color="failure" onClick={() => setChanging(shop)}>Suspend</Button>
                                            )}
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {shops.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={shops.current_page} totalPages={shops.last_page} onPageChange={(page) => visit(query({ page }))} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Shops;
