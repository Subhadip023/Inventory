import React, { useEffect } from 'react';
import { useForm, usePage } from '@inertiajs/react';
import Modal from '@/Components/Modal/Modal';
import FormInput from '@/Components/Form/FormInput';
import FormTextArea from '@/Components/Form/FormTextArea';
import FormSelect from '@/Components/Form/FormSelect';
import gstStates from '@/data/gstStates.json';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';

const stateOptions = [{ id: '', name: 'Not set' }, ...gstStates.map((s) => ({ id: s.code, name: s.name }))];

const emptyCustomer = {
    name: '',
    phone: '',
    address: '',
    state_code: '',
    gst_number: '',
    dl_number: '',
    credit_limit: '',
};

/**
 * Add / edit a customer. Pass `customer` to edit, or null to add.
 * In a wholesale shop the drug licence number is required and a credit limit
 * of 0 means the buyer gets no credit.
 */
const CustomerFormModal = ({ show, onClose, customer = null, isWholesale = false }) => {
    const isEdit = Boolean(customer?.id);
    const form = useForm(emptyCustomer);
    const { can_override_credit: canSetLimit } = usePage().props;

    useEffect(() => {
        if (!show) return;
        form.clearErrors();
        form.setData(
            isEdit
                ? {
                      name: customer.name ?? '',
                      phone: customer.phone ?? '',
                      address: customer.address ?? '',
                      state_code: customer.state_code ?? '',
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

    // A GSTIN starts with its state's code, so it picks the state.
    const gstinState = gstStates.find((s) => s.code === form.data.gst_number.trim().slice(0, 2));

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
                    <div>
                        {field('credit_limit', 'Credit Limit (₹)', { type: 'number', placeholder: '0.00', disabled: !canSetLimit })}
                        <p className="-mt-1 text-xs text-slate-500 dark:text-slate-400">
                            {!canSetLimit ? 'Only the owner, or someone they allow, can change this.' : isWholesale ? '0 = no credit: every bill must be paid in full.' : '0 = no limit.'}
                        </p>
                    </div>
                    {field('gst_number', 'GSTIN', { placeholder: 'For B2B / wholesale bills' })}
                    {field('dl_number', isWholesale ? 'Drug Licence No. *' : 'Drug Licence No.', {
                        placeholder: isWholesale ? 'e.g. WB/KOL/20B-12345' : 'For wholesale buyers',
                    })}
                    <div className="md:col-span-2">
                        <FormSelect
                            id="state_code"
                            label="State"
                            options={gstinState ? [{ id: gstinState.code, name: gstinState.name }] : stateOptions}
                            value={gstinState?.code ?? form.data.state_code}
                            onChange={(e) => form.setData('state_code', e.target.value)}
                            error={form.errors.state_code}
                        />
                        <p className="-mt-1 text-xs text-slate-500 dark:text-slate-400">
                            {gstinState ? 'Taken from the GSTIN.' : 'Decides the GST on their bills: IGST for another state, CGST + SGST for yours.'}
                        </p>
                    </div>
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
