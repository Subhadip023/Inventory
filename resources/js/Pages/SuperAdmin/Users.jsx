import React, { useEffect, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { Avatar, Badge, Button, Pagination, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput } from 'flowbite-react';
import { HiPencil, HiSearch, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import SuperAdminUserModal from '@/Components/Modal/SuperAdminUserModal';
import { formatToIST } from '@/utils/formatToIST';

const blankAvatar = 'https://cdn.pixabay.com/photo/2015/10/05/22/37/blank-profile-picture-973460_1280.png';

const Users = ({ users, filters = {} }) => {
    const me = usePage().props.auth?.user || {};
    const [search, setSearch] = useState(filters.search || '');
    const [modalOpen, setModalOpen] = useState(false);
    const [editing, setEditing] = useState(null);
    const [deleting, setDeleting] = useState(null);
    const firstRender = useRef(true);

    useEffect(() => {
        if (firstRender.current) {
            firstRender.current = false;
            return;
        }
        const t = setTimeout(() => {
            router.get(route('superadmin.users.index'), search ? { search } : {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
            });
        }, 300);
        return () => clearTimeout(t);
    }, [search]);

    const onPageChange = (page) => {
        router.get(route('superadmin.users.index'), { ...(search ? { search } : {}), page }, { preserveState: true, preserveScroll: true });
    };

    const openAdd = () => {
        setEditing(null);
        setModalOpen(true);
    };

    const openEdit = (user) => {
        setEditing(user);
        setModalOpen(true);
    };

    const confirmDelete = () => {
        router.delete(route('superadmin.users.destroy', deleting.id), {
            preserveScroll: true,
            onFinish: () => setDeleting(null),
        });
    };

    const rows = users.data || [];

    return (
        <DashboardLayout head="Users">
            <SuperAdminUserModal show={modalOpen} onClose={() => setModalOpen(false)} user={editing} isSelf={editing?.id === me.id} />
            <ConfirmModal
                open={Boolean(deleting)}
                title="Delete user"
                message={`Delete ${deleting?.name}? They will no longer be able to sign in. Their bills and activity history are kept.`}
                confirmText="Delete"
                onConfirm={confirmDelete}
                onCancel={() => setDeleting(null)}
            />

            <CardContainer className="w-full h-fit my-auto">
                <div className="mx-2 my-6 flex flex-col gap-3 md:flex-row md:items-center md:justify-between">
                    <div>
                        <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">All Users</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">{users.total} user{users.total === 1 ? '' : 's'} on the platform</p>
                    </div>
                    <div className="flex items-center gap-2">
                        <TextInput icon={HiSearch} placeholder="Search name, email, phone" value={search} onChange={(e) => setSearch(e.target.value)} />
                        <Button color="green" onClick={openAdd}>Add User</Button>
                    </div>
                </div>

                {rows.length === 0 ? (
                    <div className="p-8 text-center text-slate-500 dark:text-slate-400">
                        {filters.search ? 'No users match your search.' : 'No users yet.'}
                    </div>
                ) : (
                    <div className="overflow-x-auto">
                        <Table hoverable>
                            <TableHead>
                                <TableRow>
                                    <TableHeadCell>User</TableHeadCell>
                                    <TableHeadCell>Access</TableHeadCell>
                                    <TableHeadCell>Shops</TableHeadCell>
                                    <TableHeadCell>Status</TableHeadCell>
                                    <TableHeadCell>Last active</TableHeadCell>
                                    <TableHeadCell>Phone</TableHeadCell>
                                    <TableHeadCell><span className="sr-only">Actions</span></TableHeadCell>
                                </TableRow>
                            </TableHead>
                            <TableBody className="divide-y">
                                {rows.map((user) => (
                                    <TableRow key={user.id}>
                                        <TableCell className="py-3">
                                            <div className="flex items-center gap-3">
                                                <Avatar rounded size="sm" img={user.profile_image ? '/storage/' + user.profile_image : blankAvatar} />
                                                <div>
                                                    <div className="font-semibold text-slate-800 dark:text-white">
                                                        {user.name}
                                                        {user.id === me.id && <span className="ml-1 text-xs font-normal text-slate-400">(you)</span>}
                                                    </div>
                                                    <div className={`text-sm ${user.email_verified ? 'text-green-600 dark:text-green-400' : 'text-slate-500 dark:text-slate-400'}`} title={user.email_verified ? 'Email verified' : 'Email not verified'}>
                                                        {user.email}
                                                    </div>
                                                </div>
                                            </div>
                                        </TableCell>
                                        <TableCell className="py-3">
                                            {user.is_super_admin ? <Badge color="failure" className="w-fit">Super admin</Badge> : <Badge color="gray" className="w-fit">Shop user</Badge>}
                                        </TableCell>
                                        <TableCell className="py-3 text-sm">
                                            {user.shops.length === 0 ? (
                                                <span className="text-slate-400">—</span>
                                            ) : (
                                                <div className="flex flex-col gap-0.5">
                                                    {user.shops.slice(0, 3).map((shop) => (
                                                        <span key={shop.id} className="whitespace-nowrap text-slate-700 dark:text-slate-300">
                                                            {shop.name} <span className="text-slate-400">· {shop.role}</span>
                                                            {shop.status === 'inactive' && <span className="ml-1 text-xs text-red-600 dark:text-red-400">(suspended)</span>}
                                                        </span>
                                                    ))}
                                                    {user.shops.length > 3 && <span className="text-xs text-slate-400">+{user.shops.length - 3} more</span>}
                                                </div>
                                            )}
                                        </TableCell>
                                        <TableCell className="py-3 text-sm">{user.status || '—'}</TableCell>
                                        <TableCell className="py-3 text-sm whitespace-nowrap">{user.last_activity_at ? formatToIST(user.last_activity_at) : 'Never'}</TableCell>
                                        <TableCell className="py-3 text-sm">{user.phone_number || '—'}</TableCell>
                                        <TableCell className="py-3">
                                            <div className="flex items-center justify-end gap-2">
                                                <Button size="xs" color="light" onClick={() => openEdit(user)} title="Edit">
                                                    <HiPencil className="h-4 w-4" />
                                                </Button>
                                                {!user.is_super_admin && user.id !== me.id && (
                                                    <Button size="xs" color="failure" onClick={() => setDeleting(user)} title="Delete">
                                                        <HiTrash className="h-4 w-4" />
                                                    </Button>
                                                )}
                                            </div>
                                        </TableCell>
                                    </TableRow>
                                ))}
                            </TableBody>
                        </Table>
                    </div>
                )}

                {users.last_page > 1 && (
                    <div className="mt-4 flex justify-center">
                        <Pagination currentPage={users.current_page} totalPages={users.last_page} onPageChange={onPageChange} />
                    </div>
                )}
            </CardContainer>
        </DashboardLayout>
    );
};

export default Users;
