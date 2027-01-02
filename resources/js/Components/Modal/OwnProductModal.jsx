import React, { useEffect, useState } from 'react';
import axios from 'axios';
import { HiPlusCircle } from 'react-icons/hi';
import DialogModal from '@/Components/Modal/DialogModal';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';

const schedules = [
    { id: 'OTC', name: 'None (OTC)' },
    ...['H', 'H1', 'X', 'G'].map((s) => ({ id: s, name: `Schedule ${s}` })),
];

/**
 * A product the catalogue doesn't have, for the owner's shop only. Pass `product` to
 * change one, or `name` to start a new one. Saved without leaving the page, so a
 * half-filled bill behind it stays. `onSaved` gets the product.
 */
const OwnProductModal = ({ show, onClose, product = null, name = '', onSaved }) => {
    const [data, setData] = useState({});
    const [errors, setErrors] = useState({});
    const [saving, setSaving] = useState(false);
    const [choices, setChoices] = useState(null);

    useEffect(() => {
        if (!show) return;
        setErrors({});
        setData({
            name: product?.name ?? name,
            salt_composition: product?.salt_composition ?? '',
            manufacturer: product?.manufacturer ?? '',
            medicine_category_id: product?.medicine_category_id ?? '',
            drug_schedule: product?.drug_schedule ?? 'OTC',
            hsn_code: product?.hsn_code ?? '',
            gst_rate: product?.gst_rate != null ? String(Number(product.gst_rate)) : '',
        });
        if (!choices) {
            axios.get(route('own-products.create'))
                .then(({ data: d }) => setChoices(d))
                .catch(() => setErrors({ form: 'Could not load the form. Close it and try again.' }));
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [show]);

    const save = (e) => {
        e.preventDefault();
        // React passes this on to the bill's own form behind the pop-up.
        e.stopPropagation();
        setSaving(true);
        axios({
            method: product ? 'put' : 'post',
            url: product ? route('own-products.update', product.id) : route('own-products.store'),
            data,
        })
            .then(({ data: d }) => {
                onSaved(d.data);
                onClose();
            })
            .catch((err) => {
                const found = err.response?.data?.errors;
                setErrors(found ? Object.fromEntries(Object.entries(found).map(([k, v]) => [k, v[0]])) : { form: 'Not saved. Please try again.' });
            })
            .finally(() => setSaving(false));
    };

    const props = (id) => ({
        id: `own_${id}`,
        value: data[id] ?? '',
        onChange: (e) => setData({ ...data, [id]: e.target.value }),
        error: errors[id],
    });

    return (
        <DialogModal
            show={show}
            onClose={onClose}
            icon={HiPlusCircle}
            title={product ? 'Change your product' : 'Add your own product'}
            description="Only your shop sees it. Copy the details from the pack and the supplier's bill."
        >
            <form onSubmit={save}>
                <div className="grid grid-cols-1 gap-x-4 sm:grid-cols-2">
                    <div className="sm:col-span-2"><FormInput label="Name and size *" placeholder="e.g. Waist Belt Large" {...props('name')} /></div>
                    <FormInput label="Company" placeholder="As printed on the pack" {...props('manufacturer')} />
                    <FormInput label="Salt (medicines only)" placeholder="e.g. Paracetamol 650mg" {...props('salt_composition')} />
                    <FormSelect label="Category *" options={[{ id: '', name: 'Choose' }, ...(choices?.categories ?? [])]} {...props('medicine_category_id')} />
                    <FormSelect label="Drug schedule" options={schedules} {...props('drug_schedule')} />
                    <FormInput label="HSN code" placeholder="e.g. 9021" {...props('hsn_code')} />
                    <FormSelect label="GST rate *" options={[{ id: '', name: 'Choose' }, ...(choices?.gstSlabs ?? []).map((r) => ({ id: String(r), name: `${r}%` }))]} {...props('gst_rate')} />
                </div>
                {errors.form && <p className="text-sm text-red-600 dark:text-red-400">{errors.form}</p>}
                <div className="mt-4 flex items-center justify-end gap-x-2 border-t border-slate-200 pt-4 dark:border-slate-700">
                    <CancelButton type="button" onClick={onClose}>Cancel</CancelButton>
                    <SaveButton type="submit" disabled={saving || !choices}>{saving ? 'Saving…' : 'Save product'}</SaveButton>
                </div>
            </form>
        </DialogModal>
    );
};

export default OwnProductModal;
