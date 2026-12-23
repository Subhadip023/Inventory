import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import SaveButton from '@/Components/Buttons/SaveButton';
import CancelButton from '@/Components/Buttons/CancelButton';
import { RxCross2 } from 'react-icons/rx';

const empty = {
    name: '',
    email: '',
    phone_number: '',
    password: '',
    password_confirmation: '',
    is_super_admin: false,
};

/** Add or edit a platform user. Pass `user` to edit, null to add. */
const SuperAdminUserModal = ({ show, onClose, user, isSelf = false }) => {
    const form = useForm(empty);
    const editing = Boolean(user);

    useEffect(() => {
        if (!show) return;
        form.clearErrors();
        form.setData(
            user
                ? {
                      ...empty,
                      name: user.name || '',
                      email: user.email || '',
                      phone_number: user.phone_number || '',
                      is_super_admin: Boolean(user.is_super_admin),
                  }
                : empty
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, user]);

    const close = () => {
        form.reset();
        onClose();
    };

    const submit = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, onSuccess: close };
        if (editing) {
            form.patch(route('superadmin.users.update', user.id), options);
        } else {
            form.post(route('superadmin.users.store'), options);
        }
    };

    const field = (key) => ({
        value: form.data[key],
        onChange: (e) => form.setData(key, e.target.value),
        error: form.errors[key],
    });

    return (
        <Modal show={show} onClose={close} maxWidth="2xl">
            <form onSubmit={submit} className="p-5">
                <div className="flex items-center justify-between">
                    <h2 className="text-2xl font-bold text-slate-800 dark:text-white">{editing ? 'Edit User' : 'Add User'}</h2>
                    <RxCross2 className="text-2xl cursor-pointer hover:scale-110 duration-200 dark:text-white" onClick={close} />
                </div>
                <div className="w-full border-b border-gray-300 dark:border-gray-600 my-3" />

                <FormInput id="su-name" label="Name" placeholder="Full name" {...field('name')} />
                <div className="flex flex-col md:flex-row gap-x-3">
                    <FormInput id="su-email" label="Email" type="email" placeholder="name@example.com" {...field('email')} />
                    <FormInput id="su-phone" label="Phone (optional)" placeholder="Phone number" {...field('phone_number')} />
                </div>
                <div className="flex flex-col md:flex-row gap-x-3">
                    <FormInput
                        id="su-password"
                        label={editing ? 'New password (leave blank to keep)' : 'Password'}
                        type="password"
                        placeholder="At least 8 characters"
                        {...field('password')}
                    />
                    <FormInput id="su-password-confirm" label="Confirm password" type="password" placeholder="Repeat password" {...field('password_confirmation')} />
                </div>

                <label className={`mt-4 flex items-start gap-3 rounded-lg border p-3 ${form.data.is_super_admin ? 'border-red-300 bg-red-50 dark:border-red-800 dark:bg-red-900/20' : 'border-gray-200 dark:border-gray-700'}`}>
                    <input
                        type="checkbox"
                        className="mt-1 rounded border-gray-300 text-red-600 dark:text-red-400 focus:ring-red-500 disabled:opacity-50"
                        checked={form.data.is_super_admin}
                        disabled={isSelf}
                        onChange={(e) => form.setData('is_super_admin', e.target.checked)}
                    />
                    <span>
                        <span className="block font-semibold text-slate-800 dark:text-white">Super admin</span>
                        <span className="block text-sm text-slate-500 dark:text-slate-400">
                            {isSelf
                                ? 'You cannot remove your own super admin access.'
                                : 'Full access to every shop, user and platform setting. Shop owners and staff should not have this.'}
                        </span>
                    </span>
                </label>
                {form.errors.is_super_admin && <div className="text-red-500">{form.errors.is_super_admin}</div>}

                <div className="w-full border-b border-gray-300 dark:border-gray-600 my-4" />
                <div className="flex items-center justify-end gap-x-3">
                    <SaveButton type="submit" disabled={form.processing}>{editing ? 'Update' : 'Save'}</SaveButton>
                    <CancelButton type="button" onClick={close}>Cancel</CancelButton>
                </div>
            </form>
        </Modal>
    );
};

export default SuperAdminUserModal;
