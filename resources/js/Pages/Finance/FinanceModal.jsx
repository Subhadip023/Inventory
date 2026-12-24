import React from 'react';
import Modal from '@/Components/Modal/Modal';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';

/** The frame every finance form shares. `form` is its useForm; it closes once `url` accepts it.
 *  `method` is 'put' when changing something already saved. */
const FinanceModal = ({ title, form, url, method = 'post', onClose, saveText = 'Save', children }) => {
    const submit = (e) => {
        e.preventDefault();
        form[method](url, { preserveScroll: true, onSuccess: onClose });
    };

    return (
        <Modal show onClose={onClose} maxWidth="lg">
            <form onSubmit={submit} className="max-h-[90vh] overflow-y-auto px-8 py-5">
                <h2 className="my-3 text-2xl font-bold text-mainColor">{title}</h2>
                {children}
                <div className="mt-4 flex justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <CancelButton type="button" onClick={onClose}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={form.processing}>{saveText}</SaveButton>
                </div>
            </form>
        </Modal>
    );
};

export default FinanceModal;
