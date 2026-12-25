import React from 'react';
import { useForm } from '@inertiajs/react';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import FormModal from '@/Components/Modal/FormModal';

const NEW = '';

/** Add someone to the shop, or change `person`. `logins` are ones the owner made before, not in this shop yet. */
const StaffModal = ({ person = null, roles, permissions, logins, onClose }) => {
    const form = useForm({
        user_id: NEW, name: '', email: '', phone_number: '', password: '', role_id: person?.role_id ?? '',
    });
    const isNewLogin = !person && !form.data.user_id;
    const role = roles.find((r) => r.id === Number(form.data.role_id));
    const field = (id, label, props = {}) => (
        <FormInput id={id} label={label} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} {...props} />
    );

    return (
        <FormModal
            title={person ? person.name : 'Add staff'}
            form={form}
            url={person ? route('staff.update', person.id) : route('staff.store')}
            method={person ? 'put' : 'post'}
            onClose={onClose}
        >
            {!person && logins.length > 0 && (
                <FormSelect id="user_id" label="Who" options={[{ id: NEW, name: 'Someone new' }, ...logins.map((l) => ({ id: l.id, name: `${l.name} (${l.email})` }))]} value={form.data.user_id} onChange={(e) => form.setData('user_id', e.target.value)} error={form.errors.user_id} />
            )}
            {isNewLogin && (
                <>
                    {field('name', 'Name *')}
                    <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                        {field('email', 'Email, to sign in with *', { type: 'email', autoComplete: 'off' })}
                        {field('phone_number', 'Phone (optional)', { type: 'tel' })}
                    </div>
                </>
            )}
            {(isNewLogin || person?.can_set_password) && (
                <>
                    {field('password', person ? 'New password (blank = no change)' : 'First password *', { autoComplete: 'off', placeholder: 'At least 8 characters' })}
                    <p className="text-xs text-slate-500 dark:text-slate-400">Tell it to them yourself. They should change it under Profile &amp; Settings.</p>
                </>
            )}
            <FormSelect id="role_id" label="Role *" options={[{ id: '', name: 'Choose a role' }, ...roles.map((r) => ({ id: r.id, name: r.name }))]} value={form.data.role_id} onChange={(e) => form.setData('role_id', e.target.value)} error={form.errors.role_id} />
            {role && (
                <p className="text-sm text-slate-600 dark:text-slate-300">
                    {role.permissions.length === 0
                        ? 'Only what every worker can do.'
                        : `What every worker can do, and: ${permissions.filter((p) => role.permissions.includes(p.name)).map((p) => p.label).join(', ')}.`}
                </p>
            )}
        </FormModal>
    );
};

export default StaffModal;
