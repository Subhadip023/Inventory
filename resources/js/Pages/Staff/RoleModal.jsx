import React from 'react';
import { useForm } from '@inertiajs/react';
import Checkbox from '@/Components/Form/Checkbox';
import FormInput from '@/Components/Form/FormInput';
import FormModal from '@/Components/Modal/FormModal';

/** Add a role, or change `role`. */
const RoleModal = ({ role = null, permissions, onClose }) => {
    const form = useForm({ name: role?.name ?? '', permissions: role?.permissions ?? [] });
    const toggle = (name) => form.setData('permissions', form.data.permissions.includes(name)
        ? form.data.permissions.filter((p) => p !== name)
        : [...form.data.permissions, name]);

    return (
        <FormModal title={role ? 'Edit role' : 'Add role'} form={form} url={role ? route('staff-roles.update', role.id) : route('staff-roles.store')} method={role ? 'put' : 'post'} onClose={onClose}>
            <FormInput id="name" label="Name *" placeholder="e.g. Store keeper" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
            {role?.members > 0 && <p className="text-sm text-amber-600 dark:text-amber-400">Changes at once for {role.members} worker(s) with this role.</p>}
            <div className="mt-3 space-y-3">
                {permissions.map((p) => (
                    <label key={p.name} className="flex cursor-pointer items-start gap-3">
                        <Checkbox className="mt-1" checked={form.data.permissions.includes(p.name)} onChange={() => toggle(p.name)} />
                        <span>
                            <span className="text-sm font-semibold text-slate-800 dark:text-white">{p.label}</span>
                            <span className="block text-xs text-slate-500 dark:text-slate-400">{p.help}</span>
                        </span>
                    </label>
                ))}
            </div>
        </FormModal>
    );
};

export default RoleModal;
