import React, { useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormTextArea from '@/Components/Form/FormTextArea';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';

const emptyCustomer = {
    name: '',
    phone: '',
    address: '',
    gst_number: '',
    dl_number: '',
    credit_limit: '',
};

/**
 * Add / edit a customer. Pass `customer` to edit, or null to add.
 */
const CustomerFormModal = ({ show, onClose, customer = null }) => {
    const isEdit = Boolean(customer?.id);
    const form = useForm(emptyCustomer);

    useEffect(() => {
        if (!show) return;
        form.clearErrors();
        form.setData(
            isEdit
                ? {
                      name: customer.name ?? '',
                      phone: customer.phone ?? '',
                      address: customer.address ?? '',
                      gst_number: customer.gst_number ?? '',
                      dl_number: customer.dl_number ?? '',
                      credit_limit: customer.credit_limit ?? '',
                  }
                : emptyCustomer
        );
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show, customer?.id]);

    const submit = (e) => {
        e.preventDefault();
        const options = {
            preserveScroll: true,
            onSuccess: () => {
                form.reset();
                onClose();
            },
        };
        if (isEdit) {
            form.put(route('customers.update', customer.id), options);
        } else {
            form.post(route('customers.store'), options);
        }
    };

    const field = (id, label, props = {}) => (
        <FormInput
            id={id}
            label={label}
            value={form.data[id]}
            onChange={(e) => form.setData(id, e.target.value)}
            error={form.errors[id]}
            {...props}
        />
    );

    return (
        <Modal show={show} onClose={onClose} maxWidth="2xl">
            <form onSubmit={submit} className="mx-8 my-5 space-y-2">
                <h2 className="text-2xl font-bold text-slate-800 dark:text-white my-4">
                    {isEdit ? 'Edit Customer' : 'Add Customer'}
                </h2>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-x-4">
                    <div className="md:col-span-2">{field('name', 'Name *', { placeholder: 'Customer or business name' })}</div>
                    {field('phone', 'Phone', { type: 'tel', placeholder: 'e.g. 9876543210' })}
                    {field('credit_limit', 'Credit Limit (₹)', { type: 'number', placeholder: '0.00' })}
                    {field('gst_number', 'GSTIN', { placeholder: 'For B2B / wholesale bills' })}
                    {field('dl_number', 'Drug Licence No.', { placeholder: 'For wholesale buyers' })}
                    <div className="md:col-span-2">
                        <FormTextArea
                            id="address"
                            label="Address"
                            value={form.data.address}
                            onChange={(e) => form.setData('address', e.target.value)}
                            error={form.errors.address}
                        />
                    </div>
                </div>

                <div className="flex justify-end items-center gap-x-2 pt-4 border-t border-slate-200 dark:border-slate-700">
                    <CancelButton type="button" onClick={onClose}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={form.processing}>
                        {isEdit ? 'Update' : 'Save Customer'}
                    </SaveButton>
                </div>
            </form>
        </Modal>
    );
};

export default CustomerFormModal;
