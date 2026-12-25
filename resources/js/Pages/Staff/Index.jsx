import React, { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Badge, Button, Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow } from 'flowbite-react';
import { HiPencil, HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import RoleModal from './RoleModal';
import StaffModal from './StaffModal';

/** Who works in the shop, and what each role may do. Owner only. */
const Index = ({ staff, roles, permissions, logins }) => {
    const [open, setOpen] = useState(null); // { what: 'person' | 'role' | 'remove' | 'delete-role', item }
    const close = () => setOpen(null);
    const remove = () => router.delete(
        open.what === 'remove' ? route('staff.destroy', open.item.id) : route('staff-roles.destroy', open.item.id),
        { preserveScroll: true, onFinish: close },
    );
    const iconButton = 'text-slate-400 disabled:cursor-not-allowed disabled:opacity-40';

    return (
        <DashboardLayout head="Staff">
            {open?.what === 'person' && <StaffModal person={open.item} roles={roles} permissions={permissions} logins={logins} onClose={close} />}
            {open?.what === 'role' && <RoleModal role={open.item} permissions={permissions} onClose={close} />}
            <ConfirmModal
                open={open?.what === 'remove' || open?.what === 'delete-role'}
                title={open?.what === 'remove' ? 'Remove from shop' : 'Delete role'}
                message={open?.what === 'remove' ? `${open.item.name} will not be able to open this shop any more. Their old bills stay.` : `Delete the role "${open?.item?.name}"?`}
                confirmText={open?.what === 'remove' ? 'Remove' : 'Delete'}
                onConfirm={remove}
                onCancel={close}
            />

            <CardContainer className="w-full">
                <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">Staff</h1>
                        <p className="text-sm text-slate-500 dark:text-slate-400">Give each person their own login, so every bill shows who made it.</p>
                    </div>
                    <Button color="blue" onClick={() => setOpen({ what: 'person', item: null })}><HiPlus className="mr-2 h-5 w-5" /> Add staff</Button>
                </div>

                <div className="overflow-x-auto">
                    <Table hoverable>
                        <TableHead>
                            <TableRow>
                                <TableHeadCell>Name</TableHeadCell>
                                <TableHeadCell>Role</TableHeadCell>
                                <TableHeadCell><span className="sr-only">Actions</span></TableHeadCell>
                            </TableRow>
                        </TableHead>
                        <TableBody className="divide-y">
                            {staff.map((u) => (
                                <TableRow key={u.id}>
                                    <TableCell className="py-3">
                                        <span className="font-semibold text-slate-800 dark:text-white">{u.name}</span>
                                        <span className="block break-all text-xs text-slate-500 dark:text-slate-400">{[u.email, u.phone].filter(Boolean).join(' · ')}</span>
                                    </TableCell>
                                    <TableCell className="py-3 text-sm">
                                        {u.is_owner ? 'Owner: can do everything' : u.role ?? <span className="text-amber-600 dark:text-amber-400">No role: only what every worker can do</span>}
                                    </TableCell>
                                    <TableCell className="py-3">
                                        {!u.is_owner && (
                                            <div className="flex justify-end gap-3">
                                                <button type="button" title={`Change ${u.name}`} onClick={() => setOpen({ what: 'person', item: u })} className={`${iconButton} hover:text-blue-600`}><HiPencil className="h-5 w-5" /></button>
                                                <button type="button" title={`Remove ${u.name}`} onClick={() => setOpen({ what: 'remove', item: u })} className={`${iconButton} hover:text-red-600`}><HiTrash className="h-5 w-5" /></button>
                                            </div>
                                        )}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                </div>
                <p className="mt-2 text-xs text-slate-500 dark:text-slate-400">
                    To correct a name or email, or delete a login, open <Link href={route('users.index')} className="underline">all logins you made</Link>.
                </p>

                <div className="mb-2 mt-8 flex flex-wrap items-center justify-between gap-2">
                    <h2 className="text-lg font-bold text-slate-800 dark:text-white">Roles</h2>
                    <Button size="sm" color="light" onClick={() => setOpen({ what: 'role', item: null })}><HiPlus className="mr-2 h-4 w-4" /> Add role</Button>
                </div>
                <p className="mb-3 text-sm text-slate-500 dark:text-slate-400">
                    Every worker can make bills, take customer payments, add customers, use the order book, and see stock and expiry dates.
                    Only you can cancel bills, edit the shop, change pricing formulas and manage staff. A role adds the rest:
                </p>
                <div className="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                    {roles.map((r) => (
                        <div key={r.id} className="rounded-lg border border-slate-200 p-4 dark:border-slate-700">
                            <div className="flex items-start justify-between gap-3">
                                <div>
                                    <h3 className="font-semibold text-slate-800 dark:text-white">{r.name}</h3>
                                    <p className="text-xs text-slate-500 dark:text-slate-400">{r.members} worker(s)</p>
                                </div>
                                <div className="flex gap-3">
                                    <button type="button" title={`Edit ${r.name}`} onClick={() => setOpen({ what: 'role', item: r })} className={`${iconButton} hover:text-blue-600`}><HiPencil className="h-5 w-5" /></button>
                                    <button type="button" title={r.members > 0 ? 'Someone has this role' : `Delete ${r.name}`} disabled={r.members > 0} onClick={() => setOpen({ what: 'delete-role', item: r })} className={`${iconButton} enabled:hover:text-red-600`}><HiTrash className="h-5 w-5" /></button>
                                </div>
                            </div>
                            <div className="mt-3 flex flex-wrap gap-2">
                                {r.permissions.length === 0 && <span className="text-sm text-slate-500 dark:text-slate-400">Nothing extra</span>}
                                {permissions.filter((p) => r.permissions.includes(p.name)).map((p) => <Badge key={p.name} color="info" title={p.help}>{p.label}</Badge>)}
                            </div>
                        </div>
                    ))}
                </div>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Index;
