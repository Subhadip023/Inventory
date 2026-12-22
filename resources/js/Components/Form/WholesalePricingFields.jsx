import React from 'react';
import FormInput from '@/Components/Form/FormInput';
import FormSelect from '@/Components/Form/FormSelect';

const METHODS = [
    { id: 'mrp_less_margin', name: 'MRP less margin' },
    { id: 'cost_plus_markup', name: 'Cost plus markup' },
];

/** How a wholesale shop prices batches that have no rate of their own. `form` is the shop's useForm;
 *  `formulaName` is the formula picked on the Pricing formulas page, if any. */
export default function WholesalePricingFields({ form, formulaName = null }) {
    const { data, setData, errors } = form;
    const methods = formulaName ? [...METHODS, { id: 'custom_formula', name: `Formula: ${formulaName}` }] : METHODS;
    const usesFormula = data.wholesale_pricing === 'custom_formula';
    const costPlus = data.wholesale_pricing === 'cost_plus_markup';

    return (
        <div>
            <FormSelect
                id="wholesale_pricing"
                label="Wholesale pricing"
                options={methods}
                value={data.wholesale_pricing}
                onChange={(e) => setData('wholesale_pricing', e.target.value)}
                error={errors.wholesale_pricing}
            />
            {costPlus && (
                <FormInput
                    id="wholesale_markup"
                    label="Markup on cost (%)"
                    type="number"
                    placeholder="10"
                    value={data.wholesale_markup}
                    onChange={(e) => setData('wholesale_markup', e.target.value)}
                    error={errors.wholesale_markup}
                />
            )}
            <FormInput
                id="wholesale_margin"
                label={usesFormula ? 'Margin below MRP (%), when the formula gives no rate' : costPlus ? 'Margin below MRP (%), when a batch has no purchase price' : 'Wholesale margin (%)'}
                type="number"
                placeholder="20"
                value={data.wholesale_margin}
                onChange={(e) => setData('wholesale_margin', e.target.value)}
                error={errors.wholesale_margin}
            />
            <p className="-mt-1 text-xs text-slate-500 dark:text-slate-400">
                Used when a batch has no wholesale rate:{' '}
                {usesFormula ? "billed at your formula's rate, but never above MRP without GST." : costPlus
                    ? 'billed at purchase price plus the markup, but never above MRP without GST.'
                    : 'billed at MRP without GST, less this %.'}
            </p>
        </div>
    );
}
