import React, { useEffect, useRef, useState } from 'react';
import { Link, useForm } from '@inertiajs/react';
import ReactSelect from 'react-select';
import { Button, Label, TextInput } from 'flowbite-react';
import { HiPlus, HiTrash } from 'react-icons/hi';
import DashboardLayout from '@/Layouts/DashboardLayout';
import CardContainer from '@/Components/UI/CardContainer';
import CustomerFormModal from '@/Components/Modal/CustomerFormModal';
import FormInput from '@/Components/Form/FormInput';
import MedicineSelect from '@/Components/Form/MedicineSelect';

let nextKey = 1;
const emptyLine = () => ({ key: nextKey++, medicine: null, typed: false, name: '', quantity: '', promised_price: '' });
const lineFrom = (item) => ({
    ...emptyLine(),
    medicine: item.universal_product_id ? { value: item.universal_product_id, label: item.name, manufacturer: item.universal_product?.manufacturer } : null,
    typed: !item.universal_product_id,
    name: item.universal_product_id ? '' : item.name,
    quantity: item.quantity,
    promised_price: item.promised_price ?? '',
});

/** Note down a phone order, or change one that isn't finished. */
const Form = ({ editing = null, customers, stock, today, isWholesale = false }) => {
    const form = useForm({
        customer_id: editing?.customer_id ?? null,
        needed_by: editing?.needed_by ?? '',
        note: editing?.note ?? '',
        items: editing ? editing.items.map(lineFrom) : [emptyLine()],
    });
    const { data, setData, errors } = form;
    const [addingCustomer, setAddingCustomer] = useState(false);

    // Choose a customer just added from here.
    const known = useRef(customers.map((c) => c.id));
    useEffect(() => {
        const added = customers.find((c) => !known.current.includes(c.id));
        known.current = customers.map((c) => c.id);
        if (added) setData('customer_id', added.id);
    }, [customers]);

    const options = customers.map((c) => ({ value: c.id, label: [c.name, c.phone].filter(Boolean).join(' · ') }));
    const setLine = (n, patch) => setData('items', data.items.map((l, i) => (i === n ? { ...l, ...patch } : l)));

    const save = (e) => {
        e.preventDefault();
        form.transform((d) => ({
            ...d,
            items: d.items.map((l) => ({
                universal_product_id: l.typed ? null : l.medicine?.value ?? null,
                name: l.typed ? l.name.trim() : null,
                quantity: l.quantity,
                promised_price: l.promised_price,
            })),
        }));
        if (editing) form.put(route('order-book.update', editing.id));
        else form.post(route('order-book.store'));
    };

    return (
        <DashboardLayout head={editing ? `Phone order ${editing.number}` : 'New phone order'}>
            <CustomerFormModal show={addingCustomer} onClose={() => setAddingCustomer(false)} isWholesale={isWholesale} />
            <CardContainer className="w-full">
                <form onSubmit={save} className="max-w-4xl">
                    <div className="mb-4 mt-4 flex flex-wrap items-center justify-between gap-2">
                        <h1 className="text-2xl font-bold text-mainColor sm:text-3xl">{editing ? `Change phone order ${editing.number}` : 'New phone order'}</h1>
                        <Link href={editing ? route('order-book.show', editing.id) : route('order-book.index')} className="text-sm text-blue-600 dark:text-blue-400 hover:underline">Back</Link>
                    </div>

                    <div className="grid grid-cols-1 gap-x-4 md:grid-cols-3">
                        <div className="my-2 md:col-span-2">
                            <label htmlFor="customer" className="mb-2 block text-sm font-medium text-slate-900 dark:text-white">Customer</label>
                            {editing ? <div className="py-2 font-semibold text-slate-800 dark:text-white">{editing.customer.name}</div> : (
                                <>
                                    <ReactSelect
                                        inputId="customer"
                                        options={options}
                                        value={options.find((o) => o.value === data.customer_id) ?? null}
                                        onChange={(o) => setData('customer_id', o.value)}
                                        placeholder="Search name or phone..."
                                        classNamePrefix="react-select"
                                        menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                        styles={{ menuPortal: (base) => ({ ...base, zIndex: 50 }) }}
                                    />
                                    {errors.customer_id && <div className="text-red-500">{errors.customer_id}</div>}
                                    <button type="button" className="mt-1 text-xs text-blue-600 dark:text-blue-400 hover:underline" onClick={() => setAddingCustomer(true)}>Add a new customer</button>
                                </>
                            )}
                        </div>
                        <FormInput id="needed_by" label="Needed by (optional)" type="date" value={data.needed_by} onChange={(e) => setData('needed_by', e.target.value)} error={errors.needed_by} />
                    </div>

                    <div className="mt-4 space-y-3">
                        {data.items.map((line, n) => {
                            const error = (field) => errors[`items.${n}.${field}`];
                            const have = line.medicine && !line.typed ? stock[line.medicine.value] ?? 0 : null;
                            const short = have !== null && Number(line.quantity) > have ? Number(line.quantity) - have : 0;
                            return (
                                <div key={line.key} className="relative grid grid-cols-2 items-start gap-3 rounded-lg border border-slate-200 p-3 pr-10 dark:border-slate-700 md:grid-cols-6">
                                    <div className="col-span-2 md:col-span-4">
                                        <Label htmlFor={`medicine_${n}`} className="mb-1 block text-xs">Medicine</Label>
                                        {line.typed ? (
                                            <TextInput id={`name_${n}`} aria-label="Medicine name" placeholder="Name, strength and company" value={line.name} color={error('name') ? 'failure' : 'gray'} onChange={(e) => setLine(n, { name: e.target.value })} />
                                        ) : (
                                            <MedicineSelect
                                                id={`medicine_${n}`}
                                                value={line.medicine}
                                                onChange={(medicine) => setLine(n, { medicine })}
                                                menuPortalTarget={typeof document !== 'undefined' ? document.body : null}
                                            />
                                        )}
                                        {(error('universal_product_id') || error('name')) && <div className="mt-1 text-xs text-red-500">{error('universal_product_id') || error('name')}</div>}
                                        <div className="mt-1 flex flex-wrap justify-between gap-x-3 text-xs">
                                            {have !== null && (
                                                <span className={short ? 'text-amber-600 dark:text-amber-400' : 'text-green-600 dark:text-green-400'}>
                                                    {have} in stock{short > 0 && `, ${short} short`}
                                                </span>
                                            )}
                                            <button type="button" className="text-blue-600 dark:text-blue-400 hover:underline" onClick={() => setLine(n, { typed: !line.typed })}>
                                                {line.typed ? 'Search the medicine list instead' : 'Not in the list? Type its name'}
                                            </button>
                                        </div>
                                    </div>
                                    <div>
                                        <Label htmlFor={`quantity_${n}`} className="mb-1 block text-xs">Quantity</Label>
                                        <TextInput id={`quantity_${n}`} type="number" min={1} value={line.quantity} color={error('quantity') ? 'failure' : 'gray'} onChange={(e) => setLine(n, { quantity: e.target.value })} />
                                        {error('quantity') && <div className="mt-1 text-xs text-red-500">{error('quantity')}</div>}
                                    </div>
                                    <div>
                                        <Label htmlFor={`price_${n}`} className="mb-1 block text-xs">Price promised</Label>
                                        <TextInput id={`price_${n}`} type="number" min={0} placeholder="Optional" value={line.promised_price} onChange={(e) => setLine(n, { promised_price: e.target.value })} />
                                        {error('promised_price') && <div className="mt-1 text-xs text-red-500">{error('promised_price')}</div>}
                                    </div>
                                    <button type="button" title="Remove line" className="absolute right-3 top-4 text-slate-400 hover:text-red-600" onClick={() => setData('items', data.items.length === 1 ? [emptyLine()] : data.items.filter((_, i) => i !== n))}>
                                        <HiTrash className="h-5 w-5" />
                                    </button>
                                </div>
                            );
                        })}
                    </div>
                    <Button type="button" color="light" size="sm" className="mt-3" onClick={() => setData('items', [...data.items, emptyLine()])}>
                        <HiPlus className="mr-1 h-4 w-4" /> Add medicine
                    </Button>

                    <div className="mt-4"><FormInput id="note" label="Note (optional)" placeholder="e.g. Deliver before 11 am" value={data.note} onChange={(e) => setData('note', e.target.value)} error={errors.note} /></div>
                    {errors.items && <p className="text-sm text-red-600 dark:text-red-400">{errors.items}</p>}
                    <Button type="submit" color="green" size="lg" className="mt-4 w-full sm:w-auto" disabled={form.processing}>{form.processing ? 'Saving…' : 'Save phone order'}</Button>
                </form>
            </CardContainer>
        </DashboardLayout>
    );
};

export default Form;
