import React from 'react';
import { Label, Select, TextInput } from 'flowbite-react';
import { HiTrash } from 'react-icons/hi';
import MedicineSelect from '@/Components/Form/MedicineSelect';
import { formatCurrency } from '@/utils/formatCurrency';

/** One medicine on the supplier's bill. `error(field)` gives the server's message for a field. */
const PurchaseLine = ({ n, line, total, gstSlabs, isWholesale, onChange, onRemove, error }) => {
    const field = (name, label, { wide = false, ...props } = {}) => (
        <div className={wide ? 'xl:col-span-2' : ''}>
            <Label htmlFor={`${name}_${n}`} className="mb-1 block text-xs">{label}</Label>
            <TextInput
                id={`${name}_${n}`}
                sizing="sm"
                type="number"
                min={0}
                value={line[name]}
                color={error(name) ? 'failure' : 'gray'}
                onChange={(e) => onChange({ [name]: e.target.value })}
                {...props}
            />
            {error(name) && <div className="mt-1 text-xs text-red-500">{error(name)}</div>}
        </div>
    );

    // GST included: that is what one unit costs against its MRP.
    const units = (Number(line.quantity) || 0) + (Number(line.free_quantity) || 0);
    const aboveMrp = Number(line.mrp) > 0 && units > 0 && total / units > Number(line.mrp);

    return (
        <div className="relative rounded-lg border border-slate-200 p-3 pr-10 dark:border-slate-700" data-line={n}>
            <button type="button" onClick={onRemove} title="Remove line" className="absolute right-3 top-4 text-slate-400 hover:text-red-600">
                <HiTrash className="h-5 w-5" />
            </button>
            <div className="mb-3 max-w-xl">
                <MedicineSelect
                    id={`medicine_${n}`}
                    aria-label="Medicine"
                    canAdd
                    value={line.medicine}
                    onChange={(medicine) => onChange({ medicine, ...(medicine && gstSlabs.includes(medicine.gst_rate) && { gst_rate: medicine.gst_rate }) })}
                    error={error('universal_product_id')}
                    menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                />
            </div>
            <div className="grid grid-cols-2 gap-3 sm:grid-cols-4 xl:grid-cols-10">
                {field('batch_no', 'Batch no.', { type: 'text' })}
                {field('expiry_date', 'Expiry', { type: 'date', wide: true })}
                {field('quantity', 'Qty')}
                {field('free_quantity', 'Free qty')}
                {field('rate', 'Rate ex-GST')}
                {field('discount', 'Discount %')}
                <div>
                    <Label htmlFor={`gst_${n}`} className="mb-1 block text-xs">GST %</Label>
                    <Select id={`gst_${n}`} sizing="sm" value={line.gst_rate} onChange={(e) => onChange({ gst_rate: e.target.value })}>
                        {gstSlabs.map((s) => <option key={s} value={s}>{s}%</option>)}
                    </Select>
                    {error('gst_rate') && <div className="mt-1 text-xs text-red-500">{error('gst_rate')}</div>}
                </div>
                {field('mrp', 'MRP')}
                {field('selling_price', isWholesale ? 'Your rate' : 'Selling price', { placeholder: 'Optional' })}
            </div>
            <div className="mt-2 flex flex-wrap justify-between gap-2 text-sm">
                <span className="text-red-600 dark:text-red-400">{aboveMrp && 'This costs more than its MRP. Check the rate and quantity.'}</span>
                <span className="font-mono font-semibold text-slate-800 dark:text-slate-100">{formatCurrency(total)}</span>
            </div>
        </div>
    );
};

export default PurchaseLine;
