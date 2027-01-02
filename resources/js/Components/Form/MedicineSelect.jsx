import React, { useState } from 'react';
import AsyncSelect from 'react-select/async';
import axios from 'axios';
import { usePage } from '@inertiajs/react';
import OwnProductModal from '@/Components/Modal/OwnProductModal';

/**
 * Search the whole medicine catalogue. The chosen option carries
 * { value, label, manufacturer, salt, gst_rate, isPrivate, inShop }.
 * Pass `inShop`, a Set of catalogue ids the shop already has, to mark new ones.
 * With `canAdd`, the owner can add a product of their own when it isn't found.
 */
const MedicineSelect = ({ id, value, onChange, inShop = null, error, canAdd = false, ...props }) => {
    const { can_add_own_products: isOwner } = usePage().props;
    const [adding, setAdding] = useState(false);
    const [typed, setTyped] = useState('');

    const toOption = (p) => ({
        value: p.id,
        label: p.name,
        manufacturer: p.manufacturer,
        salt: p.salt_composition,
        gst_rate: Number(p.gst_rate) || 0,
        isPrivate: !p.is_active,
        inShop: inShop ? inShop.has(p.id) : true,
    });

    const mayAdd = canAdd && isOwner;
    const addButton = (
        <button type='button' className='mt-1 text-xs text-blue-600 dark:text-blue-400 hover:underline' onClick={() => setAdding(true)}>
            Not in the list? Add your own product
        </button>
    );

    const loadMedicines = (text, callback) => {
        if (!text || text.trim().length < 2) { callback([]); return; }
        axios.post(route('products.search'), { search: text })
            .then(({ data }) => callback((data.data ?? []).map(toOption)))
            .catch(() => callback([]));
    };

    const formatMedicine = (o, { context }) => (
        <div className="flex items-start justify-between gap-2 leading-tight">
            <div>
                <div>{o.label}</div>
                <div className="text-xs text-gray-500 dark:text-gray-400">
                    {o.manufacturer || 'Unknown manufacturer'}
                    {context === 'menu' && o.salt ? ` · ${o.salt}` : ''}
                    {o.isPrivate && ' · Only your shop'}
                </div>
            </div>
            {inShop && context === 'menu' && (
                o.inShop
                    ? <span className="shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 dark:bg-slate-700 dark:text-slate-300">In your products</span>
                    : <span className="shrink-0 text-[10px] font-semibold px-1.5 py-0.5 rounded bg-green-100 text-green-700 dark:bg-green-900/40 dark:text-green-300">New</span>
            )}
        </div>
    );

    return (
        <>
            <AsyncSelect
                inputId={id}
                loadOptions={loadMedicines}
                value={value}
                onChange={onChange}
                onInputChange={(text, { action }) => { if (action === 'input-change') setTyped(text); }}
                formatOptionLabel={formatMedicine}
                isClearable
                placeholder='Search medicine by name or salt...'
                noOptionsMessage={({ inputValue }) => inputValue.trim().length < 2 ? 'Type at least 2 letters' : (
                    <>
                        Not in the catalogue
                        {/* The open menu covers the button below the box. */}
                        {mayAdd && <div className='mt-1'>{addButton}</div>}
                    </>
                )}
                loadingMessage={() => 'Searching...'}
                classNamePrefix='react-select'
                menuPlacement='auto'
                styles={{
                    control: (base) => ({ ...base, minHeight: '42px', borderRadius: '0.5rem', fontSize: '0.875rem' }),
                    menu: (base) => ({ ...base, fontSize: '0.875rem', zIndex: 20 }),
                    menuPortal: (base) => ({ ...base, zIndex: 50 }),
                }}
                {...props}
            />
            {error && <div className='text-red-500 text-sm mt-1'>{error}</div>}
            {mayAdd && !value && (
                <>
                    {addButton}
                    <OwnProductModal show={adding} onClose={() => setAdding(false)} name={typed} onSaved={(p) => onChange(toOption(p))} />
                </>
            )}
        </>
    );
};

export default MedicineSelect;
