import React, { useEffect, useMemo, useState } from 'react';
import DashboardLayout from '@/Layouts/DashboardLayout';
import { Table, TableBody, TableCell, TableHead, TableHeadCell, TableRow, TextInput, Tooltip } from "flowbite-react";
import CardContainer from '@/Components/UI/CardContainer';
import AddButton from '@/Components/Buttons/AddButton';
import { FaSearch } from "react-icons/fa";
import MedicineSelect from '@/Components/Form/MedicineSelect';
import { useForm } from '@inertiajs/react';
import Icons from '@/Components/UI/Icons';
import ConfirmModal from '@/Components/Modal/ConfirmModal';
import FormInput from '@/Components/Form/FormInput';
import CancelButton from '@/Components/Buttons/CancelButton';
import SaveButton from '@/Components/Buttons/SaveButton';
import Modal from '@/Components/Modal/Modal';
import ExpiryBadge from '@/Components/UI/ExpiryBadge';
import { daysUntil } from '@/utils/expiry';
import { formatDate } from '@/utils/formatCurrency';

/** How the server arrived at a rate that was not typed in (see Batch::priceFor). */
const estimateNote = (source, shop) => ({
    custom_formula: `Worked out with your formula "${shop.formula_name}", never above MRP${shop.is_wholesale ? ' without GST' : ''}.`,
    cost_plus_markup: `Worked out: purchase price plus ${shop.wholesale_markup === null ? 'your markup' : `${Number(shop.wholesale_markup)}%`}, never above MRP without GST.`,
    mrp_less_margin: `Worked out: MRP without GST, less ${Number(shop.wholesale_margin)}%.${shop.prices_from_cost ? ' No purchase price on this batch.' : shop.formula_name ? ` "${shop.formula_name}" gave no usable rate for this batch.` : ''}`,
    mrp: shop.formula_name ? `"${shop.formula_name}" gave no usable price for this batch, so it is sold at MRP.` : 'Sold at MRP.',
    product_price: "The product's own price: this batch has no price or MRP.",
}[source] ?? '');

function Index({ batches = [], products = [], filters = {}, shop = { is_wholesale: false, wholesale_margin: 20 }, canManageStock = false, showCost = false }) {
    const wholesale = shop.is_wholesale;
    const margin = Number(shop.wholesale_margin) || 0;
    const [openBatchModal, setOpenBatchModal] = useState(false);
    const [isEdit, setIsEdit] = useState(false);
    const [confirmDeleteModal, setConfirmDeleteModal] = useState(false);
    const [search, setSearch] = useState(filters.search || '');

    const batchForm = useForm({
        id: null,
        universal_product_id: '',
        product_id: '',
        batch_no: '',
        expiry_date: '',
        quantity: 0,
        purchase_price: '',
        mrp: '',
        selling_price: '',
    });

    const typedBelowCost = Number(batchForm.data.selling_price) > 0
        && Number(batchForm.data.selling_price) < Number(batchForm.data.purchase_price);

    // Medicine picker searches the whole catalogue; ones the shop doesn't carry yet
    // are added to its products when the batch is saved.
    const [medicine, setMedicine] = useState(null);
    const [editProductName, setEditProductName] = useState('');
    const inShop = useMemo(() => new Set(products.map(p => p.universal_product_id)), [products]);

    const submitBatch = (e) => {
        e.preventDefault();
        if (isEdit) {
            batchForm.put(route('batches.update', batchForm.data.id), {
                onSuccess: () => {
                    setOpenBatchModal(false);
                    batchForm.reset();
                    setIsEdit(false);
                }
            });
            return;
        }

        batchForm.post(route('batches.store'), {
            onSuccess: () => {
                setOpenBatchModal(false);
                batchForm.reset();
                setMedicine(null);
            }
        });
    };

    const deleteBatchSubmit = (e) => {
        e.preventDefault();
        batchForm.delete(route('batches.destroy', batchForm.data.id), {
            onSuccess: () => {
                setConfirmDeleteModal(false);
                batchForm.reset();
            }
        });
    };

    const openAdd = () => {
        setIsEdit(false);
        batchForm.reset();
        setMedicine(null);
        batchForm.clearErrors();
        batchForm.setData({
            id: null,
            universal_product_id: '',
            product_id: '',
            batch_no: '',
            expiry_date: '',
            quantity: 0,
            purchase_price: '',
            mrp: '',
            selling_price: '',
        });
        setOpenBatchModal(true);
    };

    const openEdit = (b) => {
        setIsEdit(true);
        batchForm.clearErrors();
        setEditProductName(b.product?.universal_product?.name || `Product #${b.product_id}`);
        batchForm.setData({
            id: b.id,
            universal_product_id: '',
            product_id: b.product_id,
            batch_no: b.batch_no,
            expiry_date: b.expiry_date ? b.expiry_date.split('T')[0] : '',
            quantity: b.quantity,
            purchase_price: b.purchase_price || '',
            mrp: b.mrp || '',
            selling_price: b.selling_price || '',
        });
        setOpenBatchModal(true);
    };

    // "Add Product / Stock" on the products page links here with ?add=1.
    useEffect(() => {
        if (canManageStock && new URLSearchParams(window.location.search).get('add')) openAdd();
    }, []);

    const filteredBatches = batches.filter(b => {
        if (!search) return true;
        const q = search.toLowerCase();
        const batchNoMatch = b.batch_no.toLowerCase().includes(q);
        const nameMatch = b.product?.universal_product?.name?.toLowerCase().includes(q);
        return batchNoMatch || nameMatch;
    });

    return (
        <DashboardLayout head={'Stock / Batches'}>
            <ConfirmModal
                open={confirmDeleteModal}
                title={'Delete Stock Batch'}
                message={`Are you sure you want to delete batch ${batchForm.data.batch_no}?`}
                onConfirm={deleteBatchSubmit}
                onCancel={() => setConfirmDeleteModal(false)}
            />

            <Modal show={openBatchModal} onClose={() => setOpenBatchModal(false)} maxWidth='md:w-1/2'>
                <div className='mx-8 my-5 space-y-4'>
                    <div>
                        <h2 className="text-2xl font-bold text-slate-800 dark:text-white my-4">
                            {isEdit ? 'Edit' : 'Add'} Stock Batch
                        </h2>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div className="col-span-2">
                            <label htmlFor='medicine' className='mb-2 block text-sm font-medium text-gray-900 dark:text-white'>Medicine</label>
                            {isEdit ? (
                                <div className='px-3 py-2 rounded-lg border border-gray-300 bg-gray-50 dark:bg-gray-700 dark:border-gray-600 text-sm'>{editProductName}</div>
                            ) : (
                                <>
                                    <MedicineSelect
                                        id='medicine'
                                        value={medicine}
                                        onChange={(o) => { setMedicine(o); batchForm.setData('universal_product_id', o?.value ?? ''); }}
                                        inShop={inShop}
                                        canAdd
                                    />
                                    {!isEdit && <p className='text-xs text-slate-500 dark:text-slate-400 mt-1'>A batch number you already have gets this quantity added to what is left.</p>}
                                    {medicine && !medicine.inShop && (
                                        <p className='text-xs text-green-700 dark:text-green-400 mt-1'>New to your shop: it will be added to your products with this batch.</p>
                                    )}
                                </>
                            )}
                            {(batchForm.errors.universal_product_id || batchForm.errors.product_id) && (
                                <div className='text-red-500 text-sm mt-1'>{batchForm.errors.universal_product_id || batchForm.errors.product_id}</div>
                            )}
                        </div>

                        <div>
                            <FormInput
                                id='batch_no'
                                label='Batch Number'
                                type='text'
                                placeholder='e.g. BATCH-2026-A1'
                                value={batchForm.data.batch_no}
                                onChange={(e) => batchForm.setData('batch_no', e.target.value)}
                                error={batchForm.errors.batch_no}
                                required
                            />
                        </div>

                        <div>
                            <FormInput
                                id='expiry_date'
                                label='Expiry Date'
                                type='date'
                                value={batchForm.data.expiry_date}
                                onChange={(e) => batchForm.setData('expiry_date', e.target.value)}
                                error={batchForm.errors.expiry_date}
                            />
                        </div>

                        <div>
                            <FormInput
                                id='quantity'
                                label='Stock Quantity'
                                type='number'
                                placeholder='0'
                                value={batchForm.data.quantity}
                                onChange={(e) => batchForm.setData('quantity', e.target.value)}
                                error={batchForm.errors.quantity}
                                required
                            />
                        </div>

                        {showCost && <div>
                            <FormInput
                                id='purchase_price'
                                label={shop.gst_registered ? 'Purchase price, excl. GST' : 'Purchase price, incl. GST paid'}
                                type='number'
                                placeholder='0.00'
                                value={batchForm.data.purchase_price}
                                onChange={(e) => batchForm.setData('purchase_price', e.target.value)}
                                error={batchForm.errors.purchase_price}
                            />
                        </div>}

                        <div>
                            <FormInput
                                id='mrp'
                                label='M.R.P.'
                                type='number'
                                placeholder='0.00'
                                value={batchForm.data.mrp}
                                onChange={(e) => batchForm.setData('mrp', e.target.value)}
                                error={batchForm.errors.mrp}
                            />
                        </div>

                        <div>
                            <FormInput
                                id='selling_price'
                                label={wholesale ? 'Wholesale rate, excl. GST' : `Selling Price (blank = ${shop.formula_name ?? 'MRP'})`}
                                type='number'
                                placeholder={!wholesale ? 'Billed at this rate' : shop.formula_name ? `Blank = ${shop.formula_name}` : shop.prices_from_cost ? (shop.wholesale_markup === null ? 'Blank = cost + markup' : `Blank = cost + ${Number(shop.wholesale_markup)}%`) : `Blank = MRP − GST − ${margin}%`}
                                value={batchForm.data.selling_price}
                                onChange={(e) => batchForm.setData('selling_price', e.target.value)}
                                error={batchForm.errors.selling_price}
                            />
                            {typedBelowCost && <p className="text-xs text-red-600 dark:text-red-400">This price is below the purchase price: you lose money on every unit.</p>}
                        </div>
                    </div>

                    <div className='flex justify-end items-center gap-x-2 pt-4 border-t border-slate-200 dark:border-slate-700'>
                        <CancelButton onClick={() => { setOpenBatchModal(false); batchForm.reset(); }}>Cancel</CancelButton>
                        <SaveButton disabled={batchForm.processing || (!isEdit && !medicine)} onClick={submitBatch}>{isEdit ? 'Update' : 'Save Batch'}</SaveButton>
                    </div>
                </div>
            </Modal>

            <CardContainer className='w-full'>
                <div className='flex items-center justify-between w-full mt-4 mb-4'>
                    <h1 className="text-2xl sm:text-3xl font-bold text-mainColor">
                        Stock Inventory & Batches
                    </h1>
                    {canManageStock && <AddButton onClick={openAdd}>Add Stock</AddButton>}
                </div>

                <div className="w-full mb-4">
                    <TextInput
                        id="search"
                        type="text"
                        icon={FaSearch}
                        placeholder="Search Batch No / Product Name..."
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                        className="w-full md:w-1/3"
                    />
                </div>

                {filteredBatches.length === 0 ? (
                    <div className="text-center py-10 text-slate-400">
                        No stock batches found. Add your first batch to update inventory.
                    </div>
                ) : (
                    <Table hoverable className='w-full'>
                        <TableHead>
                            <TableRow>
                                <TableHeadCell>Batch No</TableHeadCell>
                                <TableHeadCell>Product Name</TableHeadCell>
                                <TableHeadCell>Form & Salt</TableHeadCell>
                                <TableHeadCell>Expiry Date</TableHeadCell>
                                <TableHeadCell>Quantity</TableHeadCell>
                                {showCost && <TableHeadCell>Purchase Price</TableHeadCell>}
                                <TableHeadCell>M.R.P.</TableHeadCell>
                                <TableHeadCell>{wholesale ? 'Wholesale rate' : 'Selling Price'}</TableHeadCell>
                                <TableHeadCell>
                                    <span className="sr-only">Actions</span>
                                </TableHeadCell>
                            </TableRow>
                        </TableHead>
                        <TableBody className="divide-y">
                            {filteredBatches.map((b) => (
                                <TableRow key={b.id}>
                                    <TableCell className="whitespace-nowrap py-3 font-mono font-bold text-slate-800 dark:text-white">
                                        {b.batch_no}
                                    </TableCell>
                                    <TableCell className="py-3 font-semibold">
                                        {b.product?.universal_product?.name || `Product #${b.product_id}`}
                                    </TableCell>
                                    <TableCell className="py-3 text-xs">
                                        <div className="text-purple-600 dark:text-purple-400 font-medium">
                                            {b.product?.universal_product?.medicine_category?.name || 'N/A'}
                                        </div>
                                        <div className="text-slate-400 font-mono text-[11px]">
                                            {b.product?.universal_product?.salt_composition || ''}
                                        </div>
                                    </TableCell>
                                    <TableCell className="py-3 text-xs font-mono">
                                        <div>{formatDate(b.expiry_date)}</div>
                                        {b.quantity > 0 && <div className="mt-1"><ExpiryBadge daysLeft={daysUntil(b.expiry_date)} /></div>}
                                    </TableCell>
                                    <TableCell className="py-3 font-bold font-mono">
                                        <span className={b.quantity > 10 ? 'text-green-600 dark:text-green-400' : b.quantity > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-red-600 dark:text-red-400'}>
                                            {b.quantity}
                                        </span>
                                    </TableCell>
                                    {showCost && <TableCell className="py-3 text-xs font-mono">
                                        {b.purchase_price ? `₹${parseFloat(b.purchase_price).toFixed(2)}` : 'N/A'}
                                    </TableCell>}
                                    <TableCell className="py-3 font-semibold font-mono text-slate-800 dark:text-white">
                                        {b.mrp ? `₹${parseFloat(b.mrp).toFixed(2)}` : 'N/A'}
                                    </TableCell>
                                    <TableCell className="py-3 font-mono text-slate-800 dark:text-white">
                                        {b.selling_price ? (
                                            `₹${parseFloat(b.selling_price).toFixed(2)}`
                                        ) : b.billed?.rate && b.billed.source !== 'mrp' ? (
                                            <span title={`${estimateNote(b.billed.source, shop)}${canManageStock ? ` Type a ${wholesale ? 'rate' : 'price'} on the batch to override.` : ''}`}>
                                                ₹{Number(b.billed.rate).toFixed(2)}{' '}
                                                <span className="text-xs text-amber-600 dark:text-amber-400">est.</span>
                                            </span>
                                        ) : (
                                            <span className="text-xs text-slate-400" title={estimateNote(b.billed?.source, shop)}>{b.billed?.source === 'mrp' ? '= MRP' : wholesale ? 'no rate' : 'no price'}</span>
                                        )}
                                        {b.billed?.below_cost && <div className="text-xs font-sans text-red-600 dark:text-red-400">Below cost</div>}
                                    </TableCell>
                                    <TableCell className="whitespace-nowrap py-3 space-x-2">
                                        {canManageStock && <><button onClick={() => openEdit(b)} title="Edit Batch">
                                            <Icons name='edit' className='text-blue-500 hover:text-blue-700 cursor-pointer' />
                                        </button>
                                        <button onClick={() => {
                                            batchForm.setData({ id: b.id, batch_no: b.batch_no });
                                            setConfirmDeleteModal(true);
                                        }} title="Delete Batch">
                                            <Icons name='delete' />
                                        </button></>}
                                    </TableCell>
                                </TableRow>
                            ))}
                        </TableBody>
                    </Table>
                )}
            </CardContainer>
        </DashboardLayout>
    );
}

export default Index;
