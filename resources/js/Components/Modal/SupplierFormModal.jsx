import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormTextArea from '@/Components/Form/FormTextArea';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';

const FIELDS = ['name', 'phone', 'gst_number', 'dl_number', 'address'];
const from = (supplier) => Object.fromEntries(FIELDS.map((f) => [f, supplier?.[f] ?? '']));

/** Add / edit a supplier. Pass `supplier` to edit, or null to add. */
const SupplierFormModal = ({ show, onClose, supplier = null, isWholesale = false }) => {
    const form = useForm(from(supplier));

    useEffect(() => {
        if (!show) return;
        form.clearErrors();
        form.setData(from(supplier));
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, supplier?.id]);

    const submit = (e) => {
        e.preventDefault();
        const options = { preserveScroll: true, preserveState: true, onSuccess: onClose };
        if (supplier) {
            form.put(route('suppliers.update', supplier.id), options);
        } else {
            form.post(route('suppliers.store'), options);
        }
    };

    const field = (id, label, props = {}) => (
        <FormInput id={id} label={label} value={form.data[id]} onChange={(e) => form.setData(id, e.target.value)} error={form.errors[id]} {...props} />
    );

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={submit} className="m-5 space-y-2 sm:mx-8">
                <h2 className="my-4 text-2xl font-bold text-slate-800 dark:text-white">{supplier ? 'Edit Supplier' : 'Add Supplier'}</h2>
                <div className="grid grid-cols-1 gap-x-4 md:grid-cols-2">
                    {field('name', 'Name *', { placeholder: 'Company or stockist' })}
                    {field('phone', 'Phone', { type: 'tel', placeholder: 'e.g. 9876543210' })}
                    {field('gst_number', 'GSTIN', { placeholder: 'Printed on their bill' })}
                    {field('dl_number', isWholesale ? 'Drug Licence No. *' : 'Drug Licence No.', { placeholder: 'Printed on their bill' })}
                    <div className="md:col-span-2">
                        <FormTextArea id="address" label="Address" value={form.data.address} onChange={(e) => form.setData('address', e.target.value)} error={form.errors.address} />
                    </div>
                </div>
                <div className="flex items-center justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <CancelButton type="button" onClick={onClose}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={form.processing}>{supplier ? 'Update' : 'Save Supplier'}</SaveButton>
                </div>
            </form>
        </Modal>
    );
};

export default SupplierFormModal;
