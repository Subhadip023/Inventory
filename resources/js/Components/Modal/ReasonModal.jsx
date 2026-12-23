import React from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import SecondaryButton from '@/Components/Buttons/SecondaryButton';
import DangerButton from '@/Components/Buttons/DangerButton';

/** Ask why before cancelling something. Posts { reason } to `url`. */
const ReasonModal = ({ show, onClose, url, title, children, placeholder = '', confirmText, keepText }) => {
    const form = useForm({ reason: '' });

    const close = () => {
        form.reset();
        form.clearErrors();
        onClose();
    };

    const submit = (e) => {
        e.preventDefault();
        form.post(url, { preserveScroll: true, onSuccess: close });
    };

    return (
        <Modal show={show} onClose={close} maxWidth="lg">
            <form onSubmit={submit} className="m-5 space-y-3 sm:mx-8">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white">{title}</h2>
                <p className="text-sm text-slate-600 dark:text-slate-300">{children}</p>
                <FormInput id="reason" label="Reason" placeholder={placeholder} value={form.data.reason} onChange={(e) => form.setData('reason', e.target.value)} error={form.errors.reason} />
                <div className="flex items-center justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <SecondaryButton type="button" onClick={close}>{keepText}</SecondaryButton>
                    <DangerButton type="submit" disabled={form.processing || !form.data.reason.trim()}>{confirmText}</DangerButton>
                </div>
            </form>
        </Modal>
    );
};

export default ReasonModal;
